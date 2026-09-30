<?php

use App\Models\Barcode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The item seeder gave every item a CODE128 sample code (1000000001, ...), so on installs made
 * from it labels print CODE128 and "Buat Barcode untuk Semua" skips those items. Give every item
 * without an EAN-13 a new in-store EAN-13 ("20..."), which labels print first. Existing codes
 * are kept, so labels already stuck on products still scan at the kasir.
 */
return new class extends Migration
{
    public function up(): void
    {
        $createdBy = DB::table('users')->where('role', 'superadmin')->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');
        if (!$createdBy) {
            return; // fresh database: no items yet either
        }

        $itemIds = DB::table('items')
            ->whereNotExists(fn ($q) => $q->from('barcodes')
                ->whereColumn('barcodes.item_id', 'items.id')
                ->where('barcodes.barcode_type', 'EAN13'))
            ->pluck('id');

        foreach ($itemIds as $itemId) {
            DB::table('barcodes')->insert([
                'item_id' => $itemId,
                'barcode_type' => 'EAN13',
                'barcode_value' => Barcode::generateValue($itemId),
                'is_active' => true,
                'is_printed' => false,
                'created_by' => $createdBy,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Can't tell these codes apart from ones made with the Barcode page; nothing to undo safely.
    }
};
