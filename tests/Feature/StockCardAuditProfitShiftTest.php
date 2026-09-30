<?php

namespace Tests\Feature;

use App\Models\{AuditLog, CashShift, Category, Item, Report, StockAdjustment, StockIn, StockMovement, Supplier, SystemSetting, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockCardAuditProfitShiftTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $super;
    private User $admin;
    private User $kasir;

    public function test_stock_card_audit_log_profit_and_shifts(): void
    {
        $this->super = User::where('role', 'superadmin')->first();
        $this->admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $this->kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();

        $item = $this->stockCard();
        $this->auditLog($item);
        $this->profit();
        $this->shifts();

        $this->assertChecksPassed();
    }

    private function stockCard(): Item
    {
        $cat = Category::first();
        $sup = Supplier::create(['name' => 'Supplier Kartu', 'is_active' => true]);

        $this->actingAs($this->admin)->post('/items', ['name' => 'Barang Kartu', 'sku' => 'KRT-001', 'category_id' => $cat->id,
            'purchase_price' => 4000, 'selling_price' => 10000, 'stock_quantity' => 5, 'minimum_stock' => 0, 'unit' => 'pcs']);
        $item = Item::where('sku', 'KRT-001')->first();
        $this->check('new item: opening stock on the card', $item && $item->stockMovements()->where('type', 'initial')->value('quantity') === 5);

        $this->post('/stock-in', ['supplier_id' => $sup->id, 'transaction_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 10, 'purchase_price' => 5000]]]);
        $stockIn = StockIn::latest('id')->first();
        $line = $item->stockMovements()->where('type', 'stock_in')->first();
        $this->check('stock in on the card with its code', $line && $line->quantity === 10 && $line->reference_code === $stockIn->transaction_code && $line->user_id === $this->admin->id);

        $this->post('/stock-adjustments', ['item_id' => $item->id, 'type' => 'decrease', 'quantity' => 2, 'reason' => 'damaged', 'adjustment_date' => today()->toDateString()]);
        $adj = StockAdjustment::latest('id')->first();
        $this->put("/stock-adjustments/{$adj->id}", ['item_id' => $item->id, 'type' => 'decrease', 'quantity' => 3, 'reason' => 'damaged', 'adjustment_date' => today()->toDateString()]);
        $edits = $item->stockMovements()->where('type', 'adjustment_edit')->get();
        $this->check('editing an adjustment: one line with the net change', $edits->count() === 1 && $edits->first()->quantity === -1, $edits->toJson());

        $this->put("/stock-in/{$stockIn->id}", ['supplier_id' => $sup->id, 'transaction_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 12, 'purchase_price' => 5000]]]);
        $edits = $item->stockMovements()->where('type', 'stock_in_edit')->get();
        $this->check('editing a stock in: one line with the net change', $edits->count() === 1 && $edits->first()->quantity === 2, $edits->toJson());

        $r = $this->actingAs($this->kasir)->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'items' => [['id' => $item->id, 'quantity' => 3]], 'paid_amount' => 30000]);
        $sale = Transaction::find($r->json('transaction_id'));
        $this->check('sale on the card', $sale && $item->stockMovements()->where('type', 'sale')->where('reference_id', $sale->id)->value('quantity') === -3, json_encode($r->json()));

        $this->actingAs($this->admin)->post("/transaction-history/{$sale->id}/cancel", ['cancel_reason' => 'Salah input']);
        $this->check('cancellation on the card', $item->stockMovements()->where('type', 'sale_cancel')->value('quantity') === 3);

        // Stock edited directly in the item form
        $this->put("/items/{$item->id}", ['name' => 'Barang Kartu', 'sku' => 'KRT-001', 'category_id' => $cat->id,
            'purchase_price' => 5000, 'selling_price' => 10000, 'stock_quantity' => 20, 'minimum_stock' => 0, 'unit' => 'pcs']);
        $this->check('stock changed in the item form on the card', $item->stockMovements()->where('type', 'item_edit')->exists());

        // The card adds up: every line starts where the previous one ended, and ends at today's stock
        $lines = $item->stockMovements()->orderBy('id')->get();
        $chained = true;
        $balance = 0;
        foreach ($lines as $l) {
            $chained = $chained && $l->stock_before === $balance && $l->stock_after === $l->stock_before + $l->quantity;
            $balance = $l->stock_after;
        }
        $this->check('card lines chain and end at the current stock', $chained && $balance === (int) $item->fresh()->stock_quantity, $lines->toJson());

        $r = $this->get("/stock-card?item_id={$item->id}&start_date=" . today()->toDateString());
        $this->check('stock card page', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Barang Kartu') && str_contains($r->getContent(), $stockIn->transaction_code), $this->describe($r));
        $r = $this->get('/stock-card?type=sale');
        $this->check('all movements page', $r->getStatusCode() === 200, $this->describe($r));
        $r = $this->actingAs($this->kasir)->get('/stock-card');
        $this->check('kasir cannot open the stock card', $r->getStatusCode() === 403 || $r->isRedirect(), $this->describe($r));

        // Deleting the stock in: the card keeps the code, the link is dropped
        $this->actingAs($this->super)->post('/transaction-history/bulk-delete', ['transaction_ids' => [$sale->id]]);
        $this->check('deleted sale: card keeps the code, drops the id',
            $item->stockMovements()->where('type', 'sale')->where('reference_code', $sale->transaction_code)->whereNull('reference_id')->exists());

        return $item;
    }

    private function auditLog(Item $item): void
    {
        $this->check('item creation audited', AuditLog::where('event', 'created')->where('auditable_type', Item::class)->where('auditable_id', $item->id)->where('user_id', $this->admin->id)->exists());

        $update = AuditLog::where('event', 'updated')->where('auditable_type', Item::class)->where('auditable_id', $item->id)->latest('id')->first();
        $this->check('item update audited with old and new values, without stock', $update && isset($update->new_values['purchase_price']) && !array_key_exists('stock_quantity', $update->new_values ?? []), $update?->toJson() ?? 'none');

        $before = AuditLog::where('auditable_type', Item::class)->count();
        $item->stockMovementAs('other')->decrement('stock_quantity', 1);
        $this->check('stock-only change not in the audit log', AuditLog::where('auditable_type', Item::class)->count() === $before);

        $this->check('cancellation audited', AuditLog::where('event', 'cancelled')->where('auditable_type', Transaction::class)->exists());
        $this->check('deleted sale audited', AuditLog::where('event', 'deleted')->where('auditable_type', Transaction::class)->where('user_id', $this->super->id)->exists());

        $this->app['auth']->forgetGuards();
        $this->post('/login', ['email' => $this->kasir->email, 'password' => 'salah-password']);
        $this->check('failed login audited', AuditLog::where('event', 'login_failed')->where('description', 'like', '%' . $this->kasir->email . '%')->exists());

        $this->actingAs($this->super);
        $this->put('/settings', ['settings' => ['store_name' => 'Toko Audit']]);
        $log = AuditLog::where('auditable_type', SystemSetting::class)->latest('id')->first();
        $this->check('setting change audited', $log && ($log->new_values['value'] ?? null) === 'Toko Audit', $log?->toJson() ?? 'none');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->kasir)->post('/profile', ['name' => $this->kasir->name, 'email' => $this->kasir->email,
            'current_password' => 'password123', 'new_password' => 'passwordbaru', 'new_password_confirmation' => 'passwordbaru']);
        $hash = $this->kasir->fresh()->password;
        $this->check('password change audited', AuditLog::where('auditable_type', User::class)->where('auditable_id', $this->kasir->id)->get()->contains(fn ($l) => ($l->new_values['password'] ?? null) === '(diubah)'));
        $this->check('password hash never stored in the audit log', !AuditLog::where('old_values', 'like', '%$2y$%')->orWhere('new_values', 'like', '%$2y$%')->exists() && !AuditLog::where('new_values', 'like', '%' . substr($hash, 10, 20) . '%')->exists());
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->super);

        $r = $this->get('/audit-logs?subject=Item&event=updated');
        $this->check('audit log page', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Barang Kartu'), $this->describe($r));
        foreach ([$this->admin, $this->kasir] as $u) {
            $this->app['auth']->forgetGuards();
            $r = $this->actingAs($u)->get('/audit-logs');
            $this->check("{$u->role} cannot open the audit log", $r->getStatusCode() === 403 || $r->isRedirect(), $this->describe($r));
        }
    }

    private function profit(): void
    {
        $cat = Category::first();
        $item = Item::create(['name' => 'Barang Laba', 'sku' => 'LBA-001', 'category_id' => $cat->id,
            'purchase_price' => 6000, 'selling_price' => 10000, 'stock_quantity' => 50, 'minimum_stock' => 0, 'unit' => 'pcs']);
        $other = Item::create(['name' => 'Barang Laba 2', 'sku' => 'LBA-002', 'category_id' => $cat->id,
            'purchase_price' => 0, 'selling_price' => 5000, 'stock_quantity' => 50, 'minimum_stock' => 0, 'unit' => 'pcs']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin);
        // 2 x 10.000 + 2 x 5.000 = 30.000, discount 3.000 → the item carries 2.000, the other 1.000
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'discount_amount' => 3000, 'paid_amount' => 27000,
            'items' => [['id' => $item->id, 'quantity' => 2], ['id' => $other->id, 'quantity' => 2]]]);
        $sale = Transaction::find($r->json('transaction_id'));
        $this->check('cost price stored on the sale line', $sale && (float) $sale->transactionItems()->where('item_id', $item->id)->value('cost_price') === 6000.0, json_encode($r->json()));

        // A cancelled sale doesn't count
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $this->post("/transaction-history/{$r->json('transaction_id')}/cancel", ['cancel_reason' => 'batal']);

        // Later purchase price changes don't rewrite past profit
        $item->update(['purchase_price' => 9000]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->super)->post('/reports', ['type' => 'profit_analysis', 'name' => 'Laba', 'start_date' => today()->toDateString(), 'end_date' => today()->toDateString()]);
        $report = Report::where('type', 'profit_analysis')->latest('id')->first();
        $row = collect($report->data['data'] ?? [])->firstWhere('item_sku', 'LBA-001');
        $this->check('profit per item: net of its discount share, at cost when sold',
            $row && $row['total_sold'] === 2 && (float) $row['gross_sales'] === 20000.0 && (float) $row['discount'] === 2000.0
            && (float) $row['total_cost'] === 12000.0 && (float) $row['gross_profit'] === 6000.0, json_encode($row));
        $row2 = collect($report->data['data'] ?? [])->firstWhere('item_sku', 'LBA-002');
        $this->check('item sold without purchase price is flagged', $row2 && $row2['missing_purchase_price'] === 'Ya', json_encode($row2));
        $this->check('summary counts items without purchase price', ($report->data['summary']['items_missing_purchase_price'] ?? 0) >= 1, json_encode($report->data['summary'] ?? null));

        $r = $this->get("/reports/{$report->id}");
        $this->check('profit report page shows margin as percent', $r->getStatusCode() === 200 && str_contains($r->getContent(), '%'), $this->describe($r));
    }

    private function shifts(): void
    {
        $item = Item::where('sku', 'LBA-001')->first();
        $kasir2 = User::create(['name' => 'Kasir Shift', 'email' => 'shift@x.com', 'password' => Hash::make('password'), 'role' => 'kasir', 'approval_status' => 'approved', 'is_active' => true]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->kasir);
        $r = $this->post('/shifts', ['opening_cash' => 100000]);
        $shift = CashShift::openFor($this->kasir->id);
        $this->check('open a shift', $shift && (float) $shift->opening_cash === 100000.0, $this->describe($r));
        $this->post('/shifts', ['opening_cash' => 5]);
        $this->check('cannot open a second shift', CashShift::where('user_id', $this->kasir->id)->count() === 1);
        $this->check('open shift audited', AuditLog::where('event', 'shift_opened')->where('user_id', $this->kasir->id)->exists());

        $cash = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 20000, 'payment_method' => 'cash', 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'payment_method' => 'qris', 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $this->check('sale goes into the open shift', Transaction::find($cash->json('transaction_id'))?->shift_id === $shift->id, json_encode($cash->json()));

        $r = $this->get('/kasir');
        $this->check('kasir page shows the shift', str_contains($r->getContent(), 'Shift sejak'), $this->describe($r));
        $r = $this->get("/shifts/{$shift->id}");
        $this->check('shift page', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Rp 110.000'), $this->describe($r));

        $this->app['auth']->forgetGuards();
        $r = $this->actingAs($kasir2)->get("/shifts/{$shift->id}");
        $this->check("another kasir cannot see the shift", $r->getStatusCode() === 403, $this->describe($r));
        $r = $this->post("/shifts/{$shift->id}/close", ['counted_cash' => 1]);
        $this->check("another kasir cannot close the shift", $r->getStatusCode() === 403 && CashShift::find($shift->id)->isOpen(), $this->describe($r));
        $r = $this->get('/shifts');
        $this->check('kasir list shows only own shifts', $r->getStatusCode() === 200 && !str_contains($r->getContent(), "/shifts/{$shift->id}\""), $this->describe($r));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->kasir)->post("/shifts/{$shift->id}/close", ['counted_cash' => 105000, 'closing_note' => 'kurang 5rb']);
        $shift->refresh();
        $this->check('close: expected = opening + cash sales, difference counted',
            !$shift->isOpen() && (float) $shift->expected_cash === 110000.0 && (float) $shift->non_cash_sales === 10000.0
            && (float) $shift->cash_difference === -5000.0 && $shift->transaction_count === 2, $shift->toJson());
        $r = $this->post("/shifts/{$shift->id}/close", ['counted_cash' => 110000]);
        $this->check('closed shift cannot be closed again', (float) $shift->fresh()->counted_cash === 105000.0, $this->describe($r));

        // Sale after closing: no shift
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $this->check('sale without an open shift has none', $r->json('success') === true && Transaction::find($r->json('transaction_id'))->shift_id === null, json_encode($r->json()));

        // Store requires a shift
        SystemSetting::set('require_cash_shift', true, 'boolean');
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $this->check('required shift: online sale refused', $r->getStatusCode() === 422 && str_contains($r->json('message'), 'shift'), json_encode($r->json()));
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'offline' => true, 'transaction_code' => 'OFF-20260929000000-7777',
            'created_at' => now()->subMinutes(5)->toIso8601String(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1, 'price' => 10000]]]);
        $this->check('required shift: offline sale still accepted', $r->json('success') === true, json_encode($r->json()));

        // Admin sees and can close anyone's shift
        $this->app['auth']->forgetGuards();
        $this->actingAs($kasir2)->post('/shifts', ['opening_cash' => 0]);
        $open = CashShift::openFor($kasir2->id);
        $this->app['auth']->forgetGuards();
        $r = $this->actingAs($this->admin)->get('/shifts?status=open');
        $this->check('admin sees all shifts', $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Kasir Shift'), $this->describe($r));
        $this->post("/shifts/{$open->id}/close", ['counted_cash' => 0]);
        $open->refresh();
        $this->check('admin closes a forgotten shift', !$open->isOpen() && $open->closed_by === $this->admin->id && (float) $open->cash_difference === 0.0, $open->toJson());
    }
}
