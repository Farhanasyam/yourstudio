<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use HasFactory, Auditable;

    protected $fillable = [
        'name',
        'description',
        'sku',
        'barcode',
        'category_id',
        'supplier_id',
        'purchase_price',
        'selling_price',
        'stock_quantity',
        'minimum_stock',
        'unit',
        'image',
        'is_active',
    ];

    /** Harga beli is the owner's (User::canViewCost): never sent along when an item is turned into JSON */
    protected $hidden = ['purchase_price'];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    // Auto-generate SKU
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Stock changes are on the kartu stok (stock_movements), not in the audit log */
    protected array $auditExclude = ['stock_quantity'];

    /** What caused the next stock change, set with stockMovementAs() and used once. */
    protected ?array $stockMovementContext = null;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->sku)) {
                $item->sku = 'SKU-' . strtoupper(uniqid());
            }
        });

        // Kartu stok: every stock change made through the model (save, increment, decrement) is written down,
        // so a code path that forgets to label its change still shows up (as "Lainnya").
        static::created(function (Item $item) {
            $item->recordStockMovement(0, (int) $item->stock_quantity, 'initial');
        });

        static::updated(function (Item $item) {
            if ($item->wasChanged('stock_quantity')) {
                $item->recordStockMovement((int) $item->getOriginal('stock_quantity'), (int) $item->stock_quantity);
            }
        });
    }

    /**
     * Label the next stock change of this item on its kartu stok.
     * $reference is the Transaction / StockIn / StockAdjustment behind it.
     */
    public function stockMovementAs(string $type, ?Model $reference = null, ?string $note = null): static
    {
        $this->stockMovementContext = compact('type', 'reference', 'note');
        return $this;
    }

    private function recordStockMovement(int $before, int $after, string $defaultType = 'other'): void
    {
        $context = $this->stockMovementContext ?? ['type' => $defaultType];
        $this->stockMovementContext = null;
        StockMovement::record($this, $before, $after, $context);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function stockInDetails()
    {
        return $this->hasMany(StockInDetail::class);
    }

    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function shopeePrice()
    {
        return $this->hasOne(ItemShopeePrice::class);
    }

    /** Gudang atas and online stock; the shop floor stock is stock_quantity (see ItemStock) */
    public function locationStocks()
    {
        return $this->hasMany(ItemStock::class);
    }

    public function barcodes()
    {
        return $this->hasMany(Barcode::class)->where('is_active', true);
    }

    public function allBarcodes()
    {
        return $this->hasMany(Barcode::class);
    }

    /** Items the kasir can scan: an active barcode, or the item's own barcode field. */
    public function scopeHasBarcode($query, bool $has = true)
    {
        $method = $has ? 'where' : 'whereNot';
        return $query->$method(function ($q) {
            $q->whereHas('barcodes')->orWhere(fn ($own) => $own->whereNotNull('barcode')->where('barcode', '!=', ''));
        });
    }

    /**
     * Every scannable code of the item, the one to print on a label first:
     * the item's own barcode field, then active barcodes in Barcode::LABEL_PREFERENCE order.
     * Needs the `barcodes` relation (active only) to be loaded or loads it.
     *
     * @return array<int, array{value: string, type: string, id: int|null}>
     */
    public function scanCodes(): array
    {
        $codes = [];
        if ($this->barcode) {
            $codes[] = ['value' => $this->barcode, 'type' => Barcode::detectType($this->barcode), 'id' => null];
        }
        $rank = array_flip(Barcode::LABEL_PREFERENCE);
        foreach ($this->barcodes->sortBy(fn ($b) => [$rank[strtoupper($b->barcode_type)] ?? 9, $b->id]) as $b) {
            $codes[] = ['value' => $b->barcode_value, 'type' => strtoupper($b->barcode_type), 'id' => $b->id];
        }
        return $codes;
    }

    // Check if stock is low
    public function isLowStock()
    {
        return $this->stock_quantity <= $this->minimum_stock;
    }

    // Get profit margin
    public function getProfitMargin()
    {
        if ($this->purchase_price > 0) {
            return (($this->selling_price - $this->purchase_price) / $this->purchase_price) * 100;
        }
        return 0;
    }
}