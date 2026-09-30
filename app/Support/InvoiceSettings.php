<?php

namespace App\Support;

use App\Models\SystemSetting;

/**
 * Texts printed on the invoice. They live in system_settings (group "invoice")
 * and only the Super Admin can change them (Pengaturan Invoice page).
 */
class InvoiceSettings
{
    public const GROUP = 'invoice';

    /**
     * key => [default value, type, label, description]
     */
    public static function definitions(): array
    {
        return [
            'invoice_title' => ['INVOICE', 'text', 'Judul Invoice', 'Judul besar di pojok kanan atas invoice'],
            'invoice_number_prefix' => ['INV', 'text', 'Awalan Nomor Invoice', 'Contoh: INV menghasilkan INV/20260929/000123'],
            'invoice_intro' => ['Terima kasih atas kepercayaan Anda. Berikut rincian pembelian Anda:', 'textarea', 'Kalimat Pembuka', 'Ditampilkan di atas tabel barang'],
            'invoice_payment_title' => ['INFO PAYMENT', 'text', 'Judul Info Pembayaran', 'Judul di atas informasi pembayaran (bagian bawah invoice), selalu tampil huruf kapital'],
            'invoice_payment_info' => ['', 'textarea', 'Informasi Pembayaran', 'Misalnya: BCA - 1234567890 (baris baru) a.n Nama Pemilik. Kosongkan untuk menyembunyikan'],
            'invoice_notes' => ['Barang yang sudah dibeli tidak dapat ditukar atau dikembalikan.', 'textarea', 'Catatan / Syarat & Ketentuan', 'Kosongkan untuk menyembunyikan'],
            'invoice_signature_label' => ['Hormat kami,', 'text', 'Teks di Atas Tanda Tangan', 'Kosongkan untuk menyembunyikan kolom tanda tangan'],
            'invoice_signature_name' => ['YOUR STUDIO', 'text', 'Nama di Bawah Tanda Tangan', ''],
            'invoice_footer' => ['Terima kasih telah berbelanja di YOUR STUDIO. Sampai jumpa lagi!', 'textarea', 'Footer Invoice', 'Teks paling bawah invoice'],
            'invoice_show_cashier' => ['1', 'boolean', 'Tampilkan Nama Kasir', 'Tampilkan nama kasir di invoice'],
        ];
    }

    /** Rows ready to insert into system_settings. */
    public static function rows(): array
    {
        $rows = [];
        foreach (static::definitions() as $key => [$value, $type, $label, $description]) {
            $rows[] = [
                'key' => $key,
                'value' => $value,
                'type' => $type,
                'group' => static::GROUP,
                'label' => $label,
                'description' => $description,
                'is_public' => false,
            ];
        }
        return $rows;
    }

    /** Current values, falling back to the defaults for rows that don't exist. */
    public static function values(): array
    {
        $stored = SystemSetting::whereIn('key', array_keys(static::definitions()))->pluck('value', 'key');

        $values = [];
        foreach (static::definitions() as $key => [$default, $type]) {
            $value = $stored->has($key) ? (string) $stored[$key] : $default;
            $values[$key] = $type === 'boolean' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $value;
        }
        return $values;
    }

    public static function keys(): array
    {
        return array_keys(static::definitions());
    }
}
