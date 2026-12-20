<?php

namespace Tests\Feature;

use App\Models\Barcode;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\LocationStockMovement;
use App\Models\StockAdjustment;
use App\Models\StockIn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Short item form, stock-in per place, one opname form, shift on the kasir page, grouped menu. */
class SimplifiedFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $role): User
    {
        $this->app['auth']->forgetGuards();

        return User::where('role', $role)->where('approval_status', 'approved')->first();
    }

    private function item(array $more = []): Item
    {
        return Item::create($more + ['name' => 'Kuas Uji', 'category_id' => Category::first()->id, 'purchase_price' => 31337,
            'selling_price' => 50000, 'stock_quantity' => 10, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true]);
    }

    public function test_item_needs_only_the_essentials_and_gets_a_barcode(): void
    {
        $form = ['name' => 'Cat Uji', 'category_id' => Category::first()->id, 'purchase_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 3];
        $r = $this->actingAs($this->user('admin'))->post('/items', $form);
        $item = Item::where('name', 'Cat Uji')->first();
        $r->assertRedirect("/items/{$item->id}");
        $this->assertNotEmpty($item->sku);
        $this->assertSame('pcs', $item->unit);
        $this->assertSame('EAN13', $item->barcodes()->value('barcode_type'));
        $this->get("/items/{$item->id}")->assertSee('Cetak Label')->assertSee('Tambah Barang Lagi');

        // The packaging barcode is used when there is one, but never twice
        $this->post('/items', ['name' => 'Cat Kemasan', 'barcode_value' => '8991234567891'] + $form);
        $this->assertSame(1, Barcode::where('barcode_value', '8991234567891')->count());
        $this->post('/items', ['name' => 'Cat Dobel', 'barcode_value' => '8991234567891'] + $form)->assertSessionHasErrors('barcode_value');
        $this->assertFalse(Item::where('name', 'Cat Dobel')->exists());
    }

    public function test_stock_in_goes_to_the_chosen_place(): void
    {
        $item = $this->item();
        $supplier = Supplier::create(['name' => 'Uji', 'phone' => '1', 'address' => 'x', 'is_active' => true]);
        $form = fn (string $location, int $qty) => ['supplier_id' => $supplier->id, 'location' => $location, 'transaction_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => $qty, 'purchase_price' => 900]]];
        $stock = fn () => array_values(ItemStock::quantitiesOf($item->fresh())); // toko, online, gudang

        $this->actingAs($this->user('admin'))->post('/stock-in', $form('gudang_atas', 8));
        $in = StockIn::latest('id')->first();
        $this->assertSame([10, 0, 8], $stock());
        $this->assertEquals(900, $item->fresh()->purchase_price);
        $this->get("/stock-in/{$in->id}")->assertSee('Gudang');

        // A wrong place is corrected by editing: the goods move along
        $this->put("/stock-in/{$in->id}", $form('offline', 6));
        $this->assertSame([16, 0, 0], $stock());
        $this->put("/stock-in/{$in->id}", $form('gudang_atas', 6));
        $this->assertSame([10, 0, 6], $stock());

        // Already moved out of the gudang: neither less nor removed
        ItemStock::change($item, 'gudang_atas', -5, 'adjustment');
        $this->put("/stock-in/{$in->id}", $form('gudang_atas', 2))->assertSessionHasErrors('items');
        $this->delete("/stock-in/{$in->id}");
        $this->assertSame([10, 0, 1], $stock());
        $this->assertSame(6, (int) $in->fresh()->details()->sum('quantity'));

        ItemStock::change($item, 'gudang_atas', 5, 'adjustment');
        $this->delete("/stock-in/{$in->id}");
        $this->assertSame([10, 0, 0], $stock());
        $this->assertSame('stock_in_delete', LocationStockMovement::latest('id')->value('type'));
        $this->assertFalse(LocationStockMovement::whereNotNull('reference_id')->exists());
    }

    public function test_opname_takes_counted_totals_for_several_items(): void
    {
        $a = $this->item();
        $b = $this->item(['name' => 'Kanvas Uji', 'stock_quantity' => 4]);
        $c = $this->item(['name' => 'Palet Uji', 'stock_quantity' => 7]);
        $send = fn (string $reason, array $lines) => $this->post('/stock-opname', ['location' => 'offline', 'reason' => $reason,
            'items' => array_map(fn ($l) => ['item_id' => $l[0]->id, 'quantity' => $l[1], 'stock_seen' => $l[2] ?? null], $lines)]);
        $this->actingAs($this->user('admin'));

        $send('correction', [[$a, 12, 10], [$b, 0, 4], [$c, 7, 7]])->assertSessionHas('success', fn ($m) => str_contains($m, '2 barang') && str_contains($m, '1 barang sudah cocok'));
        $this->assertSame([12, 0, 7], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity, $c->fresh()->stock_quantity]);
        $this->assertSame(2, StockAdjustment::count());
        $this->assertSame(['decrease', 4], [StockAdjustment::where('item_id', $b->id)->value('type'), StockAdjustment::where('item_id', $b->id)->value('quantity')]);

        // Sold while counting: nothing is saved, not even the other items
        $a->fresh()->decrement('stock_quantity');
        $send('correction', [[$c, 5, 7], [$a, 12, 12]])->assertSessionHasErrors('items');
        $this->assertSame([11, 7], [$a->fresh()->stock_quantity, $c->fresh()->stock_quantity]);

        // Other reasons take off or add
        $send('damaged', [[$a, 1]]);
        $send('found', [[$c, 2]]);
        $this->assertSame([10, 9], [$a->fresh()->stock_quantity, $c->fresh()->stock_quantity]);
        $send('lost', [[$c, 10]])->assertSessionHasErrors('items');
        $send('lost', [[$c, 0]])->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(9, $c->fresh()->stock_quantity);

        $this->actingAs($this->user('kasir'))->get('/stock-opname')->assertRedirect();
    }

    public function test_new_item_is_added_from_within_stock_in(): void
    {
        $new = ['name' => 'Barang Cepat', 'category_id' => Category::first()->id, 'purchase_price' => 31337, 'selling_price' => 50000,
            'stock_quantity' => 0, 'barcode_value' => '8991234567891'];
        $r = $this->actingAs($this->user('admin'))->postJson('/items', $new)->assertCreated()
            ->assertJsonPath('item.codes.0', '8991234567891')->assertJsonPath('item.cost', null);
        $this->assertSame(Item::where('name', 'Barang Cepat')->value('id'), $r->json('item.id'));
        $this->postJson('/items', $new)->assertStatus(422)->assertJsonValidationErrors('barcode_value');
    }

    public function test_stock_in_offers_a_label_per_piece_without_packaging_barcode(): void
    {
        $own = $this->item(['name' => 'Label Toko']);
        $packaged = $this->item(['name' => 'Label Kemasan']);
        Barcode::create(['item_id' => $own->id, 'barcode_value' => Barcode::generateValue($own->id), 'barcode_type' => 'EAN13', 'is_active' => true, 'created_by' => $this->user('admin')->id]);
        Barcode::create(['item_id' => $packaged->id, 'barcode_value' => '8991234567891', 'barcode_type' => 'EAN13', 'is_active' => true, 'created_by' => $this->user('admin')->id]);
        $supplier = Supplier::create(['name' => 'Uji', 'phone' => '1', 'address' => 'x', 'is_active' => true]);

        $r = $this->actingAs($this->user('admin'))->post('/stock-in', ['supplier_id' => $supplier->id, 'location' => 'offline', 'transaction_date' => today()->toDateString(),
            'items' => [['item_id' => $own->id, 'quantity' => 7, 'purchase_price' => 1], ['item_id' => $packaged->id, 'quantity' => 9, 'purchase_price' => 1]]]);
        $in = StockIn::latest('id')->first();
        $r->assertRedirect("/stock-in/{$in->id}");
        $this->get("/stock-in/{$in->id}")->assertSee("name=\"items[{$own->id}]\" value=\"7\"", false)->assertSee("name=\"items[{$packaged->id}]\" value=\"0\"", false);
        $this->get("/barcodes/labels?items[{$own->id}]=7&items[{$packaged->id}]=0")->assertOk()->assertSee('Label Toko')->assertDontSee('Label Kemasan');
    }

    public function test_stock_forms_do_not_show_the_cost_to_admins(): void
    {
        $this->item();
        foreach (['/stock-in/create', '/stock-opname', '/stock-transfers/create', '/stock-locations/items'] as $url) {
            $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertSee('Kuas Uji')->assertDontSee('31337');
        }
        $this->actingAs($this->user('superadmin'))->get('/stock-in/create')->assertSee('31337');
    }

    public function test_menu_is_short_and_tabs_reach_the_grouped_pages(): void
    {
        $links = fn (User $user) => collect(\App\Support\Menu::groups($user))->sum(fn ($g) => count($g['links']));
        $this->assertSame([12, 10, 5], [$links($this->user('superadmin')), $links($this->user('admin')), $links($this->user('kasir'))]);

        $super = $this->user('superadmin');
        $this->actingAs($super)->get('/items')->assertSee('Bagian halaman')->assertSee('/suppliers"', false);
        $this->get('/settings')->assertSee('/audit-logs"', false)->assertSee('/sql-import"', false);
        $this->get('/reports')->assertDontSee('Bagian halaman');

        // Admins have one settings page only: no tabs, and no link to the owner's pages
        $this->actingAs($this->user('admin'))->get('/settings')->assertDontSee('Bagian halaman')->assertDontSee('/sql-import"', false);
        $this->get('/sales/12')->assertRedirect('/transaction-history/12');
        $this->get('/stock-adjustments/create')->assertRedirect('/stock-opname');
    }
}
