<?php

namespace App\Console\Commands;

use App\Models\ShopeeConnection;
use App\Services\Shopee\ShopeeClient;
use App\Services\Shopee\ShopeeOrderSync;
use Illuminate\Console\Command;

class SyncShopeeOrders extends Command
{
    protected $signature = 'shopee:sync {--days=14 : How far back to look on the first sync}';

    protected $description = 'Pull new and changed Shopee orders and take sold items off the online stock';

    public function handle(ShopeeClient $client, ShopeeOrderSync $sync): int
    {
        $connection = ShopeeConnection::current();
        if (!$client->isConfigured() || !$connection) {
            $this->info('Shopee is not connected; nothing to sync.');
            return self::SUCCESS;
        }

        try {
            $result = $sync->syncFromApi($client, $connection, (int) $this->option('days'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info("{$result['orders']} orders checked, {$result['new']} new.");
        return self::SUCCESS;
    }
}
