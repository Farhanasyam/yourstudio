<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shift kasir: opening cash when a cashier starts, counted cash when they close,
 * and the difference against what the sales in the shift say should be in the drawer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->dateTime('opened_at');
            $table->decimal('opening_cash', 15, 2)->default(0);
            $table->text('opening_note')->nullable();
            // Filled when the shift is closed, frozen from then on
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('transaction_count')->nullable();
            $table->decimal('cash_sales', 15, 2)->nullable();
            $table->decimal('non_cash_sales', 15, 2)->nullable();
            $table->decimal('unpaid_sales', 15, 2)->nullable();
            $table->decimal('expected_cash', 15, 2)->nullable();
            $table->decimal('counted_cash', 15, 2)->nullable();
            $table->decimal('cash_difference', 15, 2)->nullable();
            $table->text('closing_note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('opened_at');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->after('cashier_id')->constrained('cash_shifts')->nullOnDelete();
        });

        if (!DB::table('system_settings')->where('key', 'require_cash_shift')->exists()) {
            DB::table('system_settings')->insert([
                'key' => 'require_cash_shift',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'kasir',
                'label' => 'Wajib Buka Shift',
                'description' => 'Kasir harus membuka shift (mengisi modal awal) sebelum bisa menyimpan transaksi. Transaksi offline tetap diterima.',
                'is_public' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
        });
        Schema::dropIfExists('cash_shifts');
        DB::table('system_settings')->where('key', 'require_cash_shift')->delete();
    }
};
