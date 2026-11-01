<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * One line of an item's kartu stok. Written by Item::booted() whenever stock_quantity changes;
 * callers say what caused the change with $item->stockMovementAs(...) before saving.
 */
class StockMovement extends Model
{
    public const TYPES = [
        'opening' => 'Saldo Awal',
        'initial' => 'Stok Awal Barang',
        'item_edit' => 'Edit Data Barang',
        'stock_in' => 'Barang Masuk',
        'stock_in_edit' => 'Edit Barang Masuk',
        'stock_in_delete' => 'Hapus Barang Masuk',
        'adjustment' => 'Penyesuaian Stok',
        'adjustment_edit' => 'Edit Penyesuaian',
        'adjustment_delete' => 'Hapus Penyesuaian',
        'sale' => 'Penjualan',
        'sale_cancel' => 'Pembatalan Penjualan',
        'sale_delete' => 'Hapus Transaksi',
        'transfer_in' => 'Pindah Stok Masuk',
        'transfer_out' => 'Pindah Stok Keluar',
        'transfer_delete' => 'Hapus Pindah Stok',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'item_id',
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

    public static function record(Item $item, int $before, int $after, array $context = []): ?self
    {
        if ($before === $after) {
            return null;
        }

        $reference = $context['reference'] ?? null;

        return static::create([
            'item_id' => $item->id,
            'type' => $context['type'] ?? 'other',
            'quantity' => $after - $before,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $reference ? get_class($reference) : null,
            'reference_id' => $reference?->getKey(),
            'reference_code' => $reference?->transaction_code,
            'note' => isset($context['note']) ? mb_substr($context['note'], 0, 255) : null,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * The source record was deleted: keep its code on the card but drop the id,
     * which a new record could get later (transactions reset AUTO_INCREMENT after "delete all").
     */
    public static function detachReference(string $referenceType, ?array $ids = null): void
    {
        static::where('reference_type', $referenceType)
            ->when($ids !== null, fn ($q) => $q->whereIn('reference_id', $ids))
            ->update(['reference_id' => null]);
    }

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

    /** Page of the sale / stock-in / adjustment behind this line, while it still exists. */
    public function getReferenceUrlAttribute(): ?string
    {
        if (!$this->reference_id || str_ends_with($this->type, '_delete')) {
            return null;
        }

        return match ($this->reference_type) {
            Transaction::class => route('transaction-history.show', $this->reference_id),
            StockIn::class => route('stock-in.show', $this->reference_id),
            StockAdjustment::class => route('stock-adjustments.show', $this->reference_id),
            StockTransfer::class => route('stock-transfers.index', ['search' => $this->reference_code]),
            default => null,
        };
    }
}
