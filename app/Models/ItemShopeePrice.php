<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An item's Shopee pricing (one row per item). Only the inputs are stored; the figures of the
 * price spreadsheet are worked out here from them and the item's harga modal (purchase_price).
 */
class ItemShopeePrice extends Model
{
    protected $fillable = ['item_id', 'profit', 'service_fee', 'packaging_cost', 'service_rate', 'category_rate', 'price'];

    protected $casts = [
        'profit' => 'decimal:2',
        'service_fee' => 'decimal:2',
        'packaging_cost' => 'decimal:2',
        'service_rate' => 'decimal:2',
        'category_rate' => 'decimal:2',
        'price' => 'decimal:2',
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    /** Harga bersih: modal + profit + biaya layanan + packaging */
    public function netPrice(): float
    {
        return (float) $this->item->purchase_price + (float) $this->profit + (float) $this->service_fee + (float) $this->packaging_cost;
    }

    /** Shopee's cut in percent: layanan + kategori */
    public function totalRate(): float
    {
        return (float) $this->service_rate + (float) $this->category_rate;
    }

    /** Price that leaves the harga bersih after Shopee's cut, before rounding */
    public function suggestedPrice(): float
    {
        $keep = 1 - $this->totalRate() / 100;
        return $keep > 0 ? round($this->netPrice() / $keep) : 0;
    }

    /** Biaya admin Shopee takes from the listed price */
    public function adminFee(): float
    {
        return round((float) $this->price * $this->totalRate() / 100);
    }

    /** "Profit 20%" column: 20% of the harga bersih */
    public function profit20(): float
    {
        return round($this->netPrice() * 0.2);
    }
}
