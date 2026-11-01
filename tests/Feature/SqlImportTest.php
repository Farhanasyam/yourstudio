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

        // Like an install seeded before the price list: old spelling, one item missing
        Item::where('name', 'Palet Lukis Mini')->update(['name' => 'Pallet Lukis Mini']);
        Item::where('name', 'Cutting Mat A5')->delete();
        $count = Item::count();

        // Dry run: nothing changes
        $r = $this->upload($sql, true);
        $result = session('import_result');
        $this->check('dry run ok', $r->isRedirect() && $result && $result['dry_run'] && $result['statements'] === 382, json_encode($result));
        $this->check('dry run reports the changes', ($result['changes']['item_shopee_prices']['INSERT'] ?? 0) === 88);
        $this->check('dry run saves nothing', Item::count() === $count && ItemShopeePrice::count() === 0
            && (float) Item::where('name', 'Clay White 250 Gram')->value('selling_price') === 0.0);

        // Real import
        $this->upload($sql);
        $clay = Item::where('name', 'Clay White 250 Gram')->first();
        $this->check('harga modal and jual', (float) $clay->purchase_price === 11600.0 && (float) $clay->selling_price === 21400.0);
        $shopee = $clay->shopeePrice;
        $this->check('shopee figures like the spreadsheet', $shopee && $shopee->netPrice() === 17350.0 && $shopee->suggestedPrice() === 21354.0
            && $shopee->adminFee() === 4013.0 && $shopee->profit20() === 3470.0);
        $this->check('88 shopee rows', ItemShopeePrice::count() === 88, (string) ItemShopeePrice::count());
        $pinsel = Item::where('name', 'Pinsel')->first();
        $this->check('modal-only item', (float) $pinsel->purchase_price === 2000.0 && !$pinsel->shopeePrice);
        $this->check('old spelling renamed', Item::where('name', 'Palet Lukis Mini')->value('selling_price') == 4090 && !Item::where('name', 'Pallet Lukis Mini')->exists());
        $mat = Item::where('name', 'Cutting Mat A5')->first();
        $this->check('missing item added', $mat && (float) $mat->selling_price === 18600.0 && $mat->category->name === 'Aksesoris Clay');
        $this->check('added item got an EAN-13', Barcode::where('item_id', $mat?->id)->where('barcode_type', 'EAN13')->exists());
        $this->check('audit log written', AuditLog::where('event', 'sql_import')->count() === 1);

        // Again: nothing doubles
        $this->upload($sql);
        $this->check('second import adds nothing', Item::count() === $count + 1 && ItemShopeePrice::count() === 88);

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
