<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A cashier's shift: the cash in the drawer at the start, the sales made during it,
 * and on closing the cash counted against what should be there.
 * While open the figures are computed from the sales; closing freezes them.
 */
class CashShift extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'opened_at',
        'opening_cash',
        'opening_note',
        'closed_at',
        'closed_by',
        'transaction_count',
        'cash_sales',
        'non_cash_sales',
        'unpaid_sales',
        'expected_cash',
        'counted_cash',
        'cash_difference',
        'closing_note',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'cash_sales' => 'decimal:2',
        'non_cash_sales' => 'decimal:2',
        'unpaid_sales' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
    ];

    public const PAYMENT_METHODS = [
        'cash' => 'Tunai',
        'card' => 'Kartu',
        'transfer' => 'Transfer',
        'qris' => 'QRIS',
    ];

    public static function openFor(int $userId): ?self
    {
        return static::where('user_id', $userId)->where('status', 'open')->latest('id')->first();
    }

    /**
     * The cashier's shift that was running at a moment (open then, or still open), e.g. for an
     * offline sale synced later: its cash went into that shift's drawer, not the one open now.
     */
    public static function runningAt(int $userId, \DateTimeInterface $at): ?self
    {
        return static::where('user_id', $userId)
            ->where('opened_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $at))
            ->latest('opened_at')
            ->first();
    }

    /**
     * A sale reached a closed shift late (offline sale synced after closing). Its cash was in the
     * drawer when it was counted, so recompute what was expected; the counted cash stays.
     */
    public function refreshClosedTotals(): void
    {
        if ($this->isOpen()) {
            return;
        }
        $summary = $this->summary();
        $this->update([
            'transaction_count' => $summary['transaction_count'],
            'cash_sales' => $summary['cash_sales'],
            'non_cash_sales' => $summary['non_cash_sales'],
            'unpaid_sales' => $summary['unpaid_sales'],
            'expected_cash' => $summary['expected_cash'],
            'cash_difference' => (float) $this->counted_cash - $summary['expected_cash'],
        ]);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'shift_id');
    }

    /** "+Rp 5.000" / "-Rp 5.000" / "Rp 0", for cash differences */
    public static function signedRupiah(float $amount): string
    {
        return ($amount > 0 ? '+' : ($amount < 0 ? '-' : '')) . 'Rp ' . number_format(abs($amount), 0, ',', '.');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function auditLabel(): string
    {
        return ($this->user->name ?? 'Kasir') . ' ' . $this->opened_at?->format('d/m/Y H:i');
    }

    /**
     * Sales of the shift. Cash only counts when the sale is paid: an invoice marked
     * "belum lunas" hasn't put money in the drawer. Cancelled sales returned their money.
     */
    public function summary(): array
    {
        $sales = $this->transactions()->where('status', 'completed')
            ->selectRaw('payment_method, payment_status, COUNT(*) as count, SUM(total_amount) as total')
            ->groupBy('payment_method', 'payment_status')
            ->get();

        $paid = $sales->where('payment_status', '!=', 'unpaid');
        $byMethod = [];
        foreach (self::PAYMENT_METHODS as $method => $label) {
            $rows = $paid->where('payment_method', $method);
            $byMethod[$method] = ['label' => $label, 'count' => (int) $rows->sum('count'), 'total' => (float) $rows->sum('total')];
        }

        $cashSales = $byMethod['cash']['total'];

        return [
            'transaction_count' => (int) $sales->sum('count'),
            'total_sales' => (float) $sales->sum('total'),
            'cash_sales' => $cashSales,
            'non_cash_sales' => (float) $paid->where('payment_method', '!=', 'cash')->sum('total'),
            'unpaid_sales' => (float) $sales->where('payment_status', 'unpaid')->sum('total'),
            'cancelled_count' => $this->transactions()->where('status', 'cancelled')->count(),
            'expected_cash' => (float) $this->opening_cash + $cashSales,
            'by_method' => $byMethod,
        ];
    }
}
