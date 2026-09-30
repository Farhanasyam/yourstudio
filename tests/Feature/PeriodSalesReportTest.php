<?php

namespace Tests\Feature;

use App\Models\{Category, Item, Report, SystemSetting, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PeriodSalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_daily_monthly_and_yearly_sales_reports(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        SystemSetting::set('store_name', 'Studio Uji Laporan');

        $item = Item::create(['name' => 'Barang Laporan', 'sku' => 'RPT-001', 'category_id' => Category::first()->id,
            'purchase_price' => 4000, 'selling_price' => 10000, 'stock_quantity' => 50, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true]);

        // Today: 3 x 10.000 with 1.000 discount, and 1 x 10.000; a cancelled sale doesn't count
        $this->actingAs($kasir)->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'discount_amount' => 1000, 'paid_amount' => 29000, 'items' => [['id' => $item->id, 'quantity' => 3]]]);
        $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $r = $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 10000, 'items' => [['id' => $item->id, 'quantity' => 1]]]);
        $cancelId = $r->json('transaction_id');
        // Earlier this year (another month, unless it is January): 2 x 10.000
        $this->postJson('/kasir/transaction', ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 20000, 'items' => [['id' => $item->id, 'quantity' => 2]]]);
        $older = Transaction::latest('id')->first();
        $older->update(['transaction_date' => today()->startOfYear()->setTime(10, 0)]);
        $sameMonth = today()->month === 1;

        $this->app['auth']->forgetGuards();
        $this->actingAs($super);
        $this->post("/transaction-history/{$cancelId}/cancel", ['cancel_reason' => 'batal']);

        // ---------- Daily ----------
        $r = $this->post('/reports', ['type' => 'daily_sales', 'period_date' => today()->toDateString()]);
        $daily = Report::where('type', 'daily_sales')->latest('id')->first();
        $s = $daily->data['summary'] ?? [];
        $this->check('daily: created with an automatic name', $daily && str_starts_with($daily->name, 'Laporan Penjualan Harian - '), $this->describe($r));
        $this->check('daily: one row per completed transaction', count($daily->data['data']) === (today()->isSameDay($older->transaction_date) ? 3 : 2), json_encode($daily->data['data']));
        $this->check('daily: totals net of discount, profit after cost',
            $s['transaction_count'] === (today()->isSameDay($older->transaction_date) ? 3 : 2)
            && (today()->isSameDay($older->transaction_date) || ((float) $s['net_sales'] === 39000.0 && (float) $s['total_cost'] === 16000.0 && (float) $s['gross_profit'] === 23000.0)),
            json_encode($s));
        $this->check('daily: cancelled sale counted separately', $s['cancelled_count'] === 1, json_encode($s));
        $this->check('daily: payment methods and best sellers', count($daily->data['payments']) >= 1 && ($daily->data['top_items'][0]['item_sku'] ?? null) === 'RPT-001');

        $page = $this->get("/reports/{$daily->id}");
        $html = $page->getContent();
        $this->check('daily: official document page', $page->getStatusCode() === 200 && str_contains($html, 'img/yourstudio.png')
            && str_contains($html, 'Studio Uji Laporan') && str_contains($html, 'LAP/') && str_contains($html, 'Mengetahui'), $this->describe($page));

        // ---------- Monthly ----------
        $this->post('/reports', ['type' => 'monthly_sales', 'period_month' => today()->format('Y-m')]);
        $monthly = Report::where('type', 'monthly_sales')->latest('id')->first();
        $this->check('monthly: one row per day of the month', count($monthly->data['data']) === today()->daysInMonth, (string) count($monthly->data['data']));
        $todayRow = collect($monthly->data['data'])->firstWhere('date', today()->toDateString());
        $this->check('monthly: today\'s row', $todayRow && (float) $todayRow['net_sales'] >= 39000.0, json_encode($todayRow));
        $this->check('monthly: period label', ($monthly->data['period']['label'] ?? '') === today()->locale('id')->translatedFormat('F Y'), json_encode($monthly->data['period']));
        $this->check('monthly: page renders', $this->get("/reports/{$monthly->id}")->getStatusCode() === 200);

        // ---------- Yearly ----------
        $this->post('/reports', ['type' => 'yearly_sales', 'period_year' => today()->year]);
        $yearly = Report::where('type', 'yearly_sales')->latest('id')->first();
        $this->check('yearly: saved', (bool) $yearly);
        if ($yearly) {
            $rows = collect($yearly->data['data']);
            $this->check('yearly: twelve months', $rows->count() === 12, (string) $rows->count());
            $this->check('yearly: includes the older sale', (float) $yearly->data['summary']['net_sales'] === 59000.0 && $yearly->data['summary']['transaction_count'] === 3, json_encode($yearly->data['summary']));
            $this->check('yearly: January row', $sameMonth || (float) $rows->firstWhere('month', today()->format('Y') . '-01')['net_sales'] === 20000.0, json_encode($rows->first()));
            $this->check('yearly: period label', ($yearly->data['period']['label'] ?? '') === 'Tahun ' . today()->year);
            $this->check('yearly: page renders', $this->get("/reports/{$yearly->id}")->getStatusCode() === 200);
        }

        $this->check('index page with quick period reports', str_contains($this->get('/reports')->getContent(), 'Laporan Penjualan Cepat'));

        $this->assertChecksPassed();
    }
}
