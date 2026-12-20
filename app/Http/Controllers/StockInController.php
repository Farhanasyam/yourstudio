<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\Barcode;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\LocationStockMovement;
use App\Models\StockIn;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockInController extends Controller
{
    public function index(Request $request)
    {
        $query = StockIn::with(['supplier', 'user']);
        
        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('transaction_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('supplier', function($supplierQuery) use ($search) {
                      $supplierQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('details.item', function($itemQuery) use ($search) {
                      $itemQuery->where('name', 'like', "%{$search}%")
                               ->orWhere('sku', 'like', "%{$search}%");
                  });
            });
        }
        
        // Filter by supplier
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }
        
        // Filter by date range
        if ($request->filled('start_date')) {
            $query->where('transaction_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('transaction_date', '<=', $request->end_date);
        }
        
        // Filter by the place the goods went to
        if ($request->filled('location')) {
            $query->where('location', $request->location);
        }
        
        $stockIns = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();
        
        // Get suppliers for filter
        $suppliers = Supplier::orderBy('name')->get();
        
        if ($request->ajax()) {
            return response()->json([
                'html' => view('pages.stock-in.partials.table', compact('stockIns'))->render(),
                'pagination' => $stockIns->links()->toHtml()
            ]);
        }
        
        return view('pages.stock-in.index', compact('stockIns', 'suppliers'));
    }

    public function create()
    {
        return view('pages.stock-in.create', [
            'suppliers' => Supplier::orderBy('name')->get(),
            'items' => ItemStock::pickerItems(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validateForm(Request $request): array
    {
        return $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'location' => ['nullable', Rule::in(array_keys(ItemStock::LOCATIONS))],
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.purchase_price' => 'required|numeric|min:0',
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.quantity.required' => 'Isi jumlah untuk setiap barang.',
            'items.*.purchase_price.required' => 'Isi harga beli untuk setiap barang.',
        ]);
    }

    /** Write the lines of a stock-in and take over their price (and supplier, when the item had none). */
    private function saveDetails(StockIn $stockIn, array $lines): void
    {
        foreach ($lines as $line) {
            $stockIn->details()->create([
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'purchase_price' => $line['purchase_price'],
                'subtotal' => $line['quantity'] * $line['purchase_price'],
            ]);

            $item = Item::find($line['item_id']);
            $item->purchase_price = $line['purchase_price']; // last purchase price
            // Items without a supplier take the one they were bought from (keeps Items > filter Supplier right)
            $item->supplier_id = $item->supplier_id ?? $stockIn->supplier_id;
            $item->save();
        }
    }

    private static function total(array $lines): float
    {
        return collect($lines)->sum(fn ($line) => $line['quantity'] * $line['purchase_price']);
    }

    public function store(Request $request)
    {
        $data = $this->validateForm($request);

        try {
            $stockIn = DB::transaction(function () use ($data) {
                $stockIn = StockIn::create([
                    'supplier_id' => $data['supplier_id'],
                    'location' => $data['location'] ?? ItemStock::OFFLINE,
                    'user_id' => Auth::id(),
                    'transaction_date' => $data['transaction_date'],
                    'total_amount' => self::total($data['items']),
                    'notes' => $data['notes'] ?? null,
                    'status' => 'completed',
                ]);

                // Lock the items in id order first, so two stock-ins can't wait on each other
                Item::whereIn('id', collect($data['items'])->pluck('item_id'))->orderBy('id')->lockForUpdate()->get();

                $this->saveDetails($stockIn, $data['items']);
                foreach ($data['items'] as $line) {
                    // Stock that is already minus (oversold) may be filled up in steps
                    ItemStock::change(Item::find($line['item_id']), $stockIn->location, (int) $line['quantity'], 'stock_in', $stockIn, null, true);
                }

                return $stockIn;
            });
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menyimpan stok masuk: ' . $e->getMessage())->withInput();
        }

        // The detail page offers the next step: print the labels
        return redirect()->route('stock-in.show', $stockIn)
            ->with('success', count($data['items']) . ' barang masuk ke ' . ItemStock::label($stockIn->location) . '.');
    }

    public function show(StockIn $stockIn)
    {
        $stockIn->load(['supplier', 'user', 'details.item.barcodes']);

        // Labels to print per item: one for each piece, none when the packaging already has a barcode
        $labels = [];
        foreach ($stockIn->details as $detail) {
            $code = $detail->item?->scanCodes()[0]['value'] ?? null;
            if ($code !== null) {
                $needed = Barcode::needsLabel($code) ? $detail->quantity : 0;
                $labels[$detail->item_id] = min(500, ($labels[$detail->item_id] ?? 0) + $needed);
            }
        }

        return view('pages.stock-in.show', compact('stockIn', 'labels'));
    }

    public function edit(StockIn $stockIn)
    {
        $stockIn->load('details');

        return view('pages.stock-in.edit', [
            'stockIn' => $stockIn,
            'suppliers' => Supplier::orderBy('name')->get(),
            'items' => ItemStock::pickerItems($stockIn->details->pluck('item_id')->all()),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, StockIn $stockIn)
    {
        $data = $this->validateForm($request);
        $location = $data['location'] ?? $stockIn->location;

        try {
            DB::transaction(function () use ($data, $location, $stockIn) {
                // Net stock change per place and item (new quantities minus the old ones), applied once
                // each below so the stock card shows a single line per item for this edit.
                $changes = [];
                foreach ($stockIn->details as $detail) {
                    $changes[$stockIn->location][$detail->item_id] = ($changes[$stockIn->location][$detail->item_id] ?? 0) - $detail->quantity;
                }
                foreach ($data['items'] as $line) {
                    $changes[$location][$line['item_id']] = ($changes[$location][$line['item_id']] ?? 0) + (int) $line['quantity'];
                }

                $ids = collect($changes)->flatMap(fn ($items) => array_keys($items))->unique();
                $items = Item::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $stockIn->details()->delete();
                $stockIn->update([
                    'supplier_id' => $data['supplier_id'],
                    'location' => $location,
                    'transaction_date' => $data['transaction_date'],
                    'total_amount' => self::total($data['items']),
                    'notes' => $data['notes'] ?? null,
                ]);
                $this->saveDetails($stockIn, $data['items']);

                $negative = [];
                foreach ($changes as $place => $perItem) {
                    foreach ($perItem as $itemId => $delta) {
                        $after = ItemStock::change($items[$itemId], $place, $delta, 'stock_in_edit', $stockIn, null, true);
                        // Reducing a stock-in below what has already been sold would leave negative stock
                        // (stock that was already minus may still be raised or left as it is)
                        if ($after < 0 && $delta < 0) {
                            $negative[] = $items[$itemId]->name;
                        }
                    }
                }
                if ($negative) {
                    throw ValidationException::withMessages([ // rolls everything back
                        'items' => 'Perubahan ditolak: stok akan minus untuk ' . implode(', ', array_unique($negative)) . ' (barang sudah terjual atau dipindah).',
                    ]);
                }
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal memperbarui stok masuk: ' . $e->getMessage())->withInput();
        }

        return redirect()->route('stock-in.index')->with('success', 'Stok masuk berhasil diperbarui.');
    }

    public function destroy(StockIn $stockIn)
    {
        try {
            DB::transaction(function () use ($stockIn) {
                // Reverse stock changes; refuses if the goods were already sold or moved
                foreach ($stockIn->details->sortBy('item_id') as $detail) {
                    ItemStock::change($detail->item, $stockIn->location, -$detail->quantity, 'stock_in_delete', $stockIn);
                }

                $stockIn->details()->delete();
                $stockIn->delete();
                StockMovement::detachReference(StockIn::class, [$stockIn->id]);
                LocationStockMovement::where('reference_type', StockIn::class)->where('reference_id', $stockIn->id)
                    ->update(['reference_id' => null]);
            });
        } catch (InsufficientStockException $e) {
            return redirect()->route('stock-in.index')
                ->with('error', 'Stok masuk tidak dapat dihapus karena barangnya sudah terjual atau dipindah. ' . $e->getMessage());
        } catch (\Exception $e) {
            return redirect()->route('stock-in.index')->with('error', 'Gagal menghapus stok masuk: ' . $e->getMessage());
        }

        return redirect()->route('stock-in.index')->with('success', 'Stok masuk berhasil dihapus.');
    }
}
