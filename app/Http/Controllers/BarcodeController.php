<?php

namespace App\Http\Controllers;

use App\Models\Barcode;
use App\Models\Category;
use App\Models\Item;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Barcodes, organised by item:
 * - one page listing items with their barcodes (search, category, with/without barcode);
 * - one click creates a barcode for every item that has none (or for the chosen ones);
 * - a packaging barcode can be scanned/typed onto an item;
 * - labels for many items at once, many labels per sheet.
 */
class BarcodeController extends Controller
{
    public function index(Request $request)
    {
        $query = Item::with(['category:id,name', 'barcodes']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhereHas('barcodes', fn ($b) => $b->where('barcode_value', 'like', "%{$search}%"))
                  ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('barcode_status')) {
            $query->hasBarcode($request->barcode_status === 'has');
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', (int) $request->is_active);
        }

        $items = $query->orderBy('name')->paginate(25)->withQueryString();
        $categories = Category::orderBy('name')->get(['id', 'name']);

        $totalItems = Item::count();
        $itemsWithBarcodes = Item::hasBarcode()->count();
        $itemsWithoutBarcodes = $totalItems - $itemsWithBarcodes;

        return view('pages.barcodes.index', compact('items', 'categories', 'totalItems', 'itemsWithBarcodes', 'itemsWithoutBarcodes'));
    }

    /**
     * Create a barcode for items that have none: the chosen items (item_ids) or, without a
     * choice, every item without a barcode. Items that already have one are left alone.
     */
    public function generate(Request $request)
    {
        $request->validate([
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer|exists:items,id',
        ]);

        $items = Item::hasBarcode(false)
            ->when($request->filled('item_ids'), fn ($q) => $q->whereIn('id', $request->item_ids))
            ->get(['id']);

        DB::transaction(function () use ($items) {
            foreach ($items as $item) {
                Barcode::create([
                    'item_id' => $item->id,
                    'barcode_value' => Barcode::generateValue($item->id),
                    'barcode_type' => 'EAN13',
                    'is_active' => true,
                    'created_by' => Auth::id(),
                    'is_printed' => false,
                ]);
            }
        });

        $message = $items->isEmpty()
            ? 'Semua barang yang dipilih sudah punya barcode.'
            : "Barcode dibuat untuk {$items->count()} barang.";

        return redirect()->back()->with($items->isEmpty() ? 'warning' : 'success', $message);
    }

    /**
     * Put a barcode that already exists (e.g. scanned from the packaging) on an item.
     */
    public function assign(Request $request)
    {
        $request->merge(['barcode_value' => trim((string) $request->barcode_value)]);
        $request->validate([
            'item_id' => 'required|exists:items,id',
            'barcode_value' => ['required', 'string', 'max:100', 'regex:/^[\x20-\x7E]+$/'],
        ], [
            'barcode_value.required' => 'Scan atau ketik kode barcode.',
            'barcode_value.regex' => 'Kode barcode hanya boleh huruf, angka dan tanda baca biasa.',
        ]);

        $value = $request->barcode_value;
        if (Barcode::valueTaken($value)) {
            $owner = Barcode::where('barcode_value', $value)->with('item:id,name')->first()?->item
                ?? Item::where('barcode', $value)->first(['id', 'name']);
            return redirect()->back()->withInput()
                ->with('error', "Kode {$value} sudah dipakai" . ($owner ? " oleh {$owner->name}" : '') . '.');
        }

        $item = Item::findOrFail($request->item_id);
        Barcode::create([
            'item_id' => $item->id,
            'barcode_value' => $value,
            'barcode_type' => Barcode::detectType($value),
            'is_active' => true,
            'created_by' => Auth::id(),
            'is_printed' => false,
        ]);
        Cache::forget('kasir_barcode_' . $value);

        return redirect()->back()->with('success', "Barcode {$value} ditambahkan ke {$item->name}.");
    }

    public function destroy(Barcode $barcode)
    {
        $value = $barcode->barcode_value;
        $itemName = $barcode->item->name ?? 'barang';
        $barcode->delete();
        Cache::forget('kasir_barcode_' . $value);

        return redirect()->back()->with('success', "Barcode {$value} dihapus dari {$itemName}.");
    }

    /**
     * Label sheet for several items: items[<item id>] = number of labels.
     * An item prints its first code (see Item::scanCodes()); `code` picks a specific one for a single item.
     */
    public function labels(Request $request)
    {
        $request->validate([
            'items' => 'nullable|array',
            'items.*' => 'nullable|integer|min:0|max:500',
            'code' => 'nullable|string|max:100',
        ]);

        $quantities = collect($request->input('items', []))
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn ($qty) => $qty > 0);

        $items = Item::with('barcodes')->whereIn('id', $quantities->keys())->orderBy('name')->get();

        $labels = [];
        $skipped = [];
        foreach ($items as $item) {
            $codes = $item->scanCodes();
            if ($request->filled('code')) {
                $codes = array_values(array_filter($codes, fn ($c) => $c['value'] === $request->code)) ?: $codes;
            }
            if (!$codes) {
                $skipped[] = $item->name;
                continue;
            }
            $labels[] = [
                'name' => $item->name,
                'price' => (float) $item->selling_price,
                'value' => $codes[0]['value'],
                'type' => $codes[0]['type'],
                'qty' => min($quantities[$item->id], 500),
            ];
            if ($codes[0]['id']) {
                Barcode::whereKey($codes[0]['id'])->where('is_printed', false)->update(['is_printed' => true, 'printed_at' => now()]);
            }
        }

        $storeName = SystemSetting::get('store_name') ?: 'YOUR STUDIO';

        return view('pages.barcodes.labels', compact('labels', 'skipped', 'storeName'));
    }

    /**
     * JSON lookup of a barcode value (kept for API use).
     */
    public function search(Request $request)
    {
        $request->validate(['barcode_value' => 'required|string']);

        $barcode = Barcode::where('barcode_value', $request->barcode_value)->with('item:id,name,sku,selling_price,stock_quantity,unit,is_active')->first();
        if (!$barcode) {
            return response()->json(['success' => false, 'message' => 'Barcode not found'], 404);
        }

        // Open to every role (kasir too): only what a shelf label shows, no harga beli, no user details
        return response()->json(['success' => true, 'data' => [
            'barcode_value' => $barcode->barcode_value,
            'barcode_type' => $barcode->barcode_type,
            'is_active' => (bool) $barcode->is_active,
            'item' => $barcode->item ? [
                'id' => $barcode->item->id,
                'name' => $barcode->item->name,
                'sku' => $barcode->item->sku,
                'selling_price' => (float) $barcode->item->selling_price,
                'stock_quantity' => (int) $barcode->item->stock_quantity,
                'unit' => $barcode->item->unit,
                'is_active' => (bool) $barcode->item->is_active,
            ] : null,
        ]]);
    }

    // ---------- Old pages: send bookmarks and old links to the new flow ----------

    public function legacyIndex()
    {
        return redirect()->route('barcodes.index');
    }

    public function legacyItemPrint(Item $item)
    {
        return redirect()->route('barcodes.labels', ['items' => [$item->id => 1]]);
    }

    public function legacyBarcodePrint(Barcode $barcode)
    {
        return redirect()->route('barcodes.labels', ['items' => [$barcode->item_id => 1], 'code' => $barcode->barcode_value]);
    }

    public function legacyShow(Barcode $barcode)
    {
        return redirect()->route('barcodes.index', ['search' => $barcode->barcode_value]);
    }
}
