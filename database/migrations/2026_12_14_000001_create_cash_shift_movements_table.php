<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash that went in or out of a drawer for a sale of another (closed) shift:
 * a refund (-) when the sale is cancelled, a settlement (+) when its unpaid invoice is paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_shift_movements', function (Blueprint $table) {
            $table->id();
            // Null: no shift was open, so the cash is in no shift's count
            $table->foreignId('shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('transaction_code', 50);
            $table->enum('type', ['refund', 'settlement']);
            $table->decimal('amount', 15, 2);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_shift_movements');
    }
};
