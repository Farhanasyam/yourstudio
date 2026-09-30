<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Items added through Stock In never got a supplier, so Items > filter Supplier missed them.
 * Give items without a supplier the supplier of their latest Stock In. Stock In now does this itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        $latest = DB::table('stock_in_details')
            ->join('stock_ins', 'stock_ins.id', '=', 'stock_in_details.stock_in_id')
            ->join('items', 'items.id', '=', 'stock_in_details.item_id')
            ->whereNull('items.supplier_id')
            ->orderBy('stock_ins.transaction_date')
            ->orderBy('stock_ins.id')
            ->get(['stock_in_details.item_id', 'stock_ins.supplier_id'])
            ->pluck('supplier_id', 'item_id'); // later rows overwrite earlier ones: latest wins

        foreach ($latest as $itemId => $supplierId) {
            DB::table('items')->where('id', $itemId)->whereNull('supplier_id')->update(['supplier_id' => $supplierId]);
        }
    }

    public function down(): void
    {
        // Can't tell filled suppliers apart from ones set by hand; nothing to undo safely.
    }
};
