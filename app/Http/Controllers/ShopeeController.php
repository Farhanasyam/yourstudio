<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\ShopeeConnection;
use App\Models\ShopeeOrder;
use App\Models\ShopeeOrderItem;
use App\Services\Shopee\ShopeeClient;
use App\Services\Shopee\ShopeeOrderSync;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Shopee sales: connection, sync / import, and how many of each item sold in a period. */
class ShopeeController extends Controller
{
    public function index(Request $request, ShopeeClient $client)
    {
        $start = $this->date($request->start_date) ?? now()->startOfMonth();
        $end = $this->date($request->end_date) ?? now();

        $period = fn ($q) => $q->whereBetween('shopee_orders.ordered_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
        $soldLines = ShopeeOrderItem::join('shopee_orders', 'shopee_orders.id', '=', 'shopee_order_items.shopee_order_id')
            ->whereNotIn('shopee_orders.status', ShopeeOrder::NOT_SOLD)
            ->where($period);

        // Sold = bought minus returned
        $net = 'GREATEST(shopee_order_items.quantity - shopee_order_items.returned_quantity, 0)';

        // Sold per jenis barang (category); lines not matched to an item have no category
        $byCategory = (clone $soldLines)
            ->leftJoin('items', 'items.id', '=', 'shopee_order_items.item_id')
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->selectRaw("categories.id as category_id, MAX(categories.name) as category_name, SUM({$net}) as quantity,
                SUM({$net} * shopee_order_items.price) as revenue, COUNT(DISTINCT shopee_order_items.shopee_order_id) as orders,
                COUNT(DISTINCT shopee_order_items.item_id) as products")
            ->groupBy('categories.id')
            ->orderByDesc('quantity')
            ->get();

        // The rest of the page can be narrowed to one category ("none": lines without an item)
        $category = $request->category_id;
        if ($category === 'none') {
            $soldLines->whereNull('shopee_order_items.item_id');
        } elseif ($category) {
            $soldLines->whereIn('shopee_order_items.item_id', Item::select('id')->where('category_id', $category));
        }
        $categoryName = $category === 'none' ? 'Belum dicocokkan' : ($category ? Category::whereKey($category)->value('name') : null);

        // Sold per item; lines not matched to an item are grouped by their Shopee SKU and name
        $bestSellers = (clone $soldLines)
            ->selectRaw("shopee_order_items.item_id, MIN(shopee_order_items.sku) as sku, MIN(shopee_order_items.product_name) as product_name,
                SUM({$net}) as quantity, SUM(shopee_order_items.returned_quantity) as returned, SUM({$net} * shopee_order_items.price) as revenue,
                COUNT(DISTINCT shopee_order_items.shopee_order_id) as orders")
            ->groupBy('shopee_order_items.item_id')
            ->groupByRaw("CASE WHEN shopee_order_items.item_id IS NULL THEN CONCAT(COALESCE(shopee_order_items.sku, ''), '|', shopee_order_items.product_name) ELSE '' END")
            ->orderByDesc('quantity')
            ->paginate(25, ['*'], 'items_page')->withQueryString();

        $itemIds = $bestSellers->pluck('item_id')->filter()->all();
        $items = ItemStock::itemsWithLocationStock()->whereIn('items.id', $itemIds)->get()->keyBy('id');

        $summary = [
            'orders' => (clone $soldLines)->distinct()->count('shopee_order_items.shopee_order_id'),
            'quantity' => (int) (clone $soldLines)->sum(DB::raw($net)),
            'revenue' => (float) (clone $soldLines)->sum(DB::raw("{$net} * shopee_order_items.price")),
            'cancelled' => ShopeeOrder::where('status', 'CANCELLED')->whereBetween('ordered_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])->count(),
        ];

        $unmatched = ShopeeOrderItem::whereNull('item_id')
            ->selectRaw('sku, MIN(product_name) as product_name, SUM(quantity) as quantity, COUNT(*) as lines_count')
            ->groupBy('sku')->orderByDesc('quantity')->limit(50)->get();

        $orders = ShopeeOrder::with(['lines' => fn ($q) => $q->orderBy('id')])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('ordered_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'orders_page')->withQueryString();

        $connection = ShopeeConnection::current();
        $configured = $client->isConfigured();

        return view('pages.shopee.index', compact('bestSellers', 'items', 'summary', 'unmatched', 'orders', 'connection', 'configured', 'start', 'end',
            'byCategory', 'categoryName') + ['categories' => Category::orderBy('name')->pluck('name', 'id')]);
    }

    public function connect(ShopeeClient $client)
    {
        if (!$client->isConfigured()) {
            return redirect()->route('shopee.index')->with('error', 'Isi SHOPEE_PARTNER_ID dan SHOPEE_PARTNER_KEY di file .env terlebih dahulu.');
        }

        return redirect()->away($client->authorizationUrl(route('shopee.callback')));
    }

    /** Shopee sends the shop owner back here with ?code=&shop_id= after they allow the app. */
    public function callback(Request $request, ShopeeClient $client)
    {
        if (!$request->filled('code') || !$request->filled('shop_id')) {
            return redirect()->route('shopee.index')->with('error', 'Hubungkan Shopee dibatalkan atau gagal.');
        }

        try {
            $client->connect($request->code, (int) $request->shop_id);
        } catch (\Throwable $e) {
            return redirect()->route('shopee.index')->with('error', 'Gagal menghubungkan Shopee: ' . $e->getMessage());
        }

        return redirect()->route('shopee.index')->with('success', 'Toko Shopee terhubung. Klik "Sinkronkan Sekarang" untuk mengambil pesanan.');
    }

    public function disconnect()
    {
        ShopeeConnection::query()->delete();

        return redirect()->route('shopee.index')->with('success', 'Koneksi Shopee diputus. Data pesanan yang sudah diambil tetap tersimpan.');
    }

    public function sync(Request $request, ShopeeClient $client, ShopeeOrderSync $sync)
    {
        $connection = ShopeeConnection::current();
        if (!$client->isConfigured() || !$connection) {
            return redirect()->route('shopee.index')->with('error', 'Toko Shopee belum terhubung.');
        }

        try {
            $result = $sync->syncFromApi($client, $connection);
        } catch (\Throwable $e) {
            return redirect()->route('shopee.index')->with('error', 'Sinkronisasi gagal: ' . $e->getMessage());
        }

        return redirect()->route('shopee.index')->with('success', "Sinkronisasi selesai: {$result['orders']} pesanan diperiksa, {$result['new']} pesanan baru.");
    }

    public function import(Request $request, ShopeeOrderSync $sync)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,csv,txt|max:20480',
        ], [
            'file.mimes' => 'Format file harus .xlsx atau .csv (hasil Export Pesanan Saya di Shopee Seller Centre).',
        ]);

        $file = $request->file('file');
        try {
            $result = $sync->importFile($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\Throwable $e) {
            return redirect()->route('shopee.index')->with('error', 'Import gagal: ' . $e->getMessage());
        }

        return redirect()->route('shopee.index')->with('success',
            "Import selesai: {$result['orders']} pesanan ({$result['new']} baru, " . ($result['orders'] - $result['new']) . " diperbarui), {$result['lines']} baris barang.");
    }

    public function rematch(ShopeeOrderSync $sync)
    {
        $matched = $sync->rematch();

        return redirect()->route('shopee.index')->with($matched ? 'success' : 'warning',
            $matched ? "{$matched} baris pesanan berhasil dicocokkan dan dipotong dari stok online." : 'Belum ada SKU yang cocok. Samakan SKU barang dengan SKU di Shopee lalu coba lagi.');
    }

    private function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
