<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\Item;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\OfflineShiftReviewNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Selling needs an open shift, which can also be opened offline and sent later. */
class RequiredShiftTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected bool $requireShift = true;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kasir = $this->user('kasir');
        $this->actingAs($this->kasir);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->where('approval_status', 'approved')->first();
    }

    private function openShift(array $more = [])
    {
        return $this->postJson('/shifts', $more + ['client_uuid' => (string) Str::uuid(), 'opening_cash' => 100000]);
    }

    private function sell(array $more = [])
    {
        $item = Item::firstOrCreate(['name' => 'Kuas Uji'], ['category_id' => Category::first()->id, 'purchase_price' => 1000,
            'selling_price' => 5000, 'stock_quantity' => 50, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true]);

        return $this->postJson('/kasir/transaction', $more + ['client_uuid' => (string) Str::uuid(), 'paid_amount' => 5000,
            'items' => [['id' => $item->id, 'quantity' => 1, 'price' => 5000]]]);
    }

    private function reviews(): int
    {
        return DB::table('notifications')->where('type', OfflineShiftReviewNotification::class)
            ->where('notifiable_id', $this->user('superadmin')->id)->count();
    }

    public function test_kasir_is_locked_for_every_role_until_the_shift_is_open(): void
    {
        foreach (['kasir', 'admin', 'superadmin'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->user($role));
            $this->get('/kasir')->assertOk()->assertSee('class="row d-none" id="sellRow"', false);
            $this->sell()->assertStatus(422);

            $this->openShift()->assertOk()->assertJsonPath('shift.required', true);
            $this->get('/kasir')->assertSee('class="row" id="sellRow"', false);
            $this->sell()->assertOk();
        }
        $this->assertSame(3, CashShift::count());
    }

    public function test_opening_twice_keeps_one_shift(): void
    {
        $uuid = (string) Str::uuid();
        $this->openShift(['client_uuid' => $uuid])->assertOk();
        $this->openShift(['client_uuid' => $uuid, 'offline' => true, 'opened_at' => now()->toIso8601String()])->assertOk(); // answer got lost
        $this->openShift()->assertStatus(409)->assertJsonPath('shift.id', CashShift::first()->id);
        $this->assertSame(1, CashShift::count());
        $this->assertSame(0, $this->reviews());

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('admin'))->postJson('/shifts', ['client_uuid' => $uuid, 'opening_cash' => 1])->assertStatus(409);
    }

    public function test_shift_opened_offline_gets_its_sales(): void
    {
        $opened = now()->subHours(3)->startOfSecond();
        $this->openShift(['offline' => true, 'opened_at' => $opened->toIso8601String()])->assertOk();
        $shift = CashShift::first();
        $this->assertTrue($shift->opened_at->equalTo($opened));

        $r = $this->sell(['offline' => true, 'created_at' => $opened->copy()->addHour()->toIso8601String()])->assertJsonPath('needs_review', false);
        $this->assertSame($shift->id, Transaction::find($r->json('transaction_id'))->shift_id);
        // A device clock slightly behind still finds the shift
        $r = $this->sell(['offline' => true, 'created_at' => $opened->copy()->subMinutes(2)->toIso8601String()]);
        $this->assertSame($shift->id, Transaction::find($r->json('transaction_id'))->shift_id);
        $this->assertEquals(110000, $shift->summary()['expected_cash']);

        // No shift at that time: never lost, but an admin has to look
        $this->sell(['offline' => true, 'created_at' => now()->subDays(2)->toIso8601String()])->assertOk()->assertJsonPath('needs_review', true);
    }

    public function test_offline_shift_while_another_is_open_is_reported_once(): void
    {
        $this->openShift()->assertOk();
        $this->travel(5)->hours();
        $late = ['client_uuid' => (string) Str::uuid(), 'offline' => true, 'opened_at' => now()->subHour()->toIso8601String()];
        $this->openShift($late)->assertOk();
        $this->openShift($late)->assertOk();
        $this->assertSame(1, CashShift::count());
        $this->assertSame(1, $this->reviews());
    }

    public function test_impossible_device_time_is_corrected(): void
    {
        $this->openShift(['offline' => true, 'opened_at' => now()->addYear()->toIso8601String()])->assertOk();
        $this->assertTrue(CashShift::first()->opened_at->isToday());
        $this->assertSame(1, $this->reviews());
    }
}
