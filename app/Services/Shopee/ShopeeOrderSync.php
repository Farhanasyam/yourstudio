<?php

namespace App\Services\Shopee;

use App\Models\Barcode;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\ShopeeConnection;
use App\Models\ShopeeOrder;
use App\Models\ShopeeOrderItem;
use App\Support\SpreadsheetReader;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saves Shopee orders (from the API or the "Pesanan Saya" export) and keeps the online stock in step:
 * a line matched to an item (Shopee SKU = item SKU or barcode) takes its quantity off the online stock once,
 * and gives it back when the order is cancelled. Saving the same order again only updates its status.
 */
class ShopeeOrderSync
{
    /** Header names of the Shopee order export (Indonesian and English), lower case */
    private const COLUMNS = [
        'order_sn' => ['no. pesanan', 'no pesanan', 'order id', 'order sn'],
        'status' => ['status pesanan', 'order status'],
        'ordered_at' => ['waktu pesanan dibuat', 'order creation date', 'waktu pembuatan pesanan'],
        'buyer_username' => ['username (pembeli)', 'username (buyer)'],
        'product_name' => ['nama produk', 'product name'],
        'variation_name' => ['nama variasi', 'variation name'],
        'sku' => ['nomor referensi sku', 'sku reference no.', 'sku variasi'],
        'parent_sku' => ['sku induk', 'parent sku'],
        'price' => ['harga setelah diskon', 'deal price', 'harga awal', 'original price'],
        'quantity' => ['jumlah', 'quantity'],
        'returned_quantity' => ['returned quantity', 'jumlah dikembalikan'],
        'total_amount' => ['total pembayaran', 'grand total'],
    ];

    private const REQUIRED_COLUMNS = ['order_sn', 'status', 'product_name', 'quantity'];

    /** @var array<string, int|null> SKU -> item id, for one run */
    private array $matches = [];

    /**
     * @param array{order_sn: string, status: string, ordered_at: ?Carbon, buyer_username: ?string, total_amount: ?float,
     *              lines: array<int, array{sku: ?string, product_name: string, variation_name: ?string, quantity: int, returned_quantity?: int, price: float}>} $data
     * @return bool true when the order is new
     */
    public function save(array $data, string $source): bool
    {
        return DB::transaction(function () use ($data, $source) {
            $order = ShopeeOrder::where('order_sn', $data['order_sn'])->lockForUpdate()->first();
            $isNew = !$order;

            if ($isNew) {
                $order = ShopeeOrder::create([
                    'order_sn' => $data['order_sn'],
                    'status' => $data['status'],
                    'ordered_at' => $data['ordered_at'],
                    'buyer_username' => $data['buyer_username'],
                    'total_amount' => $data['total_amount'],
                    'source' => $source,
                ]);
                foreach ($data['lines'] as $line) {
                    $order->lines()->create($line + ['item_id' => $this->matchItem($line['sku'])]);
                }
            } else {
                // The products of a Shopee order don't change; its status, amounts and returns may
                $order->update(['status' => $data['status']] + array_filter(['total_amount' => $data['total_amount']], fn ($v) => $v !== null));
                $this->updateLines($order, $data['lines']);
            }

            $this->settle($order);

            return $isNew;
        });
    }

    /**
     * Bring each line's share of the online stock to what it should be now: its net quantity
     * (bought - returned) while the order counts as sold, nothing once it is cancelled.
     */
    public function settle(ShopeeOrder $order): void
    {
        $sold = $order->isSold();

        foreach ($order->lines()->whereNotNull('item_id')->with('item')->get() as $line) {
            $target = $sold ? $line->net_quantity : 0;
            $change = $target - $line->deducted_quantity;
            if ($change === 0) {
                continue;
            }

            ItemStock::change(
                $line->item,
                ItemStock::ONLINE,
                -$change,
                $change > 0 ? 'shopee_sale' : ($sold ? 'shopee_return' : 'shopee_cancel'),
                $order,
                trim($line->product_name . ' ' . $line->variation_name),
                allowNegative: true,
            );
            $line->update(['deducted_quantity' => $target]);
        }
    }

