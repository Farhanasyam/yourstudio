<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * reports.type was an enum of the original report types; a plain string lets new types
     * (yearly_sales) in without another migration each time. Valid values are checked in the
     * controller against Report::getTypes().
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE reports MODIFY type VARCHAR(50) NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('reports')->where('type', 'yearly_sales')->delete();
            DB::statement("ALTER TABLE reports MODIFY type ENUM('daily_sales', 'monthly_sales', 'stock_report', 'low_stock', 'item_trends', 'cashier_performance', 'sales_by_category', 'profit_analysis') NOT NULL");
        }
    }
};
