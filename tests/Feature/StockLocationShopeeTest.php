<?php

namespace Tests\Feature;

use App\Models\{Category, Item, ItemStock, LocationStockMovement, ShopeeConnection, ShopeeOrder, StockTransfer, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StockLocationShopeeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $admin;
    private Item $item;

    public function test_location_stock_transfers_and_shopee_sales(): void
    {
        $this->admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $this->actingAs($this->admin)->post('/items', ['name' => 'Kaos Polos', 'sku' => 'KAOS-01', 'category_id' => Category::first()->id,
            'purchase_price' => 20000, 'selling_price' => 50000, 'stock_quantity' => 3, 'minimum_stock' => 0, 'unit' => 'pcs']);
        $this->item = Item::where('sku', 'KAOS-01')->firstOrFail();

        $this->locations();
        $this->transfers();
        $this->shopeeImport();
        $this->shopeeApi();
        $this->shopeeRealExport();
        $this->pages();

        $this->assertChecksPassed();
    }

    private function stock(): array
    {
        return ItemStock::quantitiesOf($this->item->fresh());
    }

    private function locations(): void
    {
        $r = $this->post('/stock-locations/adjust', ['item_id' => $this->item->id, 'location' => 'gudang_atas', 'type' => 'increase', 'quantity' => 20]);
        $this->check('gudang atas +20', $this->stock()['gudang_atas'] === 20, $this->describe($r));

        $this->post('/stock-locations/adjust', ['item_id' => $this->item->id, 'location' => 'online', 'type' => 'set', 'quantity' => 2, 'notes' => 'Hitung awal']);
        $this->check('online opname to 2', $this->stock()['online'] === 2);

        $r = $this->post('/stock-locations/adjust', ['item_id' => $this->item->id, 'location' => 'online', 'type' => 'decrease', 'quantity' => 5]);
        $this->check('online cannot go below zero', $this->stock()['online'] === 2 && session('error'), $this->describe($r));

        $r = $this->post('/stock-locations/adjust', ['item_id' => $this->item->id, 'location' => 'offline', 'type' => 'increase', 'quantity' => 5]);
        $this->check('shop floor is not adjusted here', $this->stock()['offline'] === 3, $this->describe($r));

        $line = LocationStockMovement::where('item_id', $this->item->id)->where('location', 'online')->latest('id')->first();
        $this->check('online card line', $line && $line->stock_before === 0 && $line->stock_after === 2 && $line->note === 'Hitung awal');
    }

    private function transfers(): void
    {
        $other = Item::where('id', '!=', $this->item->id)->first();
        ItemStock::change($other, 'gudang_atas', 4, 'adjustment');

        $r = $this->post('/stock-transfers', ['from_location' => 'gudang_atas', 'to_location' => 'offline', 'transfer_date' => today()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'quantity' => 5], ['item_id' => $other->id, 'quantity' => 4]]]);
        $s = $this->stock();
        $this->check('gudang atas -> toko', $s['gudang_atas'] === 15 && $s['offline'] === 8 && ItemStock::quantitiesOf($other->fresh())['gudang_atas'] === 0, $this->describe($r) . json_encode($s));
        $this->check('transfer on the kartu stok', $this->item->stockMovements()->where('type', 'transfer_in')->value('quantity') === 5);

        $this->post('/stock-transfers', ['from_location' => 'gudang_atas', 'to_location' => 'online', 'transfer_date' => today()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'quantity' => 8]]]);
        $this->check('gudang atas -> online', $this->stock()['gudang_atas'] === 7 && $this->stock()['online'] === 10);

        // All or nothing: the second line is short, so the first isn't moved either
        $before = $this->stock();
        $r = $this->post('/stock-transfers', ['from_location' => 'gudang_atas', 'to_location' => 'online', 'transfer_date' => today()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'quantity' => 1], ['item_id' => $this->item->id, 'quantity' => 100]]]);
        $this->check('short transfer is refused whole', $this->stock() === $before && session('error'), $this->describe($r));

        $r = $this->post('/stock-transfers', ['from_location' => 'online', 'to_location' => 'online', 'transfer_date' => today()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'quantity' => 1]]]);
        $this->check('same place refused', session('errors') && $this->stock() === $before);

        $transfer = StockTransfer::where('to_location', 'online')->latest('id')->first();        $this->delete("/stock-transfers/{$transfer->id}");
        $this->check('undo transfer', $this->stock()['gudang_atas'] === 15 && $this->stock()['online'] === 2 && !StockTransfer::find($transfer->id));

        $this->post('/stock-transfers', ['from_location' => 'gudang_atas', 'to_location' => 'online', 'transfer_date' => today()->toDateString(),
            'items' => [['item_id' => $this->item->id, 'quantity' => 8]]]);
        $this->check('back to 7 / 8 / 10', $this->stock() === ['offline' => 8, 'online' => 10, 'gudang_atas' => 7], json_encode($this->stock()));
    }

    private function shopeeImport(): void
    {
        $csv = "No. Pesanan;Status Pesanan;Waktu Pesanan Dibuat;Username (Pembeli);Nama Produk;SKU Induk;Nomor Referensi SKU;Nama Variasi;Harga Setelah Diskon;Jumlah;Total Pembayaran\n"
            . "SP001;Selesai;" . now()->format('Y-m-d H:i') . ";budi;Kaos Polos;KAOS;KAOS-01;Hitam,L;Rp 45.000;2;Rp 95.000\n"
            . "SP001;Selesai;" . now()->format('Y-m-d H:i') . ";budi;Topi;;TOPI-X;;10.000;1;Rp 95.000\n"
            . "SP002;Perlu Dikirim;" . now()->format('Y-m-d H:i') . ";sari;Kaos Polos;KAOS;KAOS-01;Putih,M;45000;3;135000\n"
            . "SP003;Batal;" . now()->format('Y-m-d H:i') . ";andi;Kaos Polos;KAOS;KAOS-01;;45000;4;180000\n";

        $r = $this->post('/shopee/import', ['file' => UploadedFile::fake()->createWithContent('Order.all.csv', $csv)]);
        $this->check('import: 3 orders', ShopeeOrder::count() === 3 && session('success'), $this->describe($r));
        $this->check('import: sold 2 + 3 taken off online, cancelled not', $this->stock()['online'] === 5, json_encode($this->stock()));
        $this->check('import: status mapped', ShopeeOrder::where('order_sn', 'SP003')->value('status') === 'CANCELLED' && ShopeeOrder::where('order_sn', 'SP002')->value('status') === 'READY_TO_SHIP');
        $this->check('import: price parsed', (float) ShopeeOrder::where('order_sn', 'SP001')->first()->lines()->where('sku', 'KAOS-01')->value('price') === 45000.0);

        // Importing again changes nothing; a later export with SP002 cancelled gives its stock back
        $this->post('/shopee/import', ['file' => UploadedFile::fake()->createWithContent('Order.all.csv', $csv)]);
        $this->check('re-import is idempotent', $this->stock()['online'] === 5 && ShopeeOrder::count() === 3);
        $this->post('/shopee/import', ['file' => UploadedFile::fake()->createWithContent('Order.all.csv', str_replace('SP002;Perlu Dikirim', 'SP002;Batal', $csv))]);
        $this->check('cancelled later: stock back', $this->stock()['online'] === 8);
        $this->check('cancel on the online card', LocationStockMovement::where('type', 'shopee_cancel')->where('reference_code', 'SP002')->value('quantity') === 3);

        // TOPI-X has no item until one gets that SKU
        $topi = Item::where('id', '!=', $this->item->id)->first();
        $topi->update(['sku' => 'TOPI-X']);
        ItemStock::change($topi, 'online', 5, 'adjustment');
        $this->post('/shopee/rematch');
        $this->check('rematch takes the line off the online stock', ItemStock::quantitiesOf($topi->fresh())['online'] === 4);

        $r = $this->post('/shopee/import', ['file' => UploadedFile::fake()->createWithContent('lain.csv', "Nama;Harga\nA;1\n")]);
        $this->check('wrong file explained', str_contains((string) session('error'), 'No. Pesanan'), $this->describe($r));

        $page = $this->get('/shopee');
        $this->check('best sellers page', $page->status() === 200 && str_contains($page->getContent(), 'Kaos Polos'), (string) $page->status());
    }

    private function shopeeApi(): void
    {
        config(['services.shopee.partner_id' => '123', 'services.shopee.partner_key' => 'secret', 'services.shopee.base_url' => 'https://shopee.test']);

        $r = $this->get('/shopee/connect');
        $location = (string) $r->headers->get('Location');
        $this->check('connect goes to Shopee with a sign', str_starts_with($location, 'https://shopee.test/api/v2/shop/auth_partner?') && str_contains($location, 'sign='), $location);

        Http::fake([
            'shopee.test/api/v2/auth/token/get*' => Http::response(['access_token' => 'tok1', 'refresh_token' => 'ref1', 'expire_in' => 14400]),
            'shopee.test/api/v2/auth/access_token/get*' => Http::response(['access_token' => 'tok2', 'refresh_token' => 'ref2', 'expire_in' => 14400]),
            'shopee.test/api/v2/order/get_order_list*' => Http::response(['response' => ['order_list' => [['order_sn' => 'API01']], 'more' => false]]),
            'shopee.test/api/v2/order/get_order_detail*' => Http::response(['response' => ['order_list' => [[
                'order_sn' => 'API01', 'order_status' => 'READY_TO_SHIP', 'create_time' => now()->timestamp, 'buyer_username' => 'rina', 'total_amount' => 90000,
                'item_list' => [['item_name' => 'Kaos Polos', 'item_sku' => 'KAOS', 'model_name' => 'Hitam,S', 'model_sku' => 'KAOS-01', 'model_quantity_purchased' => 2, 'model_discounted_price' => 45000]],
            ]]]]),
        ]);

        $this->get('/shopee/callback?code=abc&shop_id=777');
        $connection = ShopeeConnection::current();
        $this->check('callback saves the shop and tokens', $connection && $connection->shop_id === 777 && $connection->access_token === 'tok1');
        $this->check('tokens are encrypted at rest', \DB::table('shopee_connections')->value('access_token') !== 'tok1');

        $connection->update(['access_token_expires_at' => now()->subMinute()]);
        $r = $this->post('/shopee/sync');
        $this->check('api sync saves the order', ShopeeOrder::where('order_sn', 'API01')->where('source', 'api')->exists(), $this->describe($r));
        $this->check('api sync takes it off online', $this->stock()['online'] === 6, json_encode($this->stock()));
        $this->check('expired token refreshed', ShopeeConnection::current()->access_token === 'tok2');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'get_order_list') && str_contains($req->url(), 'time_range_field=update_time') && str_contains($req->url(), 'shop_id=777'));

        $this->artisan('shopee:sync')->assertSuccessful();
        $this->check('scheduled sync is idempotent', $this->stock()['online'] === 6);
    }

    /** The columns of a real "Pesanan Saya" export, as .xlsx, with rupiah written as "12.200" text */
    private function shopeeRealExport(): void
    {
        $cat = Category::create(['name' => 'Clay Tes', 'code' => 'CLYT'])->id;
        foreach (['AUKR-ISI14' => 'Alat Ukir Clay', 'CDAS-WHITE-250' => 'DAS Clay White 250 g'] as $sku => $name) {
            $this->post('/items', ['name' => $name, 'sku' => $sku, 'category_id' => $cat, 'purchase_price' => 5000, 'selling_price' => 15000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'unit' => 'pcs']);
            ItemStock::change(Item::where('sku', $sku)->first(), 'online', 10, 'adjustment');
        }

        $header = ['No. Pesanan', 'Status Pesanan', "Status Pembatalan/\nPengembalian", 'No. Resi', 'Opsi Pengiriman', 'Waktu Pesanan Dibuat', 'Waktu Pembayaran Dilakukan',
            'Metode Pembayaran', 'SKU Induk', 'Nama Produk', "Nomor Referensi\nSKU", 'Nama Variasi', 'Harga Awal', 'Harga Setelah Diskon', 'Jumlah', 'Returned quantity',
            'Subtotal Pesanan', 'Total Diskon', 'Berat Produk', 'Jumlah Produk di Pesan', 'Total Berat', 'Total Pembayaran', 'Username (Pembeli)', 'Nama Penerima', 'Kota/Kabupaten', 'Waktu Pesanan Selesai'];
        $row = fn ($sn, $status, $parent, $name, $sku, $var, $qty, $returned, $total) => [$sn, $status, '', '', 'Hemat Kargo-SPX Hemat', '2026-10-22 15:13', '2026-10-22 15:13',
            'COD (Bayar di Tempat)', $parent, $name, $sku, $var, '13.200', '12.200', (string) $qty, (string) $returned, '12.200', '1.000', '200 gr', (string) $qty, '200 gr', $total, 'pembeli1', 'f******i', 'KAB. MALANG', ''];
        $rows = fn ($returned) => [
            $header,
            $row('261022ABHXT4Y6', 'Perlu Dikirim', 'Y1049', '(ISI 14) Alat Ukir Clay Sculpting Tools Y1049', 'AUKR-ISI14', 'Isi 14', 1, 0, '11.427'),
            $row('261022ACHX37SC', 'Perlu Dikirim', 'Y1014', '(WHITE) Air Dry Clay Merk DAS 500 Gram', 'CDAS-WHITE-250', '250Gram White', 1, 0, '37.978'),
            $row('261022ACHX37SC', 'Perlu Dikirim', 'Y1049', '(ISI 14) Alat Ukir Clay Sculpting Tools Y1049', 'AUKR-ISI14', 'Isi 14', 1, 0, '37.978'),
            $row('261022RET0001', 'Selesai', 'Y1014', '(WHITE) Air Dry Clay Merk DAS 500 Gram', 'CDAS-WHITE-250', '250Gram White', 3, $returned, '71.700'),
        ];

        $r = $this->post('/shopee/import', ['file' => $this->xlsx($rows(1))]);
        $online = fn ($sku) => ItemStock::quantitiesOf(Item::where('sku', $sku)->first())['online'];
        $this->check('xlsx export imported', ShopeeOrder::whereIn('order_sn', ['261022ABHXT4Y6', '261022ACHX37SC', '261022RET0001'])->count() === 3, $this->describe($r));
        $this->check('xlsx: one order with two products', ShopeeOrder::where('order_sn', '261022ACHX37SC')->first()?->lines()->count() === 2);
        $this->check('xlsx: AUKR 10 - 2', $online('AUKR-ISI14') === 8);
        $this->check('xlsx: CDAS 10 - 1 - (3 - 1 returned)', $online('CDAS-WHITE-250') === 7, (string) $online('CDAS-WHITE-250'));
        $order = ShopeeOrder::where('order_sn', '261022ABHXT4Y6')->first();
        $this->check('xlsx: "12.200" is 12200', (float) $order->lines()->value('price') === 12200.0 && (float) $order->total_amount === 11427.0,
            $order->lines()->value('price') . ' / ' . $order->total_amount);

        // A later export says a second one came back
        $this->post('/shopee/import', ['file' => $this->xlsx($rows(2))]);
        $this->check('more returned later: stock back', $online('CDAS-WHITE-250') === 8, (string) $online('CDAS-WHITE-250'));
        $this->check('return on the online card', LocationStockMovement::where('type', 'shopee_return')->where('reference_code', '261022RET0001')->value('quantity') === 1);

        // Prices saved as 12.20 by an older import are corrected by importing the file again
        \DB::table('shopee_order_items')->where('sku', 'AUKR-ISI14')->update(['price' => 12.20]);
        \DB::table('shopee_orders')->where('order_sn', '261022ABHXT4Y6')->update(['total_amount' => 11.43]);
        $this->post('/shopee/import', ['file' => $this->xlsx($rows(2))]);
        $this->check('re-import corrects old prices', (float) $order->lines()->value('price') === 12200.0 && (float) $order->fresh()->total_amount === 11427.0
            && $online('AUKR-ISI14') === 8);

        $page = $this->get('/shopee?start_date=2026-10-01&end_date=2026-10-31')->getContent();
        $this->check('omzet in the sheet format', str_contains($page, '24.400') && str_contains($page, '11.427') && !str_contains($page, 'Rp '));
        $this->check('orders list shows products', str_contains($page, 'Alat Ukir Clay Sculpting') && str_contains($page, '2 retur'));

        // Per jenis barang on one day: AUKR 2 + CDAS (1 + 3 - 2 returned) = 4 pcs of "Clay Tes"
        $day = ['start_date' => '2026-10-22', 'end_date' => '2026-10-22'];
        $r = $this->get(route('shopee.index', $day));
        $clay = collect($r->viewData('byCategory'))->firstWhere('category_id', $cat);
        $this->check('sold per category on a day', $clay && (int) $clay->quantity === 4 && (int) $clay->products === 2, json_encode($clay));
        $this->check('other days left out', collect($r->viewData('byCategory'))->sum('quantity') == 4);

        $r = $this->get(route('shopee.index', $day + ['category_id' => $cat]));
        $this->check('category filter narrows the list', $r->viewData('summary')['quantity'] === 4 && $r->viewData('bestSellers')->count() === 2
            && str_contains($r->getContent(), 'Barang Terlaris di Shopee') && str_contains($r->getContent(), '· Clay Tes'));

        $r = $this->get(route('shopee.index', ['category_id' => 'none', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']));
        $this->check('"belum dicocokkan" filter', $r->status() === 200 && $r->viewData('bestSellers')->every(fn ($row) => $row->item_id === null), $this->describe($r));
    }

    /** Minimal .xlsx with the rows as inline strings */
    private function xlsx(array $rows): UploadedFile
    {
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);
        $sheet = '';
        foreach ($rows as $r => $cells) {
            $sheet .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($cells) as $c => $value) {
                $col = ($c >= 26 ? chr(64 + intdiv($c, 26)) : '') . chr(65 + $c % 26);
                $sheet .= '<c r="' . $col . ($r + 1) . '" t="inlineStr"><is><t>' . $esc($value) . '</t></is></c>';
            }
            $sheet .= '</row>';
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="orders" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheet . '</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'Order.all.20261023.xlsx', null, null, true);
    }

    private function pages(): void
    {
        foreach (['/stock-locations', '/stock-locations?location=gudang_atas', '/stock-locations/movements', "/stock-locations/movements?item_id={$this->item->id}",
                  '/stock-locations/adjust', '/stock-transfers', "/stock-transfers/create?item_id={$this->item->id}&from=gudang_atas&to=online", '/shopee?status=CANCELLED'] as $url) {
            $r = $this->actingAs($this->admin)->get($url);
            $this->check("admin GET {$url}", $r->status() === 200, $this->describe($r));
        }

        $page = $this->get('/stock-locations?search=KAOS-01')->getContent();
        $this->check('stock per place listed', str_contains($page, 'Kaos Polos'));

        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $this->app['auth']->forgetGuards();
        $r = $this->actingAs($kasir)->get('/stock-locations');
        $this->check('kasir cannot open it', $r->status() !== 200, (string) $r->status());
    }
}
