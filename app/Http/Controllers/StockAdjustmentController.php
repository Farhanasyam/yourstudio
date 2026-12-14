<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class StockAdjustmentController extends Controller
{
    public function index(Request $request)
    {
        $query = StockAdjustment::with(['item', 'user']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('reason')) {
            $query->where('reason', $request->reason);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('adjustment_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('adjustment_date', '<=', $request->end_date);
        }

        $stockAdjustments = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        return view('pages.stock-adjustments.index', compact('stockAdjustments'));
    }

    public function create()
    {
        $items = Item::where('is_active', true)->orderBy('name')->get();
        return view('pages.stock-adjustments.create', compact('items'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'type' => 'required|in:increase,decrease',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|in:' . implode(',', array_keys(StockAdjustment::REASONS)),
            'notes' => 'nullable|string',
            'adjustment_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            DB::beginTransaction();

            // Row locked: a sale at the same moment must not be overwritten by the save below
            $item = Item::lockForUpdate()->find($request->item_id);
            $stockBefore = $item->stock_quantity;

            // Calculate new stock
            if ($request->type === 'increase') {
                $stockAfter = $stockBefore + $request->quantity;
            } else {
                $stockAfter = $stockBefore - $request->quantity;
                
                // Check if decrease would result in negative stock
                if ($stockAfter < 0) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Insufficient stock. Current stock: ' . $stockBefore)->withInput();
                }
            }

            // Create stock adjustment record
            $stockAdjustment = StockAdjustment::create([
                'item_id' => $request->item_id,
                'user_id' => Auth::id(),
                'type' => $request->type,
                'quantity' => $request->quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reason' => $request->reason,
                'notes' => $request->notes,
                'adjustment_date' => $request->adjustment_date,
            ]);

            // Update item stock
            $item->stock_quantity = $stockAfter;
            $item->stockMovementAs('adjustment', $stockAdjustment, $stockAdjustment->reason_label)->save();

            DB::commit();
            return redirect()->route('stock-adjustments.index')->with('success', 'Stock Adjustment created successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', 'Failed to create Stock Adjustment: ' . $e->getMessage())->withInput();
        }
    }

    public function show(StockAdjustment $stockAdjustment)
    {
        $stockAdjustment->load(['item', 'user']);
        return view('pages.stock-adjustments.show', compact('stockAdjustment'));
    }

    public function edit(StockAdjustment $stockAdjustment)
    {
        $items = Item::where('is_active', true)->orderBy('name')->get();
        return view('pages.stock-adjustments.edit', compact('stockAdjustment', 'items'));
    }

    public function update(Request $request, StockAdjustment $stockAdjustment)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'type' => 'required|in:increase,decrease',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|in:' . implode(',', array_keys(StockAdjustment::REASONS)),
            'notes' => 'nullable|string',
            'adjustment_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            DB::beginTransaction();

            // Lock both rows (in id order, so two edits can't wait on each other) before reading stock
            Item::whereIn('id', [$stockAdjustment->item_id, (int) $request->item_id])->orderBy('id')->lockForUpdate()->get();

            // Reverse the previous adjustment
            $item = Item::find($stockAdjustment->item_id);
            if ($stockAdjustment->type === 'increase') {
                $item->stock_quantity -= $stockAdjustment->quantity;
            } else {
                $item->stock_quantity += $stockAdjustment->quantity;
            }
            if ($item->stock_quantity < 0 && $item->stock_quantity < $item->getOriginal('stock_quantity') && $item->id != $request->item_id) {
                DB::rollBack();
                return redirect()->back()->withInput()
                    ->with('error', "Tidak bisa dipindah: stok {$item->name} akan menjadi {$item->stock_quantity} (barang sudah terjual).");
            }

            // Apply new adjustment. When the item is unchanged, reuse the reversed instance;
            // a fresh query would read the un-reversed stock and the save below would overwrite it.
            $newItem = $item->id == $request->item_id ? $item : Item::find($request->item_id);
            $stockBefore = $newItem->stock_quantity;

            if ($request->type === 'increase') {
                $stockAfter = $stockBefore + $request->quantity;
            } else {
                $stockAfter = $stockBefore - $request->quantity;

                // Stock that was already minus may still be raised by making the decrease smaller
                if ($stockAfter < 0 && $stockAfter < $newItem->getOriginal('stock_quantity')) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Insufficient stock. Current stock: ' . $stockBefore)->withInput();
                }
            }

            // Update stock adjustment record
            $stockAdjustment->update([
                'item_id' => $request->item_id,
                'type' => $request->type,
                'quantity' => $request->quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reason' => $request->reason,
                'notes' => $request->notes,
                'adjustment_date' => $request->adjustment_date,
            ]);

            // Update both items. When the item didn't change they are the same instance: save once,
            // so the kartu stok shows the net change as one line.
            $newItem->stock_quantity = $stockAfter;
            if (!$item->is($newItem)) {
                $item->stockMovementAs('adjustment_edit', $stockAdjustment, 'Penyesuaian dipindah ke barang lain')->save();
            }
            $newItem->stockMovementAs('adjustment_edit', $stockAdjustment, $stockAdjustment->reason_label)->save();

            DB::commit();
            return redirect()->route('stock-adjustments.index')->with('success', 'Stock Adjustment updated successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', 'Failed to update Stock Adjustment: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy(StockAdjustment $stockAdjustment)
    {
        try {
            DB::beginTransaction();

            // Reverse the adjustment (row locked: a sale at the same moment must not be overwritten)
            $item = Item::lockForUpdate()->find($stockAdjustment->item_id);
            if ($stockAdjustment->type === 'increase') {
                $item->stock_quantity -= $stockAdjustment->quantity;
            } else {
                $item->stock_quantity += $stockAdjustment->quantity;
            }
            // Taking back an increase whose goods were already sold would leave negative stock
            if ($item->stock_quantity < 0 && $stockAdjustment->type === 'increase') {
                DB::rollBack();
                return redirect()->route('stock-adjustments.index')
                    ->with('error', "Penyesuaian tidak dapat dihapus: stok {$item->name} akan menjadi {$item->stock_quantity} (barang sudah terjual).");
            }
            $item->stockMovementAs('adjustment_delete', $stockAdjustment)->save();

            // Delete the adjustment record
            $stockAdjustment->delete();
            StockMovement::detachReference(StockAdjustment::class, [$stockAdjustment->id]);

            DB::commit();
            return redirect()->route('stock-adjustments.index')->with('success', 'Stock Adjustment deleted successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->route('stock-adjustments.index')->with('error', 'Failed to delete Stock Adjustment: ' . $e->getMessage());
        }
    }
}
