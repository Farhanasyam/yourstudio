<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line on the card of the gudang atas or online stock. Written by ItemStock::change().
 * (The shop floor's card is StockMovement.)
 */
class LocationStockMovement extends Model
{
    public const TYPES = [
        'stock_in' => 'Stok Masuk',
        'stock_in_edit' => 'Edit Stok Masuk',
        'stock_in_delete' => 'Hapus Stok Masuk',
        'adjustment' => 'Penyesuaian Stok',
        'transfer_in' => 'Pindah Stok Masuk',
        'transfer_out' => 'Pindah Stok Keluar',
        'transfer_delete' => 'Hapus Pindah Stok',
        'shopee_sale' => 'Penjualan Shopee',
        'shopee_cancel' => 'Pembatalan Shopee',
        'shopee_return' => 'Retur Shopee',
    ];

    protected $fillable = [
        'item_id',
        'location',
        'type',
        'quantity',
        'stock_before',
        'stock_after',
        'reference_type',
        'reference_id',
        'reference_code',
        'note',
        'user_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    public function getLocationLabelAttribute(): string
    {
        return ItemStock::label($this->location);
    }
}
