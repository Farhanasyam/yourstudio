<?php

namespace Tests\Feature;

use App\Models\{Barcode, Item, StockIn, Supplier, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SearchAndFilterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_search_and_filters_on_every_list_page(): void
    {
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $categoryId = DB::table('categories')->value('id');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        // ---------- the reported bug: item bought from a supplier in Stock In ----------
        $supplier = Supplier::create(['name' => 'Toko Amplasindo', 'is_active' => true]);
        $item = Item::create(['name' => 'Amplas Halus Uji', 'sku' => 'AMP-UJI', 'category_id' => $categoryId, 'purchase_price' => 1000, 'selling_price' => 3000, 'stock_quantity' => 0, 'minimum_stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $this->check('item starts without supplier', $item->supplier_id === null);

        $this->actingAs($admin)->post('/stock-in', ['supplier_id' => $supplier->id, 'transaction_date' => today()->toDateString(), 'items' => [['item_id' => $item->id, 'quantity' => 5, 'purchase_price' => 1000]]]);
        $stockIn = StockIn::latest('id')->first();
        $this->check('stock in saved', (bool) $stockIn);
        $this->check('stock in fills empty item supplier', $item->fresh()->supplier_id === $supplier->id);

        // An item that already has another supplier keeps it, but is still found by the Stock In supplier
        $other = Supplier::create(['name' => 'Supplier Lain', 'is_active' => true]);
        $item2 = Item::create(['name' => 'Kuas Pipih Uji', 'sku' => 'KP-UJI', 'category_id' => $categoryId, 'supplier_id' => $other->id, 'purchase_price' => 1000, 'selling_price' => 3000, 'stock_quantity' => 0, 'minimum_stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $this->actingAs($admin)->post('/stock-in', ['supplier_id' => $supplier->id, 'transaction_date' => today()->toDateString(), 'items' => [['item_id' => $item2->id, 'quantity' => 2, 'purchase_price' => 1000]]]);
        $this->check('existing item supplier is kept', $item2->fresh()->supplier_id === $other->id);

        $html = $this->actingAs($admin)->get('/items?supplier_id=' . $supplier->id)->getContent();
        $this->check('Items filter supplier shows item from stock in', str_contains($html, 'Amplas Halus Uji'));
        $this->check('Items filter supplier shows item bought there with other default supplier', str_contains($html, 'Kuas Pipih Uji'));
        $json = $this->get('/items?supplier_id=' . $supplier->id, $ajax)->json('html');
        $this->check('Items filter supplier works over AJAX', str_contains((string) $json, 'Amplas Halus Uji'));
        $this->check('Items search by stock-in supplier name', str_contains($this->get('/items?search=Amplasindo')->getContent(), 'Kuas Pipih Uji'));

        // Backfill for items stocked in before this fix
        DB::table('items')->where('id', $item->id)->update(['supplier_id' => null]);
        (require database_path('migrations/2026_09_29_000001_fill_item_supplier_from_stock_in.php'))->up();
        $this->check('migration fills supplier from stock in', $item->fresh()->supplier_id === $supplier->id);

        // Items search by an extra barcode
        Barcode::create(['item_id' => $item->id, 'barcode_type' => 'CODE128', 'barcode_value' => 'EXTRA998877', 'created_by' => $admin->id, 'is_active' => true]);
        $this->check('Items search by extra barcode', str_contains($this->get('/items?search=EXTRA998877')->getContent(), 'Amplas Halus Uji'));

        // No filter chosen -> every select starts at "All ..." (option value 0 used to be preselected)
        $html = $this->get('/items')->getContent();
        $this->check('Items status filter starts at All Status', !str_contains($html, 'value="0" selected'));
        $this->check('Barcodes filters start at All', !str_contains($this->get('/barcodes')->getContent(), 'value="0" selected'));
        $this->check('Items Inactive still selectable', str_contains($this->get('/items?is_active=0')->getContent(), 'value="0" selected'));

        // Pagination keeps the filters
        $html = $this->get('/items?stock_status=out_of_stock&is_active=1')->getContent();
        $this->check('Items pagination keeps filters', !str_contains($html, 'page=2') || str_contains($html, 'stock_status=out_of_stock'));
        $html = $this->get('/items?is_active=1')->getContent();
        $this->check('Items page 2 link carries filter', str_contains($html, 'is_active=1&amp;page=2') || str_contains($html, 'is_active=1&page=2'));

        // ---------- Stock In ----------
        $this->check('Stock In search by code', str_contains($this->get('/stock-in?search=' . $stockIn->transaction_code)->getContent(), $stockIn->transaction_code));
        $json = $this->get('/stock-in?search=' . $stockIn->transaction_code, $ajax)->json('html');
        $this->check('Stock In search by code over AJAX', str_contains((string) $json, $stockIn->transaction_code));
        $this->check('Stock In search excludes others', !str_contains($this->get('/stock-in?search=TIDAKADA999')->getContent(), $stockIn->transaction_code));

        // ---------- Barcodes (one row per item) ----------
        $r = $this->get('/barcodes');
        $this->check('Barcodes page has search box and filters', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'name="search"') && str_contains($r->getContent(), 'name="barcode_status"') && str_contains($r->getContent(), 'name="category_id"'), $this->describe($r));
        $this->check('Barcodes search by code finds the item', str_contains($this->get('/barcodes?search=EXTRA998877')->getContent(), 'Amplas Halus Uji'));
        $this->check('Barcodes search by item name shows its code', str_contains($this->get('/barcodes?search=Amplas+Halus')->getContent(), 'EXTRA998877'));
        $this->check('Barcodes filter "belum punya" hides items with a code', !str_contains($this->get('/barcodes?barcode_status=none&search=Amplas+Halus')->getContent(), 'EXTRA998877'));
        $this->check('Barcodes filter "sudah punya"', str_contains($this->get('/barcodes?barcode_status=has&search=Amplas+Halus')->getContent(), 'EXTRA998877'));
        $otherCategory = DB::table('categories')->where('id', '!=', $categoryId)->value('id');
        $this->check('Barcodes filter category', !str_contains($this->get("/barcodes?category_id=$otherCategory&search=Amplas+Halus")->getContent(), 'EXTRA998877') && str_contains($this->get("/barcodes?category_id=$categoryId&search=Amplas+Halus")->getContent(), 'EXTRA998877'));
        $this->check('kasir can use barcode search', $this->actingAs($kasir)->get('/barcodes?search=EXTRA')->getStatusCode() === 200);

        // ---------- Stock Adjustments ----------
        $this->actingAs($admin)->post('/stock-opname', ['location' => 'offline', 'reason' => 'damaged', 'notes' => 'rusak uji', 'items' => [['item_id' => $item->id, 'quantity' => 1]]]);
        $r = $this->get('/stock-adjustments');
        $this->check('Stock Adjustments has search box', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'name="search"'), $this->describe($r));
        $this->check('Stock Adjustments search by item', str_contains($this->get('/stock-adjustments?search=Amplas+Halus')->getContent(), 'Amplas Halus Uji'));
        $this->check('Stock Adjustments filter type', !str_contains($this->get('/stock-adjustments?type=increase&search=Amplas+Halus')->getContent(), 'Amplas Halus Uji'));
        $this->check('Stock Adjustments filter reason', str_contains($this->get('/stock-adjustments?reason=damaged')->getContent(), 'Amplas Halus Uji'));

        // ---------- Sales & Transaction History ----------
        $trx = $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 1]], 'paid_amount' => 5000, 'payment_method' => 'cash'])->json('transaction_code');
        $this->check('sale made', (bool) $trx);
        $this->check('History search by item name', str_contains($this->get('/transaction-history?search=Amplas+Halus')->getContent(), $trx));
        $this->check('History search by cashier', str_contains($this->get('/transaction-history?search=' . urlencode($kasir->name))->getContent(), $trx));
        $this->check('History search excludes others', !str_contains($this->get('/transaction-history?search=TIDAKADA999')->getContent(), $trx));
        $this->check('Sales search by item name', str_contains($this->actingAs($admin)->get('/transaction-history?search=Amplas+Halus')->getContent(), $trx));
        $this->check('Sales search excludes others', !str_contains($this->get('/transaction-history?search=TIDAKADA999')->getContent(), $trx));

        // ---------- Categories / Suppliers AJAX pagination keeps filters ----------
        $json = $this->get('/suppliers?search=Amplasindo', $ajax)->json();
        $this->check('Suppliers AJAX search', str_contains((string) ($json['html'] ?? ''), 'Toko Amplasindo'));
        $this->check('Categories AJAX responds', $this->get('/categories?search=a', $ajax)->json('html') !== null);

        // ---------- Kasir: manual input by name ----------
        $catalogItem = collect($this->actingAs($kasir)->getJson('/kasir/catalog')->json('items'))->firstWhere('id', $item->id);
        $this->check('kasir catalog has name and sku for name search', $catalogItem && $catalogItem['name'] === 'Amplas Halus Uji' && $catalogItem['sku'] === 'AMP-UJI');
        $page = $this->get('/kasir')->getContent();
        $this->check('kasir page has name search', str_contains($page, 'id="itemSuggestions"') && str_contains($page, 'ketik nama barang'));
        $noBarcode = Item::create(['name' => 'Palet Tanpa Barcode', 'sku' => 'PAL-NB', 'category_id' => $categoryId, 'purchase_price' => 1000, 'selling_price' => 7000, 'stock_quantity' => 3, 'minimum_stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $r = $this->postJson('/kasir/transaction', ['items' => [['id' => $noBarcode->id, 'quantity' => 1]], 'paid_amount' => 7000, 'payment_method' => 'cash']);
        $this->check('item without barcode can be sold (picked by name)', $r->json('success') === true && $noBarcode->fresh()->stock_quantity === 2, $this->describe($r));

        // ---------- Kasir only sees their own receipts / invoices / sales ----------
        $otherKasir = User::create(['name' => 'Kasir Lain', 'email' => 'kasir-lain@uji.test', 'password' => bcrypt('x12345678'), 'role' => 'kasir', 'is_active' => true, 'approval_status' => 'approved']);
        $ownId = \App\Models\Transaction::where('transaction_code', $trx)->value('id');
        foreach (["/kasir/receipt/$ownId", "/kasir/invoice/$ownId", "/transaction-history/$ownId"] as $u) {
            $this->check("other kasir blocked from $u", $this->actingAs($otherKasir)->get($u)->getStatusCode() === 404);
            $r = $this->actingAs($kasir)->get($u);
            $this->check("owner kasir can open $u", $r->getStatusCode() === 200, $this->describe($r));
            $this->check("admin can open $u", $this->actingAs($admin)->get($u)->getStatusCode() === 200);
        }

        // ---------- Barcode admin buttons hidden from kasir ----------
        $this->check('kasir sees no add-code button', !str_contains($this->actingAs($kasir)->get('/barcodes')->getContent(), 'onclick="assignBarcode('));
        $this->check('admin sees add-code button', str_contains($this->actingAs($admin)->get('/barcodes')->getContent(), 'onclick="assignBarcode('));

        // ---------- Global search ----------
        $results = collect($this->actingAs($admin)->getJson('/api/search/global?q=Amplasindo')->json());
        $this->check('global search finds supplier and stock in for admin', $results->contains('type', 'supplier') && $results->contains('type', 'stock-in'));
        $results = collect($this->actingAs($kasir)->getJson('/api/search/global?q=Amplas')->json());
        $this->check('global search hides admin pages from kasir', !$results->contains('type', 'item') && !$results->contains('type', 'supplier') && !$results->contains('type', 'stock-in'));
        $this->check('global search still finds kasir transactions', collect($this->getJson('/api/search/global?q=' . $trx)->json())->contains('type', 'transaction'));

        $this->assertChecksPassed();
    }
}
