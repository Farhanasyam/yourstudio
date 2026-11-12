<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Barcode, Item, ItemShopeePrice, User};
use App\Services\SqlImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SqlImportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function upload(string $sql, bool $dryRun = false, string $name = 'harga.sql')
    {
        return $this->post('/sql-import', [
            'sql_file' => UploadedFile::fake()->createWithContent($name, $sql),
            'dry_run' => $dryRun ? '1' : '0',
        ]);
    }

    public function test_price_list_sql_imports_through_the_super_admin_page(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $admin = User::where('role', 'admin')->first();
        $sql = file_get_contents(database_path('sql/harga_barang_2026_11.sql'));

        if ($admin) {
            $r = $this->actingAs($admin)->get('/sql-import');
            $this->check('admin cannot open the page', in_array($r->status(), [302, 403], true), (string) $r->status());
        }

        $this->actingAs($super);
        $page = $this->get('/sql-import');
        $this->check('page opens and lists the bundled file', $page->status() === 200 && str_contains($page->getContent(), 'harga_barang_2026_11.sql'));
        $this->check('bundled file downloads', $this->get('/sql-import/files/harga_barang_2026_11.sql')->getStatusCode() === 200);
        $this->check('other files are not served', $this->get('/sql-import/files/..%2F..%2F.env')->getStatusCode() === 404);

        // Like an install that already has an item of the list (same SKU), priced and in stock
        $mat = Item::where('name', 'Cutting Mat A5')->first();
        $mat->update(['sku' => 'CUTMAT-A5-HIJAU', 'selling_price' => 18600, 'stock_quantity' => 7]);
        ItemShopeePrice::create(['item_id' => $mat->id, 'profit' => 6000, 'service_fee' => 1250, 'packaging_cost' => 1000, 'service_rate' => 10.5, 'category_rate' => 9.5, 'price' => 18600]);
        $count = Item::count();
        $barcodes = Barcode::where('item_id', $mat->id)->count();

        // Dry run: nothing changes
        $r = $this->upload($sql, true);
        $result = session('import_result');
        $this->check('dry run ok', $r->isRedirect() && $result && $result['dry_run'] && $result['statements'] === 697, json_encode($result));
        $this->check('dry run reports the changes', ($result['changes']['items']['INSERT'] ?? 0) === 231);
        $this->check('dry run saves nothing', Item::count() === $count && ItemShopeePrice::count() === 1
            && !Item::where('sku', 'CDAS-WHITE-250')->exists());

        // Real import
        $this->upload($sql);
        $clay = Item::where('sku', 'CDAS-WHITE-250')->first();
        $this->check('profit and packaging', $clay && (float) $clay->shopeePrice->profit === 6026.0 && (float) $clay->shopeePrice->packaging_cost === 700.0);
        $new = Item::where('sku', 'DPS-2B')->first();
        $this->check('new item', $new && $new->name === 'Drawing Pencil Maries 2B' && (float) $new->purchase_price === 1535.0
            && (float) $new->selling_price === 2235.0 && $new->category->name === 'Aksesoris Clay');
        $this->check('same name, one item per sku', Item::where('name', 'Paint By Number 20x20cm')->count() === 30);
        $this->check('bundle category', Item::where('sku', 'BKEY-BEAR-A')->first()->category->name === 'Paket Bundling');
        $this->check('added item got an EAN-13', Barcode::where('item_id', $new->id)->where('barcode_type', 'EAN13')->exists());
        $this->check('items without a list sku are left alone', Item::where('name', 'Clay White 250 Gram')->exists());

        $mat->refresh();
        $this->check('existing item keeps stock and gets the prices of the list', $mat->sku === 'CUTMAT-A5-HIJAU' && $mat->stock_quantity === 7
            && (float) $mat->purchase_price === 5700.0 && (float) $mat->selling_price === 6800.0);
        $this->check('existing item gets no second barcode', Barcode::where('item_id', $mat->id)->count() === $barcodes);
        $shopee = $mat->shopeePrice;
        $this->check('existing shopee row keeps fees and price', (float) $shopee->profit === 6030.0 && (float) $shopee->packaging_cost === 1100.0
            && (float) $shopee->service_fee === 1250.0 && (float) $shopee->category_rate === 9.5 && (float) $shopee->price === 18600.0);
        $this->check('232 shopee rows', ItemShopeePrice::count() === 232, (string) ItemShopeePrice::count());
        $this->check('audit log written', AuditLog::where('event', 'sql_import')->count() === 1);

        // Again: nothing doubles
        $this->upload($sql);
        $this->check('second import adds nothing', Item::count() === $count + 231 && ItemShopeePrice::count() === 232);

        $this->assertChecksPassed();
    }

    public function test_dangerous_sql_is_refused_and_nothing_changes(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $this->actingAs($super);
        $item = Item::orderBy('id')->first();
        $role = fn () => User::find($super->id)->role;

        $refused = [
            'other table' => "UPDATE users SET role = 'kasir';",
            'read other table' => "UPDATE items SET description = (SELECT password FROM users LIMIT 1);",
            'join other table' => "UPDATE items, users SET items.name = users.email;",
            'drop' => 'DROP TABLE items;',
            'truncate' => 'TRUNCATE item_shopee_prices;',
            'delete items' => 'DELETE FROM items;',
            'select' => 'SELECT * FROM items;',
            'file write' => "UPDATE items SET name = 'x' WHERE id = 0 INTO OUTFILE '/tmp/x';",
            'sleep' => 'UPDATE items SET name = name WHERE SLEEP(1) = 0;',
            'hidden in comment' => "UPDATE items SET name = 'x' WHERE id = {$item->id}; /*! DROP TABLE items */ DELETE FROM users;",
        ];
        foreach ($refused as $label => $sql) {
            $this->upload("UPDATE items SET description = 'diubah' WHERE id = {$item->id};\n" . $sql);
            $this->check("refused: $label", session('error') && str_contains(session('error'), 'Tidak ada yang diubah'), (string) session('error'));
        }
        $this->check('nothing changed', Item::find($item->id)->description !== 'diubah' && $role() === 'superadmin' && Item::count() > 0);

        // A statement that fails rolls back the ones before it
        $this->upload("UPDATE items SET description = 'diubah' WHERE id = {$item->id};\nUPDATE items SET no_such_column = 1;");
        $this->check('failed statement rolls back', str_contains((string) session('error'), 'Perintah ke-2 gagal') && Item::find($item->id)->description !== 'diubah');

        // Quoted ; and keywords inside text are fine
        $this->upload("-- komentar\nUPDATE items SET description = 'Drop; it''s -- fine /* ok */' WHERE id = {$item->id};");
        $this->check('quoted text with ; and keywords', Item::find($item->id)->description === "Drop; it's -- fine /* ok */", (string) session('error'));

        $this->check('wrong extension refused', $this->upload('UPDATE items SET name = name;', false, 'harga.php')->isRedirect() && session('error'));
        $this->check('splitter', count(SqlImport::split("a;'b;c';\n-- d;\n/* e; */ f")) === 3);

        $this->assertChecksPassed();
    }
}
