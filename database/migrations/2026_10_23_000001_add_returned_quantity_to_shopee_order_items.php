<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Shopee export has a "Returned quantity" per line. A line now takes (quantity - returned) off the
 * online stock, so instead of a yes/no flag each line remembers how many it has taken off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopee_order_items', function (Blueprint $table) {
            $table->integer('returned_quantity')->default(0)->after('quantity');
            // How many of this line are taken off the online stock right now
            $table->integer('deducted_quantity')->default(0)->after('price');
        });

        DB::table('shopee_order_items')->where('stock_deducted', true)->update(['deducted_quantity' => DB::raw('quantity')]);

        Schema::table('shopee_order_items', function (Blueprint $table) {
            $table->dropColumn('stock_deducted');
        });
    }

    public function down(): void
    {
        Schema::table('shopee_order_items', function (Blueprint $table) {
            $table->boolean('stock_deducted')->default(false)->after('price');
        });

        DB::table('shopee_order_items')->where('deducted_quantity', '>', 0)->update(['stock_deducted' => true]);

        Schema::table('shopee_order_items', function (Blueprint $table) {
            $table->dropColumn(['returned_quantity', 'deducted_quantity']);
        });
    }
};
