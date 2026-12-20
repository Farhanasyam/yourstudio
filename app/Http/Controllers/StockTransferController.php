<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\LocationStockMovement;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Moving stock between places, e.g. taking items from the gudang atas to the shop floor or the online stock. */
class StockTransferController extends Controller
{
    public function index(Request $request)
    {
        $query = StockTransfer::with(['item:id,name,sku,unit', 'user:id,name']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('from_location')) {
            $query->where('from_location', $request->from_location);
        }
        if ($request->filled('to_location')) {
            $query->where('to_location', $request->to_location);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('transfer_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('transfer_date', '<=', $request->end_date);
        }

        $transfers = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('pages.stock-transfers.index', compact('transfers'));
    }

    public function create(Request $request)
    {
        $items = ItemStock::pickerItems();
        $from = isset(ItemStock::LOCATIONS[$request->from]) ? $request->from : ItemStock::GUDANG_ATAS;
        $to = isset(ItemStock::LOCATIONS[$request->to]) && $request->to !== $from ? $request->to
            : ($from === ItemStock::OFFLINE ? ItemStock::GUDANG_ATAS : ItemStock::OFFLINE);
        $selected = (int) $request->item_id;

        return view('pages.stock-transfers.create', compact('items', 'from', 'to', 'selected'));
    }

    /** One transfer per item line, all or nothing. */
    public function store(Request $request)
    {
        $locations = array_keys(ItemStock::LOCATIONS);
        $data = $request->validate([
            'from_location' => ['required', Rule::in($locations)],
            'to_location' => ['required', Rule::in($locations), 'different:from_location'],
            'transfer_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.quantity' => 'required|integer|min:1',
        ], [
            'to_location.different' => 'Tujuan harus berbeda dengan asal.',
            'items.required' => 'Tambahkan minimal satu barang.',
        ]);

        try {
            $transfers = DB::transaction(function () use ($data) {
                $transfers = [];
                foreach ($data['items'] as $line) {
                    $item = Item::findOrFail($line['item_id']);
                    $transfer = StockTransfer::create([
                        'item_id' => $item->id,
                        'from_location' => $data['from_location'],
                        'to_location' => $data['to_location'],
                        'quantity' => (int) $line['quantity'],
                        'transfer_date' => $data['transfer_date'],
                        'notes' => $data['notes'] ?? null,
                        'user_id' => Auth::id(),
                    ]);
                    $note = "{$transfer->from_label} → {$transfer->to_label}";
                    ItemStock::change($item, $transfer->from_location, -$transfer->quantity, 'transfer_out', $transfer, $note);
                    ItemStock::change($item, $transfer->to_location, $transfer->quantity, 'transfer_in', $transfer, $note);
                    $transfers[] = $transfer;
                }
                return $transfers;
            });
        } catch (InsufficientStockException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $count = count($transfers);
        return redirect()->route('stock-transfers.index')
            ->with('success', "{$count} barang dipindah dari " . ItemStock::label($data['from_location']) . ' ke ' . ItemStock::label($data['to_location']) . '.');
    }

    /** Undo a transfer: the stock goes back where it came from, if the destination still has it. */
    public function destroy(StockTransfer $stockTransfer)
    {
        try {
            DB::transaction(function () use ($stockTransfer) {
                $item = $stockTransfer->item;
                $note = "Batal {$stockTransfer->transaction_code}";
                ItemStock::change($item, $stockTransfer->to_location, -$stockTransfer->quantity, 'transfer_delete', $stockTransfer, $note);
                ItemStock::change($item, $stockTransfer->from_location, $stockTransfer->quantity, 'transfer_delete', $stockTransfer, $note);

                $stockTransfer->delete();
                StockMovement::detachReference(StockTransfer::class, [$stockTransfer->id]);
                LocationStockMovement::where('reference_type', StockTransfer::class)->where('reference_id', $stockTransfer->id)
                    ->update(['reference_id' => null]);
            });
        } catch (InsufficientStockException $e) {
            return back()->with('error', 'Tidak bisa dibatalkan: ' . $e->getMessage());
        }

        return redirect()->route('stock-transfers.index')->with('success', 'Pindah stok dibatalkan, stok dikembalikan.');
    }
}
