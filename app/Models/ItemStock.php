<?php

namespace App\Models;

use App\Exceptions\InsufficientStockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Stock of an item at one place. The shop floor ("offline") is items.stock_quantity,
 * so the kasir, stock in and stock adjustments keep working on it; gudang atas and online
 * are rows of this table. Change any of them with ItemStock::change() inside a DB transaction.
 */
class ItemStock extends Model
{
    public const GUDANG_ATAS = 'gudang_atas';
    public const OFFLINE = 'offline';
    public const ONLINE = 'online';

    /** In display order: the selling places first, the backup stock last */
    public const LOCATIONS = [
        self::OFFLINE => 'Offline (Toko)',
        self::ONLINE => 'Online (Shopee)',
        self::GUDANG_ATAS => 'Gudang',
    ];

    protected $fillable = ['item_id', 'location', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    public static function label(string $location): string
    {
        return self::LOCATIONS[$location] ?? $location;
    }

    /** Stock of the item at a place, as [location => quantity] for all places. */
    public static function quantitiesOf(Item $item): array
    {
        $rows = static::where('item_id', $item->id)->pluck('quantity', 'location');

        return [
            self::OFFLINE => (int) $item->stock_quantity,
            self::ONLINE => (int) ($rows[self::ONLINE] ?? 0),
            self::GUDANG_ATAS => (int) ($rows[self::GUDANG_ATAS] ?? 0),
        ];
    }

    /**
     * Add (+) or take (-) stock at a place and write it on that place's card.
     * Throws InsufficientStockException when the stock would drop below zero, unless $allowNegative
     * (a Shopee sale already happened, so it is recorded even when the online stock wasn't kept up).
     *
     * @return int the stock after the change
     */
    public static function change(Item $item, string $location, int $delta, string $type, ?Model $reference = null, ?string $note = null, bool $allowNegative = false): int
    {
        if (!isset(self::LOCATIONS[$location])) {
            throw new \InvalidArgumentException("Unknown stock location: {$location}");
        }

        if ($location === self::OFFLINE) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $after = $item->stock_quantity + $delta;
            if ($after < 0 && !$allowNegative) {
                throw new InsufficientStockException($item, $location, $item->stock_quantity);
            }
            $item->stock_quantity = $after;
            $item->stockMovementAs($type, $reference, $note)->save();
            return $after;
        }

        $row = static::where('item_id', $item->id)->where('location', $location)->lockForUpdate()->first()
            ?? static::create(['item_id' => $item->id, 'location' => $location, 'quantity' => 0]);

        $before = $row->quantity;
        $after = $before + $delta;
        if ($after < 0 && !$allowNegative) {
            throw new InsufficientStockException($item, $location, $before);
        }
        if ($delta === 0) {
            return $after;
        }

        $row->update(['quantity' => $after]);
        LocationStockMovement::create([
            'item_id' => $item->id,
            'location' => $location,
            'type' => $type,
            'quantity' => $delta,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $reference ? get_class($reference) : null,
            'reference_id' => $reference?->getKey(),
            'reference_code' => $reference?->transaction_code ?? $reference?->order_sn,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
            'user_id' => Auth::id(),
        ]);

        return $after;
    }

    /** Items query with gudang_atas_stock and online_stock columns joined in. */
    public static function itemsWithLocationStock()
    {
        // One row per item and place at most, so the SUM is that row's quantity, or 0 without one
        $sub = fn (string $location) => DB::table('item_stocks')->selectRaw('COALESCE(SUM(quantity), 0)')
            ->whereColumn('item_stocks.item_id', 'items.id')->where('location', $location);

        return Item::query()->select('items.*')
            ->selectSub($sub(self::GUDANG_ATAS), 'gudang_atas_stock')
            ->selectSub($sub(self::ONLINE), 'online_stock');
    }

    /**
     * Items for the scan / search box of the stock forms (public/assets/js/item-lines.js).
     * $alsoIds: items already on the form being edited, even when they were deactivated since.
     */
    public static function pickerItems(array $alsoIds = [], ?int $onlyId = null): \Illuminate\Support\Collection
    {
        $showCost = (bool) Auth::user()?->canViewCost();

        return static::itemsWithLocationStock()->with('barcodes:id,item_id,barcode_value,is_active')
            ->where(fn ($q) => $q->where('items.is_active', true)->orWhereIn('items.id', $alsoIds))
            ->when($onlyId, fn ($q) => $q->where('items.id', $onlyId))
            ->orderBy('items.name')->get()
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit' => $item->unit,
                'codes' => $item->barcodes->pluck('barcode_value')->push($item->barcode, $item->sku)->filter()->unique()->values(),
                'stock' => [
                    self::OFFLINE => (int) $item->stock_quantity,
                    self::ONLINE => (int) $item->online_stock,
                    self::GUDANG_ATAS => (int) $item->gudang_atas_stock,
                ],
                'cost' => $showCost ? (float) $item->purchase_price : null, // harga beli is the owner's
            ]);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }
}
