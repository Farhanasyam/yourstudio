<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopeeOrderItem extends Model
{
    protected $fillable = [
        'shopee_order_id',
        'item_id',
        'sku',
        'product_name',
        'variation_name',
        'quantity',
        'returned_quantity',
        'price',
        'deducted_quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'returned_quantity' => 'integer',
        'price' => 'decimal:2',
        'deducted_quantity' => 'integer',
    ];

    /** Bought minus returned */
    public function getNetQuantityAttribute(): int
    {
        return max(0, $this->quantity - $this->returned_quantity);
    }

    public function order()
    {
        return $this->belongsTo(ShopeeOrder::class, 'shopee_order_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }
}
