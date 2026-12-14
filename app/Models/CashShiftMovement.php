<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cash in (+) or out (-) of a shift's drawer for a sale of another shift. See CashShift::cashMoved(). */
class CashShiftMovement extends Model
{
    public const REFUND = 'refund';
    public const SETTLEMENT = 'settlement';

    public const TYPES = [
        self::REFUND => 'Refund',
        self::SETTLEMENT => 'Pelunasan',
    ];

    protected $fillable = ['shift_id', 'transaction_id', 'transaction_code', 'type', 'amount', 'user_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function shift()
    {
        return $this->belongsTo(CashShift::class, 'shift_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
