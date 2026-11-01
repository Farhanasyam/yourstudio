<?php

namespace Tests\Feature;

use App\Models\{Item, StockIn, Supplier, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_kasir_dashboard_shows_only_their_own_sales(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $other = User::create(['name' => 'Kasir Lain', 'email' => 'lain@uji.test', 'password' => bcrypt('x12345678'), 'role' => 'kasir', 'is_active' => true, 'approval_status' => 'approved']);
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['stock_quantity' => 100, 'selling_price' => 11111, 'is_active' => true]);

        $mine = $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 1]], 'paid_amount' => 11111])->json('transaction_code');
        $theirs = $this->actingAs($other)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 7]], 'paid_amount' => 77777])->json('transaction_code');
        $supplier = Supplier::first() ?? Supplier::create(['name' => 'Supplier Uji', 'is_active' => true]);
        StockIn::create(['supplier_id' => $supplier->id, 'user_id' => $admin->id, 'transaction_date' => now(), 'total_amount' => 4242424, 'status' => 'completed']);

        $html = $this->actingAs($kasir)->get('/dashboard')->getContent();
        $this->check('own sale listed', str_contains($html, $mine));
        $this->check('other kasir sale hidden', !str_contains($html, $theirs));
        $this->check('store takings hidden (88.888)', !str_contains($html, '88,888') && !str_contains($html, '88.888'));
        $this->check('own takings shown as "Saya"', str_contains($html, 'Penjualan Saya Hari Ini') && str_contains($html, '11,111'));
        $this->check('stock-in purchase amounts hidden', !str_contains($html, 'Recent Stock Ins') && !str_contains($html, '4,242,424'));

        $html = $this->actingAs($admin)->get('/dashboard')->getContent();
        $this->check('admin still sees the whole store', str_contains($html, $theirs) && str_contains($html, '88,888') && str_contains($html, '4,242,424'));

        $this->assertChecksPassed();
    }

    public function test_harga_beli_and_margin_are_for_the_super_admin_only(): void
    {
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $super = User::where('role', 'superadmin')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['purchase_price' => 31337, 'selling_price' => 50000]);

        foreach (['/items', "/items/{$item->id}", "/items/{$item->id}/edit"] as $url) {
            $html = $this->actingAs($admin)->get($url)->getContent();
            $this->check("admin: no harga beli on $url", !str_contains($html, '31.337') && !str_contains($html, '31337') && !str_contains($html, 'Profit Margin'));
        }
        $html = $this->actingAs($super)->get("/items/{$item->id}")->getContent();
        $this->check('super admin sees harga beli and margin', str_contains($html, '31.337') && str_contains($html, 'Profit Margin'));

        // An admin's save leaves the harga beli alone, even if one is sent
        $this->actingAs($admin)->put("/items/{$item->id}", [
            'name' => $item->name, 'sku' => $item->sku, 'category_id' => $item->category_id, 'purchase_price' => 1,
            'selling_price' => 55000, 'stock_quantity' => $item->stock_quantity, 'original_stock_quantity' => $item->stock_quantity,
            'minimum_stock' => 0, 'unit' => 'pcs',
        ]);
        $this->check('admin save keeps harga beli', (float) $item->fresh()->purchase_price === 31337.0 && (float) $item->fresh()->selling_price === 55000.0);

        // The JSON APIs never carry the harga beli (nor user account details), whoever asks
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $code = \App\Models\Barcode::where('item_id', $item->id)->value('barcode_value');
        $r = $this->actingAs($kasir)->postJson('/barcodes/search', ['barcode_value' => $code]);
        $this->check('barcode search: item without harga beli', $r->json('data.item.id') === $item->id
            && !str_contains($r->getContent(), 'purchase_price') && !str_contains($r->getContent(), '31337') && !str_contains($r->getContent(), '@'), $r->getContent());

        $item->update(['stock_quantity' => 5, 'is_active' => true]);
        $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 1]], 'paid_amount' => 55000]);
        foreach ([$kasir, $admin] as $user) {
            $r = $this->actingAs($user)->getJson('/api/recent-transactions');
            $this->check("recent transactions ({$user->role}): no cost", count($r->json('data')) > 0
                && !str_contains($r->getContent(), 'cost_price') && !str_contains($r->getContent(), '31337') && !str_contains($r->getContent(), '@'), $r->getContent());
        }

        $guide = $this->actingAs($admin)->get('/panduan')->getContent();
        $this->check('guide tells admins harga beli is the owner\'s', str_contains($guide, 'hanya terlihat oleh Super Admin'));

        $this->assertChecksPassed();
    }
}
