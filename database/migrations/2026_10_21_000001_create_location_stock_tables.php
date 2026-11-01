<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock per place. The shop floor (offline, sold by the kasir) stays in items.stock_quantity;
 * these tables hold the gudang atas and the online (Shopee) stock, their history,
 * and the transfers between all three.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('location', 20); // gudang_atas, online
            $table->integer('quantity')->default(0);
            $table->timestamps();

            $table->unique(['item_id', 'location']);
            $table->index('location');
        });

        // Kartu stok of gudang atas and online, like stock_movements is for the shop floor
        Schema::create('location_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('location', 20);
            $table->string('type', 30);
            $table->integer('quantity'); // signed: + in, - out
            $table->integer('stock_before');
            $table->integer('stock_after');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_code', 50)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'location', 'id']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('created_at');
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code', 50)->unique();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('from_location', 20);
            $table->string('to_location', 20);
            $table->integer('quantity');
            $table->date('transfer_date');
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index('transfer_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('location_stock_movements');
        Schema::dropIfExists('item_stocks');
    }
};
