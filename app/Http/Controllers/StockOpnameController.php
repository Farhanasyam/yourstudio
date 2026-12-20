<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemStock;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One form for every stock correction, at any place (toko, gudang, online).
 * The reason says what the typed number means: a counted total, or how many were lost / found.
 */
class StockOpnameController extends Controller
{
    /** Reasons whose number is taken off or added; with any other reason it is the counted total. */
    private const TAKES = ['damaged', 'expired', 'lost'];
    private const ADDS = ['found'];

    public function create(Request $request)
    {
        return view('pages.stock-opname.create', [
            'items' => ItemStock::pickerItems(),
            'location' => isset(ItemStock::LOCATIONS[$request->location]) ? $request->location : ItemStock::OFFLINE,
            'selected' => (int) $request->item_id,
            'modes' => collect(StockAdjustment::REASONS)->map(fn ($label, $reason) => self::mode($reason)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'location' => ['required', Rule::in(array_keys(ItemStock::LOCATIONS))],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'notes' => 'nullable|string|max:200',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|distinct|exists:items,id',
            'items.*.quantity' => ['required', 'integer', self::mode($request->reason) === 'set' ? 'min:0' : 'min:1'],
            'items.*.stock_seen' => 'nullable|integer',
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.quantity.required' => 'Isi jumlah untuk setiap barang.',
            'items.*.quantity.min' => 'Jumlah minimal :min.',
        ]);

        $mode = self::mode($data['reason']);
        $changed = DB::transaction(fn () => $this->apply($data, $mode));
        $same = count($data['items']) - $changed;

        $message = $changed ? "Stok {$changed} barang di " . ItemStock::label($data['location']) . ' diperbarui.' : 'Tidak ada stok yang berubah.';
        if ($same > 0) {
            $message .= " {$same} barang sudah cocok.";
        }

        return redirect()->route('stock-opname.create', ['location' => $data['location']])->with('success', $message);
    }

    /** All lines or none. @return int number of items whose stock changed */
    private function apply(array $data, string $mode): int
    {
        $offline = $data['location'] === ItemStock::OFFLINE;
        $label = StockAdjustment::REASONS[$data['reason']];
        $lines = collect($data['items'])->keyBy('item_id');
        $problems = [];
        $changed = 0;

        // Locked in id order: a sale at the same moment waits, and two opnames can't wait on each other
        foreach (Item::whereIn('id', $lines->keys())->orderBy('id')->lockForUpdate()->get() as $item) {
            $line = $lines[$item->id];
            $quantity = (int) $line['quantity'];
            $before = $offline
                ? (int) $item->stock_quantity
                : (int) ItemStock::where('item_id', $item->id)->where('location', $data['location'])->lockForUpdate()->value('quantity');

            // Sold or moved since the page was opened: the count may be from before or after that, so ask again
            if ($mode === 'set' && isset($line['stock_seen']) && (int) $line['stock_seen'] !== $before) {
                $problems[] = "Stok {$item->name} berubah dari {$line['stock_seen']} menjadi {$before} saat Anda menghitung. Hitung ulang barang ini, lalu simpan lagi.";
                continue;
            }

            $after = match ($mode) {
                'set' => $quantity,
                'take' => $before - $quantity,
                'add' => $before + $quantity,
            };
            if ($after === $before) {
                continue;
            }
            if ($mode === 'take' && $after < 0) {
                $problems[] = "Stok {$item->name} hanya {$before}, tidak bisa dikurangi {$quantity}.";
                continue;
            }

            if ($offline) {
                $adjustment = StockAdjustment::create([
                    'item_id' => $item->id,
                    'user_id' => Auth::id(),
                    'type' => $after > $before ? 'increase' : 'decrease',
                    'quantity' => abs($after - $before),
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'adjustment_date' => today(),
                ]);
                $item->stock_quantity = $after;
                $item->stockMovementAs('adjustment', $adjustment, $label)->save();
            } else {
                // Gudang and online have no adjustment records: the reason goes on their stock card
                $note = $label . (($data['notes'] ?? null) ? ': ' . $data['notes'] : '');
                ItemStock::change($item, $data['location'], $after - $before, 'adjustment', null, $note, true);
            }
            $changed++;
        }

        if ($problems) {
            throw ValidationException::withMessages(['items' => $problems]); // rolls everything back
        }

        return $changed;
    }

    private static function mode(?string $reason): string
    {
        return in_array($reason, self::TAKES, true) ? 'take' : (in_array($reason, self::ADDS, true) ? 'add' : 'set');
    }
}
