<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sales are stored in transactions / transaction_items; sales and sale_details were never written.
 * Drop them, but only when empty so no data can be lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasRows = (Schema::hasTable('sale_details') && DB::table('sale_details')->exists())
            || (Schema::hasTable('sales') && DB::table('sales')->exists());
        if ($hasRows) {
            return;
        }

        Schema::dropIfExists('sale_details');
        Schema::dropIfExists('sales');
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales')) {
            Schema::create('sales', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_code', 50)->unique();
                $table->foreignId('user_id')->constrained()->onDelete('cascade');
                $table->date('transaction_date');
                $table->decimal('subtotal', 15, 2);
                $table->decimal('tax', 15, 2)->default(0);
                $table->decimal('discount', 15, 2)->default(0);
                $table->decimal('total_amount', 15, 2);
                $table->decimal('paid_amount', 15, 2);
                $table->decimal('change_amount', 15, 2)->default(0);
                $table->enum('payment_method', ['cash', 'debit', 'credit', 'transfer'])->default('cash');
                $table->text('notes')->nullable();
                $table->enum('status', ['completed', 'refunded', 'cancelled'])->default('completed');
                $table->timestamps();

                $table->index('transaction_code');
                $table->index('transaction_date');
                $table->index('user_id');
            });
        }
        if (!Schema::hasTable('sale_details')) {
            Schema::create('sale_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sale_id')->constrained()->onDelete('cascade');
                $table->foreignId('item_id')->constrained()->onDelete('cascade');
                $table->integer('quantity');
                $table->decimal('selling_price', 12, 2);
                $table->decimal('subtotal', 15, 2);
                $table->timestamps();
            });
        }
    }
};
