<?php

use App\Support\InvoiceSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Editable invoice texts (Pengaturan Invoice, Super Admin only).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (InvoiceSettings::rows() as $row) {
            if (!DB::table('system_settings')->where('key', $row['key'])->exists()) {
                DB::table('system_settings')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('system_settings')->whereIn('key', InvoiceSettings::keys())->delete();
    }
};
