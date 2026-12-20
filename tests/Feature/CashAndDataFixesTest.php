<?php

namespace Tests\Feature;

use App\Models\{Barcode, CashShift, CashShiftMovement, Item, Report, Transaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashAndDataFixesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $role, string $email): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => bcrypt('x'), 'role' => $role, 'is_active' => true, 'approval_status' => 'approved']);
    }

    private function item(string $sku): Item
    {
        return Item::create(['name' => "Barang {$sku}", 'sku' => $sku, 'category_id' => DB::table('categories')->value('id'), 'purchase_price' => 1000, 'selling_price' => 10000, 'stock_quantity' => 50, 'minimum_stock' => 0, 'unit' => 'pcs', 'is_active' => true]);
    }

    private function sell(User $user, Item $item, string $method = 'cash', array $extra = []): int
    {
        return $this->actingAs($user)->postJson('/kasir/transaction', $extra + ['items' => [['id' => $item->id, 'quantity' => 1, 'price' => 10000]], 'paid_amount' => 10000, 'payment_method' => $method])->json('transaction_id');
    }

    private function openShift(User $user): CashShift
    {
        $this->travel(1)->hours();
        $this->actingAs($user)->post('/shifts', ['opening_cash' => 100000]);
        return CashShift::openFor($user->id);
    }

    private function closeShift(User $user, CashShift $shift, int $counted): void
    {
        $this->travel(1)->hours();
        $this->actingAs($user)->post("/shifts/{$shift->id}/close", ['counted_cash' => $counted]);
    }

    private function pay(User $user, int $id, array $change)
    {
        return $this->actingAs($user)->postJson("/kasir/invoice/{$id}/payment", $change);
    }

    private function cancel(User $admin, int $id)
    {
        return $this->actingAs($admin)->post("/transaction-history/{$id}/cancel", ['cancel_reason' => 'retur']);
    }

    private function expected(CashShift $shift): float
    {
        return $shift->fresh()->summary()['expected_cash'];
    }

    public function test_refund_and_settlement_count_in_the_shift_open_now(): void
    {
        $kasir = $this->user('kasir', 'kas@uji.test');
        $admin = $this->user('admin', 'adm@uji.test');
        $item = $this->item('UJI-KAS');

        // ---------- same open shift: the sale just drops out, no movement ----------
        $first = $this->openShift($kasir);
        $this->cancel($admin, $this->sell($kasir, $item));
        $this->check('cancel in the open shift', $this->expected($first) === 100000.0 && CashShiftMovement::count() === 0);

        $sale = $this->sell($kasir, $item);
        $credit = $this->sell($kasir, $item, 'qris');
        $wrong = $this->sell($kasir, $item, 'qris');
        $late = $this->sell($kasir, $item, 'qris');
        $this->pay($kasir, $credit, ['payment_status' => 'unpaid']);
        $this->pay($kasir, $late, ['payment_status' => 'unpaid']);
        $this->closeShift($kasir, $first, 110000);
        $this->check('first shift closed without difference', (float) $first->fresh()->cash_difference === 0.0);

        // ---------- refund of a closed shift's sale ----------
        $second = $this->openShift($kasir);
        $r = $this->cancel($admin, $sale);
        $this->check('refund leaves the open drawer', $this->expected($second) === 90000.0, (string) $this->expected($second));
        $this->check('admin is told which shift', str_contains((string) session('success'), 'Refund tunai Rp 10.000'), $this->describe($r));
        $this->cancel($admin, $sale);
        $this->check('cancelling twice refunds once', $this->expected($second) === 90000.0);

        // ---------- unpaid invoice settled in cash: status and method are saved one after the other ----------
        $this->pay($kasir, $credit, ['payment_status' => 'paid']);
        $this->check('paid non-cash: no cash yet', $this->expected($second) === 90000.0);
        $this->pay($kasir, $credit, ['payment_method' => 'cash']);
        $this->check('settlement enters the open drawer', $this->expected($second) === 100000.0, (string) $this->expected($second));
        $this->pay($admin, $credit, ['payment_status' => 'unpaid']);
        $this->check('settlement undone', $this->expected($second) === 90000.0);
        $this->pay($kasir, $credit, ['payment_status' => 'paid']);
        $this->check('settled again once', $this->expected($second) === 100000.0);
        $this->check('first shift keeps its count, also recomputed', (float) $first->fresh()->expected_cash === 110000.0 && $this->expected($first) === 110000.0, (string) $this->expected($first));

        // ---------- wrong method chosen in the closed shift: a correction, no cash moves now ----------
        $this->pay($kasir, $wrong, ['payment_method' => 'cash']);
        $first->refresh();
        $this->check('correction belongs to the first shift', (float) $first->expected_cash === 120000.0 && (float) $first->cash_difference === -10000.0 && $this->expected($second) === 100000.0);

        $html = $this->actingAs($kasir)->get("/shifts/{$second->id}")->getContent();
        $this->check('shift page lists both movements', str_contains($html, 'Refund transaksi shift lain') && str_contains($html, 'Pelunasan transaksi shift lain'));

        // ---------- closing freezes it; a refund of the settled sale goes to the third shift ----------
        $this->closeShift($kasir, $second, 100000);
        $this->check('second shift adds up', (float) $second->fresh()->cash_difference === 0.0);
        $third = $this->openShift($kasir);
        $this->cancel($admin, $credit);
        $this->check('refund of a settled sale', $this->expected($third) === 90000.0 && $this->expected($second) === 100000.0 && $this->expected($first) === 120000.0);

        // ---------- nobody has a shift open ----------
        $this->closeShift($kasir, $third, 90000);
        $this->cancel($admin, $wrong);
        $this->check('refund without an open shift is recorded in none', CashShiftMovement::whereNull('shift_id')->count() === 1 && str_contains((string) session('success'), 'tidak ada shift yang terbuka'));
        $this->check('closed shifts unchanged', $this->expected($first) === 120000.0 && $this->expected($third) === 90000.0);

        $this->assertChecksPassed();
    }

    public function test_users_with_barcodes_or_shifts_are_not_deleted(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $maker = $this->user('admin', 'pembuat@uji.test');
        $this->actingAs($maker)->post('/barcodes/assign', ['item_id' => $this->item('UJI-BC')->id, 'barcode_value' => 'UJI-123']);
        $kasir = $this->user('kasir', 'shift@uji.test');
        $this->openShift($kasir);
        $unused = $this->user('kasir', 'baru@uji.test');

        foreach ([$maker, $kasir, $unused] as $user) {
            $r = $this->actingAs($super)->delete("/user-management/{$user->id}");
            $this->check("{$user->email} handled without error", $r->getStatusCode() === 302, $this->describe($r));
        }
        $this->check('barcode and its maker are kept', Barcode::where('barcode_value', 'UJI-123')->exists() && User::find($maker->id));
        $this->check('kasir with a shift is kept', (bool) User::find($kasir->id));
        $this->check('unused account is deleted', !User::find($unused->id));
        $this->assertChecksPassed();
    }

    public function test_offline_sale_is_reported_only_on_the_day_it_was_made(): void
    {
        $super = User::where('role', 'superadmin')->first();
        Transaction::query()->delete();
        $this->sell($this->user('kasir', 'lap@uji.test'), $this->item('UJI-LAP'), 'cash', ['offline' => true, 'client_uuid' => (string) Str::uuid(), 'created_at' => now()->subDay()->setTime(23, 30)->toIso8601String()]);

        foreach (['cashier_performance' => 'total_transactions', 'item_trends' => 'total_quantity_sold', 'sales_by_category' => 'total_quantity_sold'] as $type => $field) {
            foreach ([[today()->subDay(), 1], [today(), 0]] as [$day, $count]) {
                $this->actingAs($super)->post('/reports', ['type' => $type, 'start_date' => $day->toDateString(), 'end_date' => $day->toDateString()]);
                $summary = Report::latest('id')->first()->data['summary'];
                $this->check("{$type} {$day->toDateString()}", (int) ($summary[$field] ?? -1) === $count, json_encode($summary));
            }
        }
        $this->assertChecksPassed();
    }

    private function import(string $csv)
    {
        return $this->post('/items/import', ['excel_file' => UploadedFile::fake()->createWithContent('b.csv', $csv), 'default_purchase_price' => 1000]);
    }

    public function test_import_semicolon_and_again_without_duplicates(): void
    {
        $this->actingAs($this->user('admin', 'ulang@uji.test'));
        $head = "Kategori;Nama;Varian;Harga;SKU\n";
        $file = $head . "Uji;Baju, polos;Merah;15.000;BJ\nUji;Baju, polos;Biru;16.000;BJ\nUji;Topi;;9.000,50;\n";
        $count = Item::count();
        $this->import($file);
        $this->check('semicolon file is imported', Item::count() === $count + 3 && Item::where('sku', 'BJ')->value('name') === 'Baju, polos - Merah' && Item::where('sku', 'BJ-1')->exists(), (string) session('success'));

        $blue = Item::where('sku', 'BJ-1')->first();
        $blue->update(['stock_quantity' => 7, 'purchase_price' => 5000]);
        $this->import(str_replace('16.000', '18.000', $file));
        $blue->refresh();
        $this->check('importing again makes no duplicates', Item::count() === $count + 3, (string) session('success'));
        $this->check('only the price follows the file', (float) $blue->selling_price === 18000.0 && $blue->stock_quantity === 7 && (float) $blue->purchase_price === 5000.0);
        $this->check('message counts them', str_contains((string) session('success'), '0 barang baru, 1 harga diperbarui, 2 sudah ada'), (string) session('success'));

        $this->import($head . "Uji;Celana;;20.000;BJ\n");
        $this->check('SKU of another item is reported', Item::count() === $count + 3 && (float) Item::where('sku', 'BJ')->value('selling_price') === 15000.0 && str_contains((string) session('error_details'), 'sudah dipakai'), (string) session('warning'));
        $this->get('/items')->assertOk()->assertSee('sudah dipakai');

        $this->import("Kategori,Nama,Varian,Harga,SKU\n,,x,1000,ZZ\n");
        $this->check('nothing imported is an error', str_contains((string) session('error'), 'Tidak ada barang'), (string) session('error'));
        $this->assertChecksPassed();
    }

    public function test_item_with_negative_stock_can_be_corrected(): void
    {
        $admin = User::where('role', 'superadmin')->first();
        $item = $this->item('UJI-MIN');
        $edit = fn (int $stock, array $extra = []) => $this->actingAs($admin)->put("/items/{$item->id}", $extra + ['name' => $item->name, 'sku' => $item->sku, 'category_id' => $item->category_id, 'purchase_price' => 1000, 'selling_price' => 12000, 'stock_quantity' => $stock, 'original_stock_quantity' => $item->fresh()->stock_quantity, 'minimum_stock' => 0, 'unit' => 'pcs']);
        $stock = fn () => $item->fresh()->stock_quantity;
        $set = fn (int $n) => DB::table('items')->where('id', $item->id)->update(['stock_quantity' => $n]);

        $set(-5);
        $this->check('form allows the minus stock', str_contains($this->actingAs($admin)->get("/items/{$item->id}/edit")->getContent(), 'min="-5"'));
        $edit(-5);
        $this->check('price changes, stock stays', $stock() === -5 && (float) $item->fresh()->selling_price === 12000.0);
        $edit(-6);
        $this->check('not further down', $stock() === -5);
        $edit(-2);
        $this->check('up is fine', $stock() === -2);
        $set(3);
        $edit(-1);
        $this->check('positive stock cannot go minus', $stock() === 3);

        // Stock In: a correction upwards or of the price only is accepted, downwards is not
        $supplier = \App\Models\Supplier::create(['name' => 'Uji', 'code' => 'UJI-S', 'phone' => '1', 'address' => 'x', 'is_active' => true]);
        $lines = fn (int $qty) => ['supplier_id' => $supplier->id, 'transaction_date' => today()->toDateString(), 'items' => [['item_id' => $item->id, 'quantity' => $qty, 'purchase_price' => 900]]];
        $this->post('/stock-in', $lines(5));
        $in = \App\Models\StockIn::latest('id')->first();
        $set(-10);
        foreach ([5 => -10, 8 => -7, 7 => -7] as $qty => $expected) {
            $this->put("/stock-in/{$in->id}", $lines($qty));
            $this->check("stock in {$qty}", $stock() === $expected, (string) $stock());
        }

        // Stock adjustment: a smaller or removed decrease raises the stock
        $set(5);
        $adjust = fn (int $qty) => ['item_id' => $item->id, 'type' => 'decrease', 'quantity' => $qty, 'reason' => 'damaged', 'adjustment_date' => today()->toDateString()];
        $this->post('/stock-opname', ['location' => 'offline', 'reason' => 'damaged', 'items' => [['item_id' => $item->id, 'quantity' => 4]]]);
        $adj = \App\Models\StockAdjustment::latest('id')->first();
        $set(-10);
        foreach ([3 => -9, 4 => -9] as $qty => $expected) {
            $this->put("/stock-adjustments/{$adj->id}", $adjust($qty));
            $this->check("adjustment {$qty}", $stock() === $expected, (string) $stock());
        }
        $this->delete("/stock-adjustments/{$adj->id}");
        $this->check('adjustment removed', $stock() === -6, (string) $stock());
        $this->assertChecksPassed();
    }

    public function test_profile_password_and_reports_this_month(): void
    {
        $user = $this->user('superadmin', 'profil@uji.test');
        $save = fn (array $data) => $this->actingAs($user)->from('/profile')->post('/profile', $data + ['name' => 'Nama Baru', 'email' => 'baru2@uji.test', 'new_password' => 'passwordbaru', 'new_password_confirmation' => 'passwordbaru']);
        $save(['current_password' => 'salah']);
        $this->check('wrong password saves nothing', $user->fresh()->name === 'profil@uji.test' && session('errors')?->has('current_password'));
        $save(['current_password' => 'x']);
        $this->check('right password saves all', $user->fresh()->name === 'Nama Baru' && \Illuminate\Support\Facades\Hash::check('passwordbaru', $user->fresh()->password), json_encode(session('errors')));
        $save(['name' => 'Tanpa Password', 'new_password' => '', 'new_password_confirmation' => '']);
        $this->check('name alone needs no password', $user->fresh()->name === 'Tanpa Password');

        Report::query()->delete();
        foreach ([now(), now()->subYear()] as $at) {
            Report::create(['title' => 'x', 'name' => 'x', 'type' => 'item_trends', 'data' => [], 'generated_by' => $user->id, 'user_id' => $user->id, 'generated_at' => $at, 'start_date' => today(), 'end_date' => today()]);
        }
        $this->check('last year is not this month', $this->actingAs($user->fresh())->get('/reports')->viewData('stats')['reports_this_month'] === 1);
        $this->assertChecksPassed();
    }

    public function test_import_reads_indonesian_and_english_prices(): void
    {
        $prices = ['15,000' => 15000, '15.000' => 15000, 'Rp 15.000' => 15000, '15000' => 15000, '15000,50' => 15000.5, '15000.50' => 15000.5,
            '1,500,000' => 1500000, '1.500.000' => 1500000, '15,000.50' => 15000.5, '15.000,50' => 15000.5, '1.500.000,50' => 1500000.5, '1,500,000.50' => 1500000.5];
        $csv = "Kategori,Nama,Varian,Harga,SKU\n";
        foreach (array_keys($prices) as $n => $text) {
            $csv .= "Uji,Harga {$n},,\"{$text}\",HRG-{$n}\n";
        }
        $this->actingAs($this->user('admin', 'imp@uji.test'))->post('/items/import', ['excel_file' => UploadedFile::fake()->createWithContent('harga.csv', $csv), 'default_purchase_price' => 1000]);

        foreach (array_keys($prices) as $n => $text) {
            $saved = Item::where('sku', "HRG-{$n}")->value('selling_price');
            $this->check("price {$text}", (float) $saved === (float) $prices[$text], (string) $saved);
        }
        $this->assertChecksPassed();
    }

    public function test_delete_all_transactions_asks_phrase_password_and_closed_shifts(): void
    {
        $super = User::where('role', 'superadmin')->first();
        $super->update(['password' => bcrypt('rahasia')]);
        $kasir = $this->user('kasir', 'hapus@uji.test');
        $item = $this->item('UJI-DEL');
        $shift = $this->openShift($kasir);
        $this->sell($kasir, $item);
        $cancelled = $this->sell($kasir, $item);
        $this->cancel($super, $cancelled);
        $total = Transaction::count();
        $ok = ['confirmation' => 'HAPUS SEMUA', 'password' => 'rahasia'];
        $delete = fn (User $user, array $data) => $this->actingAs($user)->postJson('/transaction-history/delete-all-in-database', $data);

        foreach (['phrase' => [$super, ['confirmation' => 'hapus'] + $ok, 422], 'password' => [$super, ['password' => 'salah'] + $ok, 422], 'role' => [$this->user('admin', 'adm2@uji.test'), ['password' => 'x'] + $ok, 403], 'open shift' => [$super, $ok, 422]] as $name => [$user, $data, $status]) {
            $r = $delete($user, $data);
            $this->check("refused: {$name}", $r->getStatusCode() === $status && Transaction::count() === $total, $this->describe($r));
        }

        $this->closeShift($kasir, $shift, 110000);
        $r = $delete($super, $ok);
        $this->check('everything is deleted', $r->json('deleted_count') === $total && Transaction::count() === 0 && DB::table('transaction_items')->count() === 0, $this->describe($r));
        $this->check('stock is back, the cancelled sale only once', $item->fresh()->stock_quantity === 50, (string) $item->fresh()->stock_quantity);
        $this->check('audit log has it', DB::table('audit_logs')->where('event', 'deleted_all')->exists());
        $this->check('closed shift keeps its count', (float) $shift->fresh()->expected_cash === 110000.0);
        $this->check('nothing left to delete', $delete($super, $ok)->getStatusCode() === 422);
        for ($i = 0; $i < 5; $i++) $r = $delete($super, ['password' => 'salah'] + $ok);
        $this->check('password guessing is limited', $r->getStatusCode() === 429, (string) $r->getStatusCode());

        $this->check('button for the super admin only', str_contains($this->actingAs($super)->get('/transaction-history')->getContent(), 'id="deleteAllTransactions"')
            && !str_contains($this->actingAs($kasir)->get('/transaction-history')->getContent(), 'id="deleteAllTransactions"'));
        $this->assertChecksPassed();
    }
}
