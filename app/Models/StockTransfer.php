<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Stock moved from one place to another, e.g. from the gudang atas to the shop floor or the online stock. */
class StockTransfer extends Model
{
    use Auditable;

    protected $fillable = [
        'transaction_code',
        'item_id',
        'from_location',
        'to_location',
        'quantity',
        'transfer_date',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'transfer_date' => 'date',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($transfer) {
            if (empty($transfer->transaction_code)) {
                $transfer->transaction_code = 'TRF-' . date('Ymd') . '-' . strtoupper(uniqid());
            }
        });
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getFromLabelAttribute(): string
    {
        return ItemStock::label($this->from_location);
    }

    public function getToLabelAttribute(): string
    {
        return ItemStock::label($this->to_location);
    }
}
