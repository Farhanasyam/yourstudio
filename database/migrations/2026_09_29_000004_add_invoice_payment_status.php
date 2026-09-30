<?php

use App\Support\InvoiceSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - transactions.payment_status: what the invoice says, LUNAS (paid) or BELUM LUNAS (unpaid).
 *   Set from the invoice page; kasir sales start as paid.
 * - Invoice settings added since the first invoice migration (e.g. invoice_payment_title).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'unpaid'])->default('paid')->after('status');
        });

        foreach (InvoiceSettings::rows() as $row) {
            if (!DB::table('system_settings')->where('key', $row['key'])->exists()) {
                DB::table('system_settings')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('payment_status');
        });

        DB::table('system_settings')->where('key', 'invoice_payment_title')->delete();
    }
};
