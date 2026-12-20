<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Barcode extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'barcode_type',
        'barcode_value',
        'barcode_image_path',
        'is_active',        // Tambahkan field ini
        'is_printed',
        'printed_at',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',   // Tambahkan cast ini
        'is_printed' => 'boolean',
        'printed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relasi ke model Item
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Relasi ke model User (creator)
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scope untuk barcode yang aktif
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope untuk barcode yang tidak aktif
     */
    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    /**
     * Scope untuk barcode yang sudah dicetak
     */
    public function scopePrinted($query)
    {
        return $query->where('is_printed', true);
    }

    /**
     * Scope untuk barcode yang belum dicetak
     */
    public function scopeUnprinted($query)
    {
        return $query->where('is_printed', false);
    }

    /**
     * Scope untuk mencari berdasarkan nilai barcode
     */
    public function scopeByBarcodeValue($query, $barcodeValue)
    {
        return $query->where('barcode_value', $barcodeValue);
    }

    /**
     * Alias for barcode_value (untuk kompatibilitas view yang memakai barcode_number)
     */
    public function getBarcodeNumberAttribute()
    {
        return $this->barcode_value;
    }

    /**
     * Get barcode display name
     */
    public function getDisplayNameAttribute()
    {
        return $this->item->name ?? 'Unknown Item';
    }

    /**
     * Check if barcode has image
     */
    public function hasImage()
    {
        return !is_null($this->barcode_image_path) &&
               file_exists(storage_path('app/public/' . $this->barcode_image_path));
    }

    /** Printed on labels in this order of preference when an item has several barcodes. */
    public const LABEL_PREFERENCE = ['EAN13', 'CODE128', 'CODE39', 'QR'];

    /**
     * New in-store barcode for an item: EAN-13 starting with "20" (the GS1 range reserved for
     * a shop's own codes, so it never clashes with a real product barcode), then the item id and
     * random digits, then the check digit. 13 digits, so the kasir adds it as soon as it is scanned.
     */
    public static function generateValue(int $itemId): string
    {
        do {
            $code = '20' . str_pad((string) ($itemId % 1000000), 6, '0', STR_PAD_LEFT) . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $value = $code . static::ean13CheckDigit($code);
        } while (static::valueTaken($value));

        return $value;
    }

    /**
     * Type for a scanned/typed code: a valid EAN-13 stays EAN-13 (prints like the packaging),
     * anything else is printed as CODE128, which can hold any letters and digits.
     */
    public static function detectType(string $value): string
    {
        if (preg_match('/^\d{13}$/', $value) && static::ean13CheckDigit(substr($value, 0, 12)) === (int) $value[12]) {
            return 'EAN13';
        }
        return 'CODE128';
    }

    /** Is this code already used by any item (barcodes table or the item's own barcode field)? */
    public static function valueTaken(string $value, ?int $ignoreBarcodeId = null): bool
    {
        return static::where('barcode_value', $value)->when($ignoreBarcodeId, fn ($q) => $q->where('id', '!=', $ignoreBarcodeId))->exists()
            || Item::where('barcode', $value)->exists();
    }

    /** A code the shop made itself has to be printed; a code from the packaging (EAN/UPC) is already on the goods. */
    public static function needsLabel(string $value): bool
    {
        return !preg_match('/^(\d{8}|\d{12}|[013-9]\d{12}|\d{14})$/', $value);
    }

    public static function ean13CheckDigit(string $first12): int
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $first12[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return (10 - $sum % 10) % 10;
    }
}