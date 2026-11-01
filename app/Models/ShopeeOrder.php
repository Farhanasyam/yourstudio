<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopeeOrder extends Model
{
    /** Shopee order_status codes. An order counts as sold (taken off the online stock) unless listed in NOT_SOLD. */
    public const STATUSES = [
        'UNPAID' => 'Belum Bayar',
        'READY_TO_SHIP' => 'Perlu Dikirim',
        'PROCESSED' => 'Diproses',
        'RETRY_SHIP' => 'Kirim Ulang',
        'SHIPPED' => 'Dikirim',
        'TO_CONFIRM_RECEIVE' => 'Menunggu Diterima',
        'COMPLETED' => 'Selesai',
        'IN_CANCEL' => 'Proses Batal',
        'CANCELLED' => 'Batal',
        'TO_RETURN' => 'Pengembalian',
    ];

    public const NOT_SOLD = ['UNPAID', 'CANCELLED'];

    protected $fillable = [
        'order_sn',
        'status',
        'ordered_at',
        'buyer_username',
        'total_amount',
        'source',
    ];

    protected $casts = [
        'ordered_at' => 'datetime',
        'total_amount' => 'decimal:2',
    ];

    public function lines()
    {
        return $this->hasMany(ShopeeOrderItem::class);
    }

    public function isSold(): bool
    {
        return !in_array($this->status, self::NOT_SOLD, true);
    }

    public function scopeSold($query)
    {
        return $query->whereNotIn('status', self::NOT_SOLD);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
