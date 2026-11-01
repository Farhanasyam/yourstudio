<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\LocationStockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Stock per place (gudang atas, toko, online), the gudang/online stock cards and their adjustments. */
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

    public function adjustForm(Request $request)
    {
        $items = ItemStock::itemsWithLocationStock()->where('is_active', true)->orderBy('name')->get();
        $selected = $request->item_id;
        $location = in_array($request->location, [ItemStock::GUDANG_ATAS, ItemStock::ONLINE], true) ? $request->location : ItemStock::GUDANG_ATAS;

        return view('pages.stock-locations.adjust', compact('items', 'selected', 'location'));
    }

    /**
     * Add, take or count (set) the gudang atas or online stock.
     * The shop floor is adjusted on the Stock Adjustment page, which keeps its own records.
     */
    public function adjust(Request $request)
    {
        $data = $request->validate([
            'item_id' => 'required|exists:items,id',
            'location' => 'required|in:' . ItemStock::GUDANG_ATAS . ',' . ItemStock::ONLINE,
            'type' => 'required|in:increase,decrease,set',
            'quantity' => 'required|integer|min:0',
            'notes' => 'nullable|string|max:255',
        ]);
        if ($data['type'] !== 'set' && $data['quantity'] < 1) {
            return back()->withErrors(['quantity' => 'Jumlah minimal 1.'])->withInput();
        }

        $item = Item::findOrFail($data['item_id']);

        try {
            $after = DB::transaction(function () use ($item, $data) {
                $current = ItemStock::quantitiesOf($item)[$data['location']];
                $delta = match ($data['type']) {
                    'increase' => $data['quantity'],
                    'decrease' => -$data['quantity'],
                    'set' => $data['quantity'] - $current,
                };
                $note = ($data['notes'] ?? null) ?: ($data['type'] === 'set' ? 'Stok opname' : null);
                return ItemStock::change($item, $data['location'], $delta, 'adjustment', null, $note);
            });
        } catch (InsufficientStockException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('stock-locations.index', ['search' => $item->sku])
            ->with('success', "Stok {$item->name} di " . ItemStock::label($data['location']) . " sekarang {$after}.");
    }
}