    /**
     * Copy price and returned quantity of an order seen again onto its saved lines (paired by SKU, name and variation).
     * This also corrects prices saved wrongly by an earlier import.
     */
    private function updateLines(ShopeeOrder $order, array $lines): void
    {
        $key = fn ($line) => implode('|', [$line['sku'] ?? '', $line['product_name'] ?? '', $line['variation_name'] ?? '']);

        $incoming = [];
        foreach ($lines as $line) {
            $incoming[$key($line)][] = $line;
        }

        foreach ($order->lines()->orderBy('id')->get() as $saved) {
            $k = $key($saved->only('sku', 'product_name', 'variation_name'));
            if (empty($incoming[$k])) {
                continue;
            }
            $line = array_shift($incoming[$k]);
            $saved->price = $line['price'];
            if (array_key_exists('returned_quantity', $line)) {
                $saved->returned_quantity = min((int) $line['returned_quantity'], $saved->quantity);
            }
            $saved->save();
        }
    }

    /**
     * Try again to match the lines without an item, e.g. after the item's SKU was set to the Shopee SKU.
     *
     * @return int number of lines matched
     */
    public function rematch(): int
    {
        $matched = 0;
        $orderIds = [];

        ShopeeOrderItem::whereNull('item_id')->whereNotNull('sku')->where('sku', '!=', '')
            ->select('sku')->distinct()->pluck('sku')
            ->each(function ($sku) use (&$matched, &$orderIds) {
                $itemId = $this->matchItem($sku);
                if (!$itemId) {
                    return;
                }
                $lines = ShopeeOrderItem::whereNull('item_id')->where('sku', $sku);
                $orderIds = array_merge($orderIds, (clone $lines)->pluck('shopee_order_id')->all());
                $matched += $lines->update(['item_id' => $itemId]);
            });

        foreach (ShopeeOrder::whereIn('id', array_unique($orderIds))->get() as $order) {
            DB::transaction(fn () => $this->settle($order));
        }

        return $matched;
    }

    /**
     * Import the order export of Shopee Seller Centre (Pesanan Saya > Export), .xlsx or .csv.
     *
     * @return array{orders: int, new: int, lines: int}
     */
    public function importFile(string $path, string $extension): array
    {
        $rows = SpreadsheetReader::rows($path, $extension);
        if (count($rows) < 2) {
            throw new \RuntimeException('File kosong atau tidak berisi data pesanan.');
        }

        $columns = $this->findColumns(array_shift($rows));
        $cell = fn (array $row, string $key) => isset($columns[$key]) ? trim((string) ($row[$columns[$key]] ?? '')) : '';

        // One row per order line: group the rows by order number
        $orders = [];
        foreach ($rows as $row) {
            $sn = $cell($row, 'order_sn');
            if ($sn === '') {
                continue;
            }
            $orders[$sn] ??= [
                'order_sn' => $sn,
                'status' => $this->statusCode($cell($row, 'status')),
                'ordered_at' => $this->parseDate($cell($row, 'ordered_at')),
                'buyer_username' => $cell($row, 'buyer_username') ?: null,
                'total_amount' => $cell($row, 'total_amount') !== '' ? $this->parseNumber($cell($row, 'total_amount')) : null,
                'lines' => [],
            ];
            $quantity = max(0, (int) $this->parseNumber($cell($row, 'quantity')));
            $orders[$sn]['lines'][] = [
                'sku' => ($cell($row, 'sku') ?: $cell($row, 'parent_sku')) ?: null,
                'product_name' => mb_substr($cell($row, 'product_name') ?: '-', 0, 255),
                'variation_name' => mb_substr($cell($row, 'variation_name'), 0, 255) ?: null,
                'quantity' => $quantity,
                'returned_quantity' => min($quantity, max(0, (int) $this->parseNumber($cell($row, 'returned_quantity')))),
                'price' => $this->parseNumber($cell($row, 'price')),
            ];
        }

        $new = 0;
        $lines = 0;
        foreach ($orders as $order) {
            $new += $this->save($order, 'import') ? 1 : 0;
            $lines += count($order['lines']);
        }

        return ['orders' => count($orders), 'new' => $new, 'lines' => $lines];
    }

