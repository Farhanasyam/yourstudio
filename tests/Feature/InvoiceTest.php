<?php

namespace Tests\Feature;

use App\Models\{Item, SystemSetting, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_invoice_page_and_superadmin_invoice_settings(): void
    {
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $superadmin = User::where('role', 'superadmin')->first();

        // ---------- defaults exist after seeding ----------
        $this->check('invoice settings seeded', SystemSetting::where('group', 'invoice')->count() === 10);

        // ---------- invoice for a sale ----------
        $item = Item::create(['name' => 'Kanvas Invoice', 'sku' => 'INV-T1', 'category_id' => DB::table('categories')->value('id'), 'purchase_price' => 1000, 'selling_price' => 25000, 'stock_quantity' => 10, 'minimum_stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $trxId = $this->actingAs($kasir)->postJson('/kasir/transaction', ['items' => [['id' => $item->id, 'quantity' => 2]], 'paid_amount' => 60000, 'payment_method' => 'cash'])->json('transaction_id');
        $this->check('sale created', (bool) $trxId);

        $r = $this->actingAs($kasir)->get("/kasir/invoice/$trxId");
        $html = $r->getContent();
        $this->check('kasir can open invoice', $r->getStatusCode() === 200, $this->describe($r));
        $this->check('invoice shows logo', str_contains($html, 'img/yourstudio.png'));
        $this->check('no customer name -> "Ditagihkan Kepada" hidden, add button shown', str_contains($html, 'class="party customer-empty" id="customerBlock"') && str_contains($html, 'Tambah Pelanggan'));
        $this->check('invoice has Download PDF button with file name', str_contains($html, 'id="downloadPdfBtn"') && str_contains($html, '"Invoice-INV-' . now()->format('Ymd') . '-' . str_pad($trxId, 6, '0', STR_PAD_LEFT) . '.pdf"'));
        $this->check('invoice shows item and total', str_contains($html, 'Kanvas Invoice') && str_contains($html, 'Rp 50.000') && str_contains($html, 'Rp 10.000'));
        $this->check('invoice number uses prefix and id', str_contains($html, 'INV/' . now()->format('Ymd') . '/' . str_pad($trxId, 6, '0', STR_PAD_LEFT)));
        $this->check('invoice shows default title', str_contains($html, '>INVOICE<'));
        $this->check('empty payment info is hidden', !str_contains($html, 'Informasi Pembayaran'));
        $this->check('receipt links to invoice', str_contains($this->get("/kasir/receipt/$trxId")->getContent(), "/kasir/invoice/$trxId"));

        // ---------- only superadmin can edit ----------
        $this->check('kasir blocked from invoice settings', $this->actingAs($kasir)->get('/invoice-settings')->getStatusCode() !== 200);
        $this->check('admin blocked from invoice settings', $this->actingAs($admin)->get('/invoice-settings')->getStatusCode() !== 200);
        $this->actingAs($admin)->put('/invoice-settings', ['settings' => ['invoice_title' => 'HACK']]);
        $this->check('admin cannot change invoice title', SystemSetting::where('key', 'invoice_title')->value('value') === 'INVOICE');
        $this->actingAs($admin)->put('/settings', ['settings' => ['invoice_title' => 'HACK2']]);
        $this->check('admin cannot change invoice via system settings', SystemSetting::where('key', 'invoice_title')->value('value') === 'INVOICE');
        $this->check('system settings page hides invoice group', !str_contains($this->actingAs($admin)->get('/settings')->getContent(), 'invoice_title'));

        $r = $this->actingAs($superadmin)->get('/invoice-settings');
        $this->check('superadmin opens invoice settings', $r->getStatusCode() === 200, $this->describe($r));

        $r = $this->actingAs($superadmin)->put('/invoice-settings', ['settings' => [
            'invoice_title' => 'FAKTUR',
            'invoice_number_prefix' => 'YS',
            'invoice_intro' => 'Halo pelanggan',
            'invoice_payment_info' => "BCA 123\na.n. Toko",
            'invoice_notes' => '',
            'invoice_signature_label' => 'Salam,',
            'invoice_signature_name' => 'Pemilik',
            'invoice_footer' => 'Footer <b>Invoice</b>',
            'invoice_show_cashier' => '0',
        ]]);
        $this->check('superadmin saves', $r->isRedirect(route('invoice-settings.index')), $this->describe($r));

        $html = $this->actingAs($kasir)->get("/kasir/invoice/$trxId")->getContent();
        foreach (['FAKTUR', 'YS/', 'Halo pelanggan', 'BCA 123<br />', 'Salam,', 'Pemilik', 'Footer &lt;b&gt;Invoice&lt;/b&gt;'] as $txt) {
            $this->check("invoice shows '$txt'", str_contains($html, $txt));
        }
        $this->check('empty notes hidden', !str_contains($html, '>Catatan<'));
        $this->check('cashier hidden when off', !str_contains($html, '<td>Kasir</td>'));

        $r = $this->actingAs($superadmin)->put('/invoice-settings', ['settings' => ['invoice_title' => '', 'invoice_number_prefix' => 'A/B']]);
        $this->check('invalid input rejected', session('errors') && session('errors')->has('settings.invoice_title') && session('errors')->has('settings.invoice_number_prefix'));
        $this->check('invalid input not saved', SystemSetting::where('key', 'invoice_title')->value('value') === 'FAKTUR');

        // ---------- Info Payment at the bottom ----------
        $this->actingAs($superadmin)->put('/invoice-settings', ['settings' => [
            'invoice_title' => 'INVOICE',
            'invoice_payment_title' => 'Info Payment',
            'invoice_payment_info' => "BCA - 6225021949\na.n Nabila H. N.",
            'invoice_signature_label' => 'Hormat kami,',
        ]]);
        $html = $this->actingAs($kasir)->get("/kasir/invoice/$trxId")->getContent();
        $this->check('Info Payment block in the bottom row', str_contains($html, '<div class="bottom-row">') && str_contains($html, '<div class="pay-title">Info Payment</div>') && str_contains($html, 'BCA - 6225021949<br />') && str_contains($html, 'a.n Nabila H. N.'));
        $this->check('Info Payment comes after the totals', strpos($html, 'class="pay-title"') > strpos($html, 'class="totals"'));

        // ---------- LUNAS / BELUM LUNAS ----------
        $this->check('new sale invoice is LUNAS', !str_contains($html, 'class="invoice is-unpaid"') && str_contains($html, 'value="paid" selected'));
        // A paid cash sale is money in the drawer: a kasir can't take it out of the shift's count
        $r = $this->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'unpaid']);
        $this->check('kasir cannot mark a cash sale BELUM LUNAS', $r->getStatusCode() === 403 && \App\Models\Transaction::find($trxId)->payment_status === 'paid', $this->describe($r));
        $r = $this->actingAs($admin)->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'unpaid']);
        $this->check('admin marks invoice BELUM LUNAS', $r->json('success') === true && \App\Models\Transaction::find($trxId)->payment_status === 'unpaid', $this->describe($r));
        $this->actingAs($kasir);
        $html = $this->get("/kasir/invoice/$trxId")->getContent();
        $this->check('unpaid invoice shows BELUM LUNAS + Sisa Tagihan', str_contains($html, 'class="invoice is-unpaid"') && str_contains($html, 'value="unpaid" selected') && str_contains($html, 'Sisa Tagihan'));
        $this->check('invalid payment status rejected', $this->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'maybe'])->getStatusCode() === 422);
        $otherKasir = User::create(['name' => 'Kasir B', 'email' => 'kasir-b@uji.test', 'password' => bcrypt('x12345678'), 'role' => 'kasir', 'is_active' => true, 'approval_status' => 'approved']);
        $this->check('other kasir cannot change status', $this->actingAs($otherKasir)->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'paid'])->getStatusCode() === 404);
        $this->check('status unchanged by other kasir', \App\Models\Transaction::find($trxId)->payment_status === 'unpaid');
        $this->check('kasir marks it LUNAS again (puts cash back in the count)', $this->actingAs($kasir)->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'paid'])->json('success') === true && \App\Models\Transaction::find($trxId)->payment_status === 'paid');
        // ---------- payment method from the invoice toolbar ----------
        $this->actingAs($kasir);
        $this->check('invoice has payment method selector', str_contains($this->get("/kasir/invoice/$trxId")->getContent(), 'id="paymentMethodSelect"'));
        $r = $this->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'transfer']);
        $this->check('kasir cannot turn a cash sale into transfer', $r->getStatusCode() === 403 && \App\Models\Transaction::find($trxId)->payment_method === 'cash', $this->describe($r));
        $r = $this->actingAs($admin)->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'transfer']);
        $this->actingAs($kasir);
        $t = \App\Models\Transaction::find($trxId);
        $this->check('switch to transfer: saved, paid = total, no change', $r->json('success') === true && $t->payment_method === 'transfer' && (float) $t->paid_amount === (float) $t->total_amount && (float) $t->change_amount === 0.0, $this->describe($r));
        $this->check('status untouched when only method changes', $t->payment_status === 'paid');
        $this->check('invoice shows Transfer Bank', str_contains($this->get("/kasir/invoice/$trxId")->getContent(), '<div style="font-weight:600;font-size:14px;padding-top:6px" id="paymentMethodText">Transfer Bank</div>'));
        $this->check('switch to qris', $this->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'qris'])->json('payment_method') === 'qris');
        $this->check('back to cash keeps amounts', $this->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'cash'])->json('paid_amount') == (float) $t->total_amount);
        $this->check('invalid method rejected', $this->postJson("/kasir/invoice/$trxId/payment", ['payment_method' => 'bitcoin'])->getStatusCode() === 422);
        $this->check('empty request rejected', $this->postJson("/kasir/invoice/$trxId/payment", [])->getStatusCode() === 422);

        \App\Models\Transaction::whereKey($trxId)->update(['status' => 'cancelled']);
        $this->check('cancelled invoice: no status change, no selector', $this->postJson("/kasir/invoice/$trxId/payment", ['payment_status' => 'unpaid'])->getStatusCode() === 422 && !str_contains($this->get("/kasir/invoice/$trxId")->getContent(), 'id="paymentStatusSelect"'));

        $this->assertChecksPassed();
    }
}
