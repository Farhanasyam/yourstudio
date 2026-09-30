<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockMovement;
use Illuminate\Http\Request;

/**
 * Kartu stok. Without an item: every stock movement, newest first.
 * With an item: that item's card in date order, with the balance at the start of the period.
 */
class StockCardController extends Controller
{
    public function index(Request $request)
    {
        $item = $request->filled('item_id') ? Item::find($request->item_id) : null;

        $query = StockMovement::with(['item:id,name,sku,unit', 'user:id,name']);
        if ($item) {
            $query->where('item_id', $item->id)->orderBy('id');
        } else {
            $query->orderByDesc('id');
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

        $totals = (clone $query)->reorder()->selectRaw(
            'COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END), 0) as total_in,
             COALESCE(SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END), 0) as total_out'
        )->first();

        // Stock at the start of the period: the balance after the item's last movement before it
        $openingBalance = null;
        if ($item) {
            $openingBalance = $request->filled('start_date')
                ? (int) StockMovement::where('item_id', $item->id)->whereDate('created_at', '<', $request->start_date)->orderByDesc('id')->value('stock_after')
                : 0;
        }

        $movements = $query->paginate(50)->withQueryString();
        $items = Item::orderBy('name')->get(['id', 'name', 'sku']);

        return view('pages.stock-card.index', compact('movements', 'item', 'items', 'totals', 'openingBalance'));
    }
}
