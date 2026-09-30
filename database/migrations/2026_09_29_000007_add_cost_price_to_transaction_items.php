<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * transaction_items.cost_price: the item's purchase price (HPP) at the moment it was sold,
 * so the profit report doesn't change when the purchase price changes later.
 * Past sales get today's purchase price, the closest value still known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->decimal('cost_price', 15, 2)->nullable()->after('unit_price');
        });

        DB::table('transaction_items')
            ->join('items', 'items.id', '=', 'transaction_items.item_id')
            ->whereNull('transaction_items.cost_price')
            ->update(['transaction_items.cost_price' => DB::raw('items.purchase_price')]);
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
