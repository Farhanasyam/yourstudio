<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * cash_shifts.client_uuid: a shift opened in the browser is recorded once, however often it is sent.
 * require_cash_shift is turned on, now that a shift can be opened without a connection too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('id');
        });

        $this->setting('1', 'Halaman Kasir terkunci sampai shift dibuka (mengisi modal awal). Berlaku untuk semua peran. Saat offline, shift tetap bisa dibuka dan dikirim otomatis ketika internet kembali.');
    }

    public function down(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn('client_uuid');
        });

        $this->setting('0', 'Kasir harus membuka shift (mengisi modal awal) sebelum bisa menyimpan transaksi. Transaksi offline tetap diterima.');
    }

    private function setting(string $value, string $description): void
    {
        DB::table('system_settings')->where('key', 'require_cash_shift')
            ->update(['value' => $value, 'description' => $description, 'updated_at' => now()]);
        Cache::forget('setting.require_cash_shift');
    }
};
