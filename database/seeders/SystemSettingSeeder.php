<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // Store Settings
            [
                'key' => 'store_name',
                'value' => 'YOUR STUDIO',
                'type' => 'text',
                'group' => 'store',
                'label' => 'Nama Toko',
                'description' => 'Nama toko yang akan ditampilkan di struk dan laporan',
                'is_public' => true
            ],
            [
                'key' => 'store_address',
                'value' => 'Jl. Raya Sawojajar Ruko WOW Paris, Kav PA-1 12, Malang',
                'type' => 'text',
                'group' => 'store',
                'label' => 'Alamat Toko',
                'description' => 'Alamat lengkap toko',
                'is_public' => true
            ],
            [
                'key' => 'store_phone',
                'value' => '',
                'type' => 'text',
                'group' => 'store',
                'label' => 'Nomor Telepon',
                'description' => 'Nomor telepon toko',
                'is_public' => true
            ],
            [
                'key' => 'store_instagram',
                'value' => '@your__studio',
                'type' => 'text',
                'group' => 'store',
                'label' => 'Instagram Toko',
                'description' => 'Akun Instagram yang ditampilkan di struk (kosongkan untuk menyembunyikan)',
                'is_public' => false
            ],

            // Receipt Settings
            [
                'key' => 'receipt_header',
                'value' => 'Create your own studio',
                'type' => 'text',
                'group' => 'receipt',
                'label' => 'Header Struk',
                'description' => 'Teks yang akan ditampilkan di bagian atas struk',
                'is_public' => false
            ],
            [
                'key' => 'receipt_footer',
                'value' => 'Terima kasih telah berbelanja di YOUR STUDIO. Sampai jumpa lagi!',
                'type' => 'text',
                'group' => 'receipt',
                'label' => 'Footer Struk',
                'description' => 'Teks yang akan ditampilkan di bagian bawah struk',
                'is_public' => false
            ],
            
            // Kasir Settings
            [
                'key' => 'max_discount_percent',
                'value' => '100',
                'type' => 'number',
                'group' => 'kasir',
                'label' => 'Maksimal Diskon Kasir (%)',
                'description' => 'Diskon terbesar yang boleh diberikan kasir per transaksi, dalam persen dari subtotal. Admin tidak dibatasi. 0 = kasir tidak boleh memberi diskon.',
                'is_public' => false
            ],
            [
                'key' => 'require_cash_shift',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'kasir',
                'label' => 'Wajib Buka Shift',
                'description' => 'Halaman Kasir terkunci sampai shift dibuka (mengisi modal awal). Berlaku untuk semua peran. Saat offline, shift tetap bisa dibuka dan dikirim otomatis ketika internet kembali.',
                'is_public' => false
            ],
            [
                'key' => 'allow_sell_without_stock',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'kasir',
                'label' => 'Boleh Jual Melebihi Stok',
                'description' => 'Kasir tetap bisa menjual barang yang stok tercatatnya habis atau kurang (barang ada di rak tapi data stok belum diperbarui). Transaksinya ditandai "Perlu dicek" agar admin membetulkan stok.',
                'is_public' => false
            ],

            // Inventory Settings
            [
                'key' => 'low_stock_threshold',
                'value' => '10',
                'type' => 'number',
                'group' => 'inventory',
                'label' => 'Batas Stok Minimum',
                'description' => 'Jumlah minimal stok sebelum notifikasi stok menipis',
                'is_public' => false
            ],
            [
                'key' => 'enable_low_stock_notification',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'notification',
                'label' => 'Notifikasi Stok Menipis',
                'description' => 'Aktifkan notifikasi ketika stok mendekati batas minimum',
                'is_public' => false
            ],
            
            // Printer Settings
            [
                'key' => 'printer_name',
                'value' => 'POS-58',
                'type' => 'text',
                'group' => 'printer',
                'label' => 'Nama Printer',
                'description' => 'Nama printer yang digunakan untuk mencetak struk',
                'is_public' => false
            ],
            [
                'key' => 'auto_print_receipt',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'printer',
                'label' => 'Cetak Struk Otomatis',
                'description' => 'Otomatis mencetak struk setelah transaksi selesai',
                'is_public' => false
            ]
        ];

        $settings = array_merge($settings, \App\Support\InvoiceSettings::rows());

        // Some rows are also added by migrations; keep those instead of failing on the unique key
        foreach ($settings as $setting) {
            \App\Models\SystemSetting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
