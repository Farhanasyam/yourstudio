<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an item's Shopee price is worked out: the costs on top of the harga modal and Shopee's fees.
 * The harga modal is items.purchase_price; the rest (harga bersih, admin, ...) is computed, see ItemShopeePrice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_shopee_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('profit', 12, 2)->default(0);
            $table->decimal('service_fee', 12, 2)->default(0); // biaya layanan (Rp per pesanan)
            $table->decimal('packaging_cost', 12, 2)->default(0);
            $table->decimal('service_rate', 5, 2)->default(10.5); // layanan (%)
            $table->decimal('category_rate', 5, 2)->default(0); // komisi kategori (%)
            $table->decimal('price', 12, 2)->default(0); // harga di Shopee, sudah dibulatkan
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_shopee_prices');
    }
};
