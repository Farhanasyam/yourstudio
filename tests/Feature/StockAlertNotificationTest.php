<?php

namespace Tests\Feature;

use App\Models\{Category, Item, SystemSetting, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAlertNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_bell_shows_current_low_and_out_of_stock_items(): void
    {
        $admin = User::where('role', 'admin')->where('approval_status', 'approved')->first();
        $kasir = User::where('role', 'kasir')->where('approval_status', 'approved')->first();
        Item::query()->update(['stock_quantity' => 50, 'minimum_stock' => 5]);

        $this->actingAs($admin);
        $this->check('no alert while stock is fine', $this->getJson('/api/notifications')->json('stock_alert') === null);

        // Stock that never went through a sale: imported empty, and one below its minimum
        $base = ['category_id' => Category::first()->id, 'purchase_price' => 1000, 'selling_price' => 2000, 'unit' => 'pcs', 'is_active' => true];
        Item::create($base + ['name' => 'Impor Kosong', 'sku' => 'IMP-0', 'stock_quantity' => 0, 'minimum_stock' => 0]);
        Item::create($base + ['name' => 'Hampir Habis', 'sku' => 'IMP-1', 'stock_quantity' => 2, 'minimum_stock' => 5]);

        $alert = $this->getJson('/api/notifications')->json('stock_alert');
        $this->check('admin sees out of stock and low items', $alert && $alert['out_count'] === 1 && $alert['low_count'] === 2
            && str_contains($alert['message'], '1 barang habis dan 1 barang menipis'), json_encode($alert));
        $unread = $this->getJson('/api/notifications/unread-count')->json('count');
        $this->check('alert counts on the bell', $unread === $admin->unreadNotifications()->count() + 1, (string) $unread);
        $this->check('notifications page shows the alert', str_contains($this->get('/notifications')->getContent(), 'Stok Perlu Diisi'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($kasir);
        $this->check('kasir gets no stock alert', $this->getJson('/api/notifications')->json('stock_alert') === null);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin);
        SystemSetting::set('enable_low_stock_notification', false, 'boolean');
        $this->check('no alert when low stock notifications are off', $this->getJson('/api/notifications')->json('stock_alert') === null);

        $this->assertChecksPassed();
    }
}
