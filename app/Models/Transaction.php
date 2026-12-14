<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use HasFactory, Auditable;

    protected $fillable = [
        'transaction_code',
        'cashier_id',
        'shift_id',
        'transaction_date',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'payment_method',
        'status',
        'notes',
        'client_uuid',
        'is_offline',
        'needs_review',
        'customer_name',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'payment_status',
    ];

    /**
     * Validation rules
     */
    public static $rules = [
        'cashier_id' => 'required|exists:users,id',
        'transaction_date' => 'required|date',
        'total_amount' => 'required|numeric|min:0',
        'paid_amount' => 'required|numeric|min:0',
        'payment_method' => 'required|in:cash,card,transfer,qris',
        'status' => 'required|in:pending,completed,cancelled',
    ];

    protected $casts = [
        'transaction_date' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'is_offline' => 'boolean',
        'needs_review' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    /** Every sale is already in the transaction history; the audit log records changes to it and deletions */
    protected array $auditEvents = ['updated', 'deleted'];

    protected function auditEvent(string $event): string
    {
        return $event === 'updated' && $this->wasChanged('status') && $this->status === 'cancelled' ? 'cancelled' : $event;
    }

    /**
     * The relationships that should always be loaded.
     */
    protected $with = [];

    /**
     * Generate transaction code automatically
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($transaction) {
            if (empty($transaction->transaction_code)) {
                $transaction->transaction_code = 'TXN-' . date('Ymd') . '-' . str_pad(
                    static::whereDate('created_at', today())->count() + 1, 
                    4, 
                    '0', 
                    STR_PAD_LEFT
                );
            }
            
            // Ensure cashier_id is set if not provided
            if (empty($transaction->cashier_id) && auth()->check()) {
                $transaction->cashier_id = auth()->id();
            }
        });
    }

    /**
     * Relasi ke kasir (User)
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'shift_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id')->withDefault([
            'name' => 'Kasir tidak ditemukan',
            'id' => null
        ]);
    }

    /**
     * Who cancelled the sale (admin / super admin)
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Relasi ke transaction items
     */
    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    /**
     * Scope untuk transaksi hari ini
     */
    public function scopeToday($query)
    {
        return $query->whereDate('transaction_date', today());
    }

    /**
     * Scope untuk transaksi completed
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope untuk transaksi pending
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Get total items dalam transaksi
     */
    public function getTotalItemsAttribute()
    {
        return $this->transactionItems()->sum('quantity');
    }

    /**
     * Format transaction code untuk display
     */
    public function getFormattedCodeAttribute()
    {
        return $this->transaction_code;
    }

    /**
     * Check if transaction can be modified
     */
    public function canBeModified()
    {
        return $this->status === 'pending';
    }

    /** Cash this sale put in the drawer: nothing when non-cash, not paid yet, or cancelled */
    public function cashInDrawer(): float
    {
        return $this->status === 'completed' && $this->payment_method === 'cash' && $this->payment_status !== 'unpaid'
            ? (float) $this->total_amount
            : 0.0;
    }

    /**
     * Calculate change amount
     */
    public function calculateChange($paidAmount)
    {
        return max(0, $paidAmount - $this->total_amount);
    }

    /**
     * Check if transaction has valid cashier
     */
    public function hasValidCashier()
    {
        return $this->cashier_id && $this->cashier && $this->cashier->id;
    }

    /**
     * Get cashier name safely
     */
    public function getCashierNameAttribute()
    {
        return $this->hasValidCashier() ? $this->cashier->name : 'Kasir tidak ditemukan';
    }
}
