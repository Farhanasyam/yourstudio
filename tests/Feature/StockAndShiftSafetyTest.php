<?php

namespace Tests\Feature;

use App\Models\{AuditLog, CashShift, Item, ItemStock, StockAdjustment, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockAndShiftSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_offline_sale_goes_to_the_shift_it_was_made_in(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['stock_quantity' => 10, 'selling_price' => 50000, 'is_active' => true]);
        $this->actingAs($kasir);

        // Shift A: one sale made offline, cash counted at closing includes it, but it hadn't synced yet
        $this->travelTo(now()->setTime(9, 0));
        $this->post('/shifts', ['opening_cash' => 0]);
        $shiftA = CashShift::openFor($kasir->id);
        $soldAt = now()->addMinutes(30);
        $this->travelTo(now()->setTime(13, 0));
        $this->post("/shifts/{$shiftA->id}/close", ['counted_cash' => 50000]);
        $this->check('A closed with +50.000 before sync', (float) $shiftA->fresh()->cash_difference === 50000.0);

        // Shift B opens, then the offline sale syncs
        $this->travelTo(now()->setTime(14, 0));
        $this->post('/shifts', ['opening_cash' => 0]);
        $shiftB = CashShift::openFor($kasir->id);
        $r = $this->postJson('/kasir/transaction', [
            'items' => [['id' => $item->id, 'quantity' => 1, 'price' => 50000]], 'paid_amount' => 50000, 'payment_method' => 'cash',
            'offline' => true, 'client_uuid' => (string) Str::uuid(), 'created_at' => $soldAt->toIso8601String(),
        ]);
        $trx = Transaction::find($r->json('transaction_id'));
        $this->check('sale is in shift A', $trx && $trx->shift_id === $shiftA->id, json_encode($r->json()));
        $this->check('A now adds up', (float) $shiftA->fresh()->expected_cash === 50000.0 && (float) $shiftA->fresh()->cash_difference === 0.0);
        $this->check('B untouched', $shiftB->summary()['expected_cash'] === 0.0);
        $this->check('flagged for review', (bool) $trx->needs_review && str_contains($trx->notes, 'sudah ditutup'));

        // An offline sale from during shift B goes to B
        $r = $this->postJson('/kasir/transaction', [
            'items' => [['id' => $item->id, 'quantity' => 1, 'price' => 50000]], 'paid_amount' => 50000,
            'offline' => true, 'client_uuid' => (string) Str::uuid(), 'created_at' => now()->toIso8601String(),
        ]);
        $this->check('sale during B goes to B', Transaction::find($r->json('transaction_id'))?->shift_id === $shiftB->id);

        $this->assertChecksPassed();
    }

    public function test_stock_and_import_safety(): void
    {
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $super = User::where('role', 'superadmin')->first();
        $item = Item::orderBy('id')->first();
        $item->update(['stock_quantity' => 5]);

        // Deleting an increase whose goods were sold is refused (stock would go negative)
        $this->actingAs($admin)->post('/stock-adjustments', ['item_id' => $item->id, 'type' => 'increase', 'quantity' => 10,
            'reason' => array_key_first(StockAdjustment::REASONS), 'adjustment_date' => now()->toDateString()]);
        $adjustment = StockAdjustment::latest('id')->first();
        $item->update(['stock_quantity' => 3]); // most of it sold
        $this->delete("/stock-adjustments/{$adjustment->id}");
        $this->check('adjustment delete refused, stock kept', StockAdjustment::whereKey($adjustment->id)->exists() && $item->fresh()->stock_quantity === 3);

        // Items with transfers can't be deleted (their transfer history would go with them)
        $other = Item::orderByDesc('id')->first();
        $other->update(['stock_quantity' => 4]);
        $this->post('/stock-transfers', ['from_location' => ItemStock::OFFLINE, 'to_location' => ItemStock::GUDANG_ATAS,
            'transfer_date' => now()->toDateString(), 'items' => [['item_id' => $other->id, 'quantity' => 4]]]);
        $this->post('/stock-transfers', ['from_location' => ItemStock::GUDANG_ATAS, 'to_location' => ItemStock::OFFLINE,
            'transfer_date' => now()->toDateString(), 'items' => [['item_id' => $other->id, 'quantity' => 4]]]);
        $this->delete("/items/{$other->id}");
        $this->check('item with transfers not deleted', Item::whereKey($other->id)->exists());

        // SQL import: stock can't be set, and every changed item gets its own audit entry
        $this->actingAs($super);
        $upload = fn (string $sql) => $this->post('/sql-import', ['sql_file' => UploadedFile::fake()->createWithContent('x.sql', $sql), 'dry_run' => '0']);
        $upload("UPDATE items SET stock_quantity = 999 WHERE id = {$item->id};");
        $this->check('stock_quantity refused', $item->fresh()->stock_quantity === 3 && str_contains((string) session('error'), 'stock_quantity'));
        $upload("UPDATE items SET selling_price = 77777 WHERE id = {$item->id};");
        $entry = AuditLog::where('auditable_type', Item::class)->where('auditable_id', $item->id)->where('description', 'like', '%Import SQL%')->latest('id')->first();
        $this->check('per-item audit entry', $entry && (float) ($entry->new_values['selling_price'] ?? 0) === 77777.0, json_encode($entry?->new_values));
        $this->check('only changed items logged', AuditLog::where('description', 'like', '%Import SQL x.sql%')->where('auditable_type', Item::class)->count() === 1);

        $this->assertChecksPassed();
    }
}
