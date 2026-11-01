<?php

namespace Tests\Feature;

use App\Models\{CashShift, Item, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemEditKeepsSalesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function form(Item $item, array $changes): array
    {
        return array_merge([
            'name' => $item->name, 'sku' => $item->sku, 'category_id' => $item->category_id,
            'purchase_price' => 5000, 'selling_price' => 10000, 'stock_quantity' => $item->stock_quantity,
            'original_stock_quantity' => $item->stock_quantity, 'minimum_stock' => 0, 'unit' => 'pcs',
        ], $changes);
    }

    public function test_saving_the_edit_form_keeps_sales_made_while_it_was_open(): void
    {
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['stock_quantity' => 10, 'selling_price' => 10000, 'is_active' => true]);

        // Admin opens Edit (stock 10), a kasir sells 3, admin saves a new price
        $form = $this->form($item->fresh(), ['selling_price' => 12000]);
        $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 3]], 'paid_amount' => 30000]);
        $this->check('sale took 3', $item->fresh()->stock_quantity === 7);
        $this->actingAs($admin)->put("/items/{$item->id}", $form);
        $this->check('price saved', (float) $item->fresh()->selling_price === 12000.0);
        $this->check('sale is not undone', $item->fresh()->stock_quantity === 7, (string) $item->fresh()->stock_quantity);

        // Stock typed in the form: the change is applied to the current stock
        $form = $this->form($item->fresh(), []); // shows 7
        $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 2]], 'paid_amount' => 30000]);
        $this->actingAs($admin)->put("/items/{$item->id}", array_merge($form, ['stock_quantity' => 17])); // +10
        $this->check('typed +10 on top of the sale', $item->fresh()->stock_quantity === 15, (string) $item->fresh()->stock_quantity);

        // A change that would go below zero because of sales meanwhile is refused
        $form = $this->form($item->fresh(), []); // shows 15
        $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 14]], 'paid_amount' => 200000]);
        $r = $this->actingAs($admin)->put("/items/{$item->id}", array_merge($form, ['stock_quantity' => 0])); // -15, but only 1 left
        $this->check('negative result refused', $item->fresh()->stock_quantity === 1 && session('error'), (string) $item->fresh()->stock_quantity);

        $this->assertChecksPassed();
    }

    public function test_kasir_cannot_take_cash_out_of_the_shift_count(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['stock_quantity' => 10, 'selling_price' => 100000, 'is_active' => true]);

        $this->actingAs($kasir)->post('/shifts', ['opening_cash' => 0]);
        $shift = CashShift::openFor($kasir->id);
        $trxId = $this->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 1]], 'paid_amount' => 100000, 'payment_method' => 'cash'])->json('transaction_id');
        $this->check('cash expected', $shift->summary()['expected_cash'] === 100000.0);

        $this->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'qris']);
        $this->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'unpaid']);
        $this->check('still expected after kasir tries', $shift->summary()['expected_cash'] === 100000.0 && Transaction::find($trxId)->payment_method === 'cash');

        $this->assertChecksPassed();
    }
}