    /**
     * Pull the orders created or changed since the last sync (or the last $days days) from the Shopee API.
     *
     * @return array{orders: int, new: int}
     */
    public function syncFromApi(ShopeeClient $client, ShopeeConnection $connection, int $days = 14): array
    {
        $to = now();
        // A little overlap so an order changed during the previous run isn't missed
        $from = $connection->last_synced_at ? $connection->last_synced_at->copy()->subMinutes(10) : $to->copy()->subDays($days);

        try {
            $orderSns = [];
            // Shopee answers at most 15 days per request
            for ($start = $from->copy(); $start < $to; $start->addDays(15)) {
                $end = $start->copy()->addDays(15)->min($to);
                $orderSns = array_merge($orderSns, $client->orderSnsUpdatedBetween($connection, $start->timestamp, $end->timestamp));
            }

            $new = 0;
            $orderSns = array_values(array_unique($orderSns));
            foreach (array_chunk($orderSns, 50) as $chunk) {
                foreach ($client->orderDetails($connection, $chunk) as $detail) {
                    $new += $this->save($this->fromApi($detail), 'api') ? 1 : 0;
                }
            }

            $connection->update(['last_synced_at' => $to, 'last_error' => null]);

            return ['orders' => count($orderSns), 'new' => $new];
        } catch (\Throwable $e) {
            $connection->update(['last_error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
    }

    /** One order of get_order_detail in the shape save() takes. */
    private function fromApi(array $detail): array
    {
        return [
            'order_sn' => (string) $detail['order_sn'],
            'status' => (string) ($detail['order_status'] ?? 'PROCESSED'),
            'ordered_at' => isset($detail['create_time']) ? Carbon::createFromTimestamp($detail['create_time']) : null,
            'buyer_username' => $detail['buyer_username'] ?? null,
            'total_amount' => isset($detail['total_amount']) ? (float) $detail['total_amount'] : null,
            'lines' => array_map(fn (array $line) => [
                'sku' => (($line['model_sku'] ?? '') ?: ($line['item_sku'] ?? '')) ?: null,
                'product_name' => mb_substr((string) ($line['item_name'] ?? '-'), 0, 255),
                'variation_name' => ($line['model_name'] ?? '') ?: null,
                'quantity' => (int) ($line['model_quantity_purchased'] ?? 0),
                'price' => (float) ($line['model_discounted_price'] ?? $line['model_original_price'] ?? 0),
            ], $detail['item_list'] ?? []),
        ];
    }

    /** Item id for a Shopee SKU: the item's SKU, its barcode field, or one of its barcodes. */
    private function matchItem(?string $sku): ?int
    {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return null;
        }

        return $this->matches[$sku] ??= Item::where('sku', $sku)->orWhere('barcode', $sku)->value('id')
            ?? Barcode::where('barcode_value', $sku)->where('is_active', true)->value('item_id');
    }

    private function findColumns(array $header): array
    {
        // Header cells may wrap onto several lines
        $header = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $h))), $header);
        $columns = [];
        foreach (self::COLUMNS as $key => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $header, true);
                if ($index !== false) {
                    $columns[$key] = $index;
                    break;
                }
            }
        }

        $missing = array_diff(self::REQUIRED_COLUMNS, array_keys($columns));
        if ($missing) {
            $names = array_map(fn ($key) => '"' . ucwords(self::COLUMNS[$key][0]) . '"', $missing);
            throw new \RuntimeException('Kolom ' . implode(', ', $names) . ' tidak ditemukan. Gunakan file hasil Export dari menu Pesanan Saya di Shopee Seller Centre.');
        }

        return $columns;
    }

    /** Status text of the export ("Selesai", "Batal", ...) to a Shopee status code. */
    private function statusCode(string $status): string
    {
        $upper = strtoupper(str_replace(' ', '_', trim($status)));
        if (isset(ShopeeOrder::STATUSES[$upper])) {
            return $upper;
        }

        $s = mb_strtolower($status);
        return match (true) {
            str_contains($s, 'pembatalan') || str_contains($s, 'in cancel') => 'IN_CANCEL',
            str_contains($s, 'batal') || str_contains($s, 'cancel') => 'CANCELLED',
            str_contains($s, 'belum bayar') || str_contains($s, 'unpaid') => 'UNPAID',
            str_contains($s, 'pengembalian') || str_contains($s, 'return') || str_contains($s, 'refund') => 'TO_RETURN',
            str_contains($s, 'selesai') || str_contains($s, 'completed') => 'COMPLETED',
            str_contains($s, 'perlu dikirim') || str_contains($s, 'to ship') => 'READY_TO_SHIP',
            str_contains($s, 'dikirim') || str_contains($s, 'ship') => 'SHIPPED',
            default => 'PROCESSED',
        };
    }

    private function parseDate(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            // Excel stores dates as days since 1899-12-30
            return Carbon::create(1899, 12, 30)->addSeconds((int) round((float) $value * 86400));
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** "25000", "Rp 25.000" or "25.000,50" to a number. */
    private function parseNumber(string $value): float
    {
        $value = preg_replace('/[^0-9,.\-]/', '', $value);
        // Shopee writes rupiah with dots between thousands: "12.200" is 12200, not 12.2
        if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value)) {
            return (float) str_replace('.', '', $value);
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        $value = str_replace(',', '.', str_replace('.', '', $value));
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
