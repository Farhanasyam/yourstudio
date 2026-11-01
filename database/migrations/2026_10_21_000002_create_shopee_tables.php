<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shopee orders, pulled from the Shopee Open Platform API or imported from the
 * "Pesanan Saya" export. Each matched order line takes its quantity off the online stock once.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The connected shop and its tokens (a single row)
        Schema::create('shopee_connections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->text('access_token'); // encrypted
            $table->text('refresh_token'); // encrypted
            $table->timestamp('access_token_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('shopee_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_sn', 50)->unique();
            $table->string('status', 30);
            $table->timestamp('ordered_at')->nullable();
            $table->string('buyer_username')->nullable();
            $table->decimal('total_amount', 14, 2)->nullable();
            $table->string('source', 10); // api, import
            $table->timestamps();

            $table->index('ordered_at');
            $table->index('status');
        });

        Schema::create('shopee_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopee_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 100)->nullable();
            $table->string('product_name');
            $table->string('variation_name')->nullable();
            $table->integer('quantity');
            $table->decimal('price', 14, 2)->default(0);
            // True while this line's quantity is taken off the online stock
            $table->boolean('stock_deducted')->default(false);
            $table->timestamps();

            $table->index('sku');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopee_order_items');
        Schema::dropIfExists('shopee_orders');
        Schema::dropIfExists('shopee_connections');
    }
};
