<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - customer_name: optional, typed at the kasir, printed on receipt and invoice.
 * - cancelled_*: who cancelled a sale, when and why (stock is returned when cancelling).
 * - max_discount_percent setting: cap on the discount a kasir may give.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('customer_name', 100)->nullable()->after('cashier_id');
            $table->timestamp('cancelled_at')->nullable()->after('needs_review');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable()->after('cancelled_by');
        });

        if (!DB::table('system_settings')->where('key', 'max_discount_percent')->exists()) {
            DB::table('system_settings')->insert([
                'key' => 'max_discount_percent',
                'value' => '100',
                'type' => 'number',
                'group' => 'kasir',
                'label' => 'Maksimal Diskon Kasir (%)',
                'description' => 'Diskon terbesar yang boleh diberikan kasir per transaksi, dalam persen dari subtotal. Admin tidak dibatasi. 0 = kasir tidak boleh memberi diskon.',
                'is_public' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['customer_name', 'cancelled_at', 'cancel_reason']);
        });

        DB::table('system_settings')->where('key', 'max_discount_percent')->delete();
    }
};
