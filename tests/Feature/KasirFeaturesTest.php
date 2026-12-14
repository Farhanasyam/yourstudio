<?php

namespace Tests\Feature;

use App\Models\{Item, SystemSetting, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class KasirFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_payment_methods_discount_customer_and_cancellation(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $item = Item::create(['name' => 'Kanvas Fitur', 'sku' => 'KF-1', 'category_id' => DB::table('categories')->value('id'), 'purchase_price' => 1000, 'selling_price' => 10000, 'stock_quantity' => 50, 'minimum_stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $sell = fn (User $u, array $extra = []) => $this->actingAs($u)->postJson('/kasir/transaction', array_merge(['items' => [['id' => $item->id, 'quantity' => 2]], 'paid_amount' => 20000, 'payment_method' => 'cash'], $extra));

        // ---------- payment methods are stored as chosen (card/qris used to become cash) ----------
        foreach (['cash', 'card', 'transfer', 'qris'] as $method) {
            $id = $sell($kasir, ['payment_method' => $method])->json('transaction_id');
            $this->check("payment method $method saved", Transaction::find($id)?->payment_method === $method);
        }
        $this->check('kasir page offers Transfer', str_contains($this->actingAs($kasir)->get('/kasir')->getContent(), 'value="transfer"'));

        // ---------- discount ----------
        $r = $sell($kasir, ['discount_amount' => 5000, 'paid_amount' => 15000, 'customer_name' => '  Bu Sari  ']);
        $t = Transaction::find($r->json('transaction_id'));
        $this->check('discount sale saved', $t && (float) $t->subtotal === 20000.0 && (float) $t->discount_amount === 5000.0 && (float) $t->total_amount === 15000.0 && (float) $t->change_amount === 0.0, $this->describe($r));
        $this->check('customer name saved trimmed', $t && $t->customer_name === 'Bu Sari');

        $this->check('discount above subtotal rejected', $sell($kasir, ['discount_amount' => 25000, 'paid_amount' => 0])->getStatusCode() === 422);
        $this->check('payment below discounted total rejected', $sell($kasir, ['discount_amount' => 5000, 'paid_amount' => 14000])->getStatusCode() === 422);
        $r = $sell($kasir, ['discount_amount' => 20000, 'paid_amount' => 0]);
        $this->check('100% discount allowed by default (free sale, paid 0)', $r->json('success') === true, $this->describe($r));

        // Cap for kasir via System Settings (admin not capped)
        $this->actingAs($admin)->put('/settings', ['settings' => ['max_discount_percent' => '10']]);
        $this->check('max discount setting saved', SystemSetting::get('max_discount_percent') === 10.0);
        $r = $sell($kasir, ['discount_amount' => 3000, 'paid_amount' => 17000]);
        $this->check('kasir over max discount rejected', $r->getStatusCode() === 422 && str_contains((string) $r->json('message'), '10%'), $this->describe($r));
        $this->check('kasir within max discount OK', $sell($kasir, ['discount_amount' => 2000, 'paid_amount' => 18000])->json('success') === true);
        $this->check('admin not capped', $sell($admin, ['discount_amount' => 3000, 'paid_amount' => 17000])->json('success') === true);
        $this->check('catalog sends max discount to kasir page', (string) $this->actingAs($kasir)->getJson('/kasir/catalog')->json('settings.max_discount_percent') === '10');

        // Offline sale over the cap already happened: saved, flagged for review
        $r = $sell($kasir, ['offline' => true, 'client_uuid' => (string) Str::uuid(), 'discount_amount' => 5000, 'paid_amount' => 15000, 'items' => [['id' => $item->id, 'quantity' => 2, 'price' => 10000]]]);
        $off = Transaction::find($r->json('transaction_id'));
        $this->check('offline over-cap discount saved + needs review', $off && (float) $off->discount_amount === 5000.0 && $off->needs_review && str_contains((string) $off->notes, 'batas kasir'), $this->describe($r));

        // ---------- customer + discount on receipt, invoice, history ----------
        $receipt = $this->actingAs($kasir)->get("/kasir/receipt/{$t->id}")->getContent();
        $this->check('receipt shows customer and discount', str_contains($receipt, 'Bu Sari') && str_contains($receipt, '- Rp 5.000') && str_contains($receipt, 'Subtotal'));
        $invoice = $this->get("/kasir/invoice/{$t->id}")->getContent();
        $this->check('invoice prefilled with customer, shows discount', str_contains($invoice, 'value="Bu Sari"') && str_contains($invoice, '- Rp 5.000'));
        $this->check('history search by customer', str_contains($this->get('/transaction-history?search=Sari')->getContent(), $t->transaction_code));

        // ---------- cancellation ----------
        $stockBefore = $item->fresh()->stock_quantity;
        $r = $this->actingAs($kasir)->post("/transaction-history/{$t->id}/cancel", ['cancel_reason' => 'x']);
        $this->check('kasir cannot cancel', $r->getStatusCode() === 403 || $r->isRedirect() && Transaction::find($t->id)->status === 'completed', $this->describe($r));
        $this->check('kasir sees no cancel button', !str_contains($this->get("/transaction-history/{$t->id}")->getContent(), 'Batalkan Transaksi</button>'));

        $this->actingAs($admin)->post("/transaction-history/{$t->id}/cancel", ['cancel_reason' => '']);
        $this->check('reason required', Transaction::find($t->id)->status === 'completed' && session('errors')?->has('cancel_reason'));

        $monthBefore = $this->completedSalesThisMonth();
        $r = $this->actingAs($admin)->post("/transaction-history/{$t->id}/cancel", ['cancel_reason' => 'Barang dikembalikan']);
        $t->refresh();
        $this->check('admin cancels', $t->status === 'cancelled' && $t->cancelled_by === $admin->id && $t->cancel_reason === 'Barang dikembalikan' && $t->cancelled_at !== null, $this->describe($r));
        $this->check('stock returned', $item->fresh()->stock_quantity === $stockBefore + 2, 'stock=' . $item->fresh()->stock_quantity);
        $this->check('cancelled sale drops out of sales total', abs($monthBefore - $this->completedSalesThisMonth() - 15000) < 0.01);

        $this->actingAs($admin)->post("/transaction-history/{$t->id}/cancel", ['cancel_reason' => 'lagi']);
        $this->check('second cancel does not return stock again', $item->fresh()->stock_quantity === $stockBefore + 2);

        $show = $this->get("/transaction-history/{$t->id}")->getContent();
        $this->check('detail shows cancellation info', str_contains($show, 'Transaksi dibatalkan') && str_contains($show, 'Barang dikembalikan') && str_contains($show, $admin->name));
        $this->check('receipt marked cancelled', str_contains($this->get("/kasir/receipt/{$t->id}")->getContent(), 'DIBATALKAN'));
        $inv = $this->get("/kasir/invoice/{$t->id}")->getContent();
        $this->check('invoice marked cancelled, not paid', str_contains($inv, 'DIBATALKAN') && !str_contains($inv, '>LUNAS<'));

        // ---------- removed dead parts ----------
        $this->check('sales/sale_details tables dropped', !Schema::hasTable('sales') && !Schema::hasTable('sale_details'));
        $this->check('sales create route gone', $this->actingAs($admin)->get('/sales/create')->getStatusCode() === 404);
        $this->check('leaked report page gone', !file_exists(public_path('zz_m_report_70.html')));
        $this->check('logo is small', filesize(public_path('img/yourstudio.png')) < 200 * 1024);

        $this->assertChecksPassed();
    }

    public function test_scanned_code_is_kept_and_over_stock_sale_follows_setting(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $item = Item::create(['name' => 'Kuas Scan', 'sku' => 'KS-1', 'barcode' => '2000001000017', 'category_id' => DB::table('categories')->value('id'), 'purchase_price' => 1000, 'selling_price' => 5000, 'stock_quantity' => 2, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true]);
        $sell = fn (array $line, int $paid) => $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [$line], 'paid_amount' => $paid, 'payment_method' => 'cash']);

        // ---------- the code the cashier scanned is stored on the line ----------
        $r = $sell(['id' => $item->id, 'quantity' => 1, 'barcode' => '2000001000017'], 5000);
        $line = Transaction::find($r->json('transaction_id'))?->transactionItems()->first();
        $this->check('scanned barcode stored on transaction line', $line && $line->barcode_scanned === '2000001000017', $this->describe($r));
        $r = $sell(['id' => $item->id, 'quantity' => 1], 5000);
        $line = Transaction::find($r->json('transaction_id'))?->transactionItems()->first();
        $this->check('item picked by name: no scanned code', $line && $line->barcode_scanned === '', $this->describe($r));

        // ---------- stock is now 0: refused by default ----------
        $this->check('setting exists, off by default', SystemSetting::where('key', 'allow_sell_without_stock')->exists() && !SystemSetting::get('allow_sell_without_stock', false));
        $this->check('over stock refused by default', $sell(['id' => $item->id, 'quantity' => 3], 15000)->getStatusCode() === 422);
        $this->check('scan of empty item refused by default', $this->actingAs($kasir)->postJson('/kasir/search-barcode', ['barcode' => '2000001000017'])->json('success') === false);

        // ---------- "Boleh Jual Melebihi Stok" on: sold, stock negative, flagged for review ----------
        $this->actingAs($admin)->put('/settings', ['settings' => ['allow_sell_without_stock' => '1']]);
        $this->check('catalog sends the setting', (string) $this->actingAs($kasir)->getJson('/kasir/catalog')->json('settings.allow_sell_without_stock') === '1');
        $this->check('scan of empty item allowed', $this->actingAs($kasir)->postJson('/kasir/search-barcode', ['barcode' => '2000001000017'])->json('success') === true);
        $r = $sell(['id' => $item->id, 'quantity' => 3], 15000);
        $t = Transaction::find($r->json('transaction_id'));
        $this->check('over stock sale saved and flagged', $t && $t->needs_review && !$t->is_offline && str_contains((string) $t->notes, 'Stok Kuas Scan menjadi -3'), $this->describe($r));
        $this->check('stock went negative', $item->fresh()->stock_quantity === -3);
        $this->check('admin notified with non-offline title', DB::table('notifications')->where('data', 'like', '%Transaksi Perlu Dicek%')->exists());

        // ---------- the kasir page prints the receipt in a hidden frame: that copy doesn't print itself ----------
        $receipt = $this->actingAs($kasir)->get("/kasir/receipt/{$t->id}")->getContent();
        $this->check('normal receipt still auto prints', str_contains($receipt, 'const AUTO_PRINT = true'));
        $embedded = $this->actingAs($kasir)->get("/kasir/receipt/{$t->id}?embed=1")->getContent();
        $this->check('embedded receipt does not auto print', str_contains($embedded, 'const AUTO_PRINT = false'));

        $this->assertChecksPassed();
    }

    /** Sum of completed sales this month (what the Sales page and reports count). */
    private function completedSalesThisMonth(): float
    {
        return (float) Transaction::where('status', 'completed')
            ->whereBetween('transaction_date', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total_amount');
    }
}
