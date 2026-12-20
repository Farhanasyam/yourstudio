<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\LocationStockMovement;
use Illuminate\Http\Request;

/** Stock per place (gudang atas, toko, online) and the gudang/online stock cards. */
class StockLocationController extends Controller
{
    public function index(Request $request)
    {
        $query = ItemStock::itemsWithLocationStock()->with('category:id,name');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q->where('items.name', 'like', "%{$search}%")
                ->orWhere('items.sku', 'like', "%{$search}%")
                ->orWhere('items.barcode', 'like', "%{$search}%"));
        }
        if ($request->filled('category_id')) {
            $query->where('items.category_id', $request->category_id);
        }
        // Only items that have stock at this place
        if ($request->filled('location') && isset(ItemStock::LOCATIONS[$request->location])) {
            $column = $request->location === ItemStock::OFFLINE ? 'items.stock_quantity' : $request->location . '_stock';
            $query->having($column, '>', 0);
        }

        $items = $query->orderBy('items.name')->paginate(25)->withQueryString();

        $totals = [
            ItemStock::OFFLINE => (int) Item::sum('stock_quantity'),
            ItemStock::ONLINE => (int) ItemStock::where('location', ItemStock::ONLINE)->sum('quantity'),
            ItemStock::GUDANG_ATAS => (int) ItemStock::where('location', ItemStock::GUDANG_ATAS)->sum('quantity'),
        ];

        $categories = Category::orderBy('name')->pluck('name', 'id');

        return view('pages.stock-locations.index', compact('items', 'totals', 'categories'));
    }

    /** JSON list for the scan box, re-read after an item was added in another tab */
    public function items()
    {
        return response()->json(ItemStock::pickerItems());
    }

    /** Stock card of the gudang atas and online stock */
    public function movements(Request $request)
    {
        $item = $request->filled('item_id') ? Item::find($request->item_id) : null;

        $query = LocationStockMovement::with(['item:id,name,sku,unit', 'user:id,name'])->orderByDesc('id');
        if ($item) {
            $query->where('item_id', $item->id);
        }
        if ($request->filled('location')) {
            $query->where('location', $request->location);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference_code', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%")
                  ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            });
        }

        $movements = $query->paginate(50)->withQueryString();
        $items = Item::orderBy('name')->get(['id', 'name', 'sku']);

        return view('pages.stock-locations.movements', compact('movements', 'item', 'items'));
    }
}
