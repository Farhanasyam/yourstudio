<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * A cashier's shift: the cash in the drawer at the start, the sales made during it,
 * and on closing the cash counted against what should be there.
 * While open the figures are computed from the sales; closing freezes them.
 */
class CashShift extends Model
{
    /** An offline sale up to this long before the shift opened still belongs to it: device clocks run a bit behind. */
    private const CLOCK_SLACK_MINUTES = 10;

    protected $fillable = [
        'client_uuid',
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
            ->first()
            ?? static::where('user_id', $userId)
                ->whereBetween('opened_at', [$at, \Carbon\Carbon::instance($at)->addMinutes(self::CLOCK_SLACK_MINUTES)])
                ->oldest('opened_at')
                ->first();
    }

    /**
     * What the browser needs to lock or unlock the Kasir page. It keeps the newest of these (`at`),
     * because the offline copy of the Kasir page may be older than the last shift that was closed.
     */
    public static function stateFor(int $userId): array
    {
        $at = (int) floor(microtime(true) * 1000);
        $shift = static::openFor($userId);

        return [
            'required' => (bool) SystemSetting::get('require_cash_shift', false),
            'id' => $shift?->id,
            'opened_at' => $shift?->opened_at->toIso8601String(),
            'at' => $at,
        ];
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

    public function movements()
    {
        return $this->hasMany(CashShiftMovement::class, 'shift_id');
    }

    /**
     * Cash was paid back (refund) or received (settlement) just now for a sale. While the sale's own
     * shift is open its live figures follow the sale. Otherwise the cash left or entered the drawer in
     * use now: the open shift of whoever handles it, or else of the sale's cashier. The closed shift
     * keeps what was in its drawer. Call inside a DB transaction, after updating the sale.
     */
    public static function cashMoved(Transaction $sale, string $type, float $amount): ?CashShiftMovement
    {
        $own = $sale->shift_id ? static::lockForUpdate()->find($sale->shift_id) : null;
        if ($own?->isOpen()) {
            return null;
        }

        $shift = null;
        foreach (array_filter([Auth::id(), $sale->cashier_id]) as $userId) {
            // Locked, so the shift can't be closed before this cash is in its count
            $shift ??= static::where('user_id', $userId)->where('status', 'open')->latest('id')->lockForUpdate()->first();
        }
        if (!$own && !$shift) {
            return null;
        }

        return CashShiftMovement::create([
            'shift_id' => $shift?->id,
            'transaction_id' => $sale->id,
            'transaction_code' => $sale->transaction_code,
            'type' => $type,
            'amount' => $amount,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * The payment of a sale was recorded wrongly and is corrected: no cash moves now, so recompute
     * the shift that took the payment (the one it was settled in, or else the sale's own).
     */
    public static function paymentCorrected(Transaction $sale): void
    {
        $settlement = CashShiftMovement::where('transaction_id', $sale->id)
            ->where('type', CashShiftMovement::SETTLEMENT)->latest('id')->first();

        if ($settlement && $sale->payment_status === 'unpaid') {
            $settlement->delete();
        } elseif ($settlement) {
            $settlement->update(['amount' => $sale->cashInDrawer()]);
        }

        $shiftId = $settlement ? $settlement->shift_id : $sale->shift_id;
        if ($shiftId) {
            static::lockForUpdate()->find($shiftId)?->refreshClosedTotals();
        }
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

        // Sales of this shift refunded or settled in a later one: undo that here, it wasn't this drawer's cash
        $later = CashShiftMovement::whereHas('transaction', fn ($q) => $q->where('shift_id', $this->id))->get(['type', 'amount']);
        $byMethod['cash']['total'] -= (float) $later->sum('amount');
        $cashSales = $byMethod['cash']['total'];

        // And the other way round: cash in this drawer for sales of earlier shifts
        $moved = $this->movements()->get(['type', 'amount']);
        $refunds = -(float) $moved->where('type', CashShiftMovement::REFUND)->sum('amount');
        $settlements = (float) $moved->where('type', CashShiftMovement::SETTLEMENT)->sum('amount');

        return [
            'transaction_count' => (int) $sales->sum('count'),
            'total_sales' => (float) $sales->sum('total'),
            'cash_sales' => $cashSales,
            'non_cash_sales' => (float) $paid->where('payment_method', '!=', 'cash')->sum('total'),
            'unpaid_sales' => (float) $sales->where('payment_status', 'unpaid')->sum('total')
                + (float) $later->where('type', CashShiftMovement::SETTLEMENT)->sum('amount'),
            'cancelled_count' => $this->transactions()->where('status', 'cancelled')->count(),
            'refunds' => $refunds,
            'settlements' => $settlements,
            'expected_cash' => (float) $this->opening_cash + $cashSales + $settlements - $refunds,
            'by_method' => $byMethod,
        ];
    }
}
