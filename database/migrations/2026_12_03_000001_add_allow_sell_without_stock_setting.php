<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * allow_sell_without_stock: let the kasir sell an item whose recorded stock is 0 or too low
 * (the goods are on the shelf but the stock data is behind). Such sales are marked "Perlu dicek".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('system_settings')->where('key', 'allow_sell_without_stock')->exists()) {
            DB::table('system_settings')->insert([
                'key' => 'allow_sell_without_stock',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'kasir',
                'label' => 'Boleh Jual Melebihi Stok',
                'description' => 'Kasir tetap bisa menjual barang yang stok tercatatnya habis atau kurang (barang ada di rak tapi data stok belum diperbarui). Transaksinya ditandai "Perlu dicek" agar admin membetulkan stok.',
                'is_public' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('system_settings')->where('key', 'allow_sell_without_stock')->delete();
    }
};
