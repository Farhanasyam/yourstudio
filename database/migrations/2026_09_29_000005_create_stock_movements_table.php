<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kartu stok: one row for every change of an item's stock_quantity (see Item::booted()).
 * Existing items start with an "opening balance" row holding the stock they have today,
 * so every card adds up from the first row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->integer('quantity'); // signed: + in, - out
            $table->integer('stock_before');
            $table->integer('stock_after');
            // What caused it (Transaction, StockIn, StockAdjustment); the code is kept because the source may be deleted later
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_code', 50)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'id']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('created_at');
            $table->index('type');
        });

        $now = now();
        DB::table('items')->where('stock_quantity', '!=', 0)->orderBy('id')
            ->select('id', 'stock_quantity')
            ->chunk(500, function ($items) use ($now) {
                DB::table('stock_movements')->insert($items->map(fn ($item) => [
                    'item_id' => $item->id,
                    'type' => 'opening',
                    'quantity' => $item->stock_quantity,
                    'stock_before' => 0,
                    'stock_after' => $item->stock_quantity,
                    'note' => 'Saldo awal saat kartu stok mulai dipakai',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
