<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Who did what and when. Model changes are written by the Auditable trait,
 * logins by App\Listeners\LogAuthActivity, other actions with AuditLog::record().
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'created' => 'Tambah',
        'updated' => 'Ubah',
        'deleted' => 'Hapus',
        'cancelled' => 'Batal Transaksi',
        'deleted_all' => 'Hapus Semua',
        'shift_opened' => 'Buka Shift',
        'shift_closed' => 'Tutup Shift',
        'login' => 'Login',
        'logout' => 'Logout',
        'login_failed' => 'Login Gagal',
        'sql_import' => 'Import SQL',
    ];

    /** What each audited model is called on the audit page */
    public const SUBJECTS = [
        Item::class => 'Barang',
        Category::class => 'Kategori',
        Supplier::class => 'Supplier',
        StockIn::class => 'Barang Masuk',
        StockAdjustment::class => 'Penyesuaian Stok',
        Transaction::class => 'Transaksi',
        User::class => 'Pengguna',
        SystemSetting::class => 'Pengaturan',
        CashShift::class => 'Shift Kasir',
    ];

    protected $fillable = [
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'subject_label',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Write one entry. An audit problem is logged but never breaks the action being audited.
     */
    public static function record(string $event, string $description, ?Model $subject = null, ?array $old = null, ?array $new = null, ?int $userId = null): ?self
    {
        try {
            $request = app()->runningInConsole() && !app()->runningUnitTests() ? null : request();

            return static::create([
                'user_id' => $userId ?? Auth::id(),
                'event' => $event,
                'auditable_type' => $subject ? get_class($subject) : null,
                'auditable_id' => $subject?->getKey(),
                'subject_label' => $subject && method_exists($subject, 'auditLabel') ? mb_substr($subject->auditLabel(), 0, 255) : null,
                'description' => mb_substr($description, 0, 255),
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('Audit log failed: ' . $e->getMessage());
            return null;
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getEventLabelAttribute(): string
    {
        return self::EVENTS[$this->event] ?? ucfirst(str_replace('_', ' ', $this->event));
    }

    public function getSubjectNameAttribute(): ?string
    {
        return $this->auditable_type ? (self::SUBJECTS[$this->auditable_type] ?? class_basename($this->auditable_type)) : null;
    }

    public function getEventColorAttribute(): string
    {
        return match ($this->event) {
            'created', 'login', 'shift_opened' => 'success',
            'updated', 'shift_closed' => 'info',
            'deleted', 'deleted_all', 'cancelled', 'login_failed' => 'danger',
            default => 'secondary',
        };
    }
}
