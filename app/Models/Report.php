<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'parameters',
        'data',
        'generated_by',
        'generated_at',
    ];

    protected $casts = [
        'parameters' => 'array',
        'data' => 'array',
        'generated_at' => 'datetime:Asia/Jakarta',
    ];

    /**
     * Report types
     */
    const TYPE_DAILY_SALES = 'daily_sales';
    const TYPE_MONTHLY_SALES = 'monthly_sales';
    const TYPE_YEARLY_SALES = 'yearly_sales';
    const TYPE_STOCK_REPORT = 'stock_report';
    const TYPE_LOW_STOCK = 'low_stock';
    const TYPE_ITEM_TRENDS = 'item_trends';
    const TYPE_CASHIER_PERFORMANCE = 'cashier_performance';
    const TYPE_SALES_BY_CATEGORY = 'sales_by_category';
    const TYPE_PROFIT_ANALYSIS = 'profit_analysis';

    /**
     * Get all report types
     */
    public static function getTypes()
    {
        return [
            self::TYPE_DAILY_SALES => 'Laporan Penjualan Harian',
            self::TYPE_MONTHLY_SALES => 'Laporan Penjualan Bulanan',
            self::TYPE_YEARLY_SALES => 'Laporan Penjualan Tahunan',
            self::TYPE_PROFIT_ANALYSIS => 'Laporan Laba Kotor',
            self::TYPE_ITEM_TRENDS => 'Laporan Barang Terlaris',
            self::TYPE_SALES_BY_CATEGORY => 'Laporan Penjualan per Kategori',
            self::TYPE_CASHIER_PERFORMANCE => 'Laporan Performa Kasir',
            self::TYPE_STOCK_REPORT => 'Laporan Stok Barang',
            self::TYPE_LOW_STOCK => 'Laporan Stok Menipis',
        ];
    }

    /**
     * Sales reports for one period: a day, a month or a year
     */
    public static function periodTypes(): array
    {
        return [self::TYPE_DAILY_SALES, self::TYPE_MONTHLY_SALES, self::TYPE_YEARLY_SALES];
    }

    /**
     * Types that need a start and end date picked by hand
     */
    public static function rangeTypes(): array
    {
        return [self::TYPE_ITEM_TRENDS, self::TYPE_CASHIER_PERFORMANCE, self::TYPE_SALES_BY_CATEGORY, self::TYPE_PROFIT_ANALYSIS];
    }

    public function typeLabel(): string
    {
        return self::getTypes()[$this->type] ?? ucwords(str_replace('_', ' ', $this->type));
    }

    /**
     * Columns of the report's detail table: key => [label, format, summed in the total row].
     * Formats: text, money, number, percent, day.
     */
    public static function columnsFor(string $type): array
    {
        $sales = [
            'transaction_count' => ['Transaksi', 'number', true],
            'items_sold' => ['Item Terjual', 'number', true],
            'gross_sales' => ['Penjualan Kotor', 'money', true],
            'discount' => ['Diskon', 'money', true],
            'net_sales' => ['Penjualan Bersih', 'money', true],
            'total_cost' => ['HPP', 'money', true],
            'gross_profit' => ['Laba Kotor', 'money', true],
        ];

        return match ($type) {
            self::TYPE_DAILY_SALES => [
                'time' => ['Jam', 'text', false],
                'transaction_code' => ['No. Transaksi', 'text', false],
                'cashier_name' => ['Kasir', 'text', false],
                'payment_method' => ['Pembayaran', 'text', false],
            ] + array_diff_key($sales, ['transaction_count' => 0]),
            self::TYPE_MONTHLY_SALES => ['date' => ['Tanggal', 'day', false]] + $sales,
            self::TYPE_YEARLY_SALES => ['month_label' => ['Bulan', 'text', false]] + $sales,
            self::TYPE_STOCK_REPORT => [
                'sku' => ['SKU', 'text', false],
                'name' => ['Nama Barang', 'text', false],
                'category_name' => ['Kategori', 'text', false],
                'stock_quantity' => ['Stok', 'number', true],
                'minimum_stock' => ['Min.', 'number', false],
                'unit' => ['Satuan', 'text', false],
                'purchase_price' => ['Harga Beli', 'money', false],
                'selling_price' => ['Harga Jual', 'money', false],
                'stock_value' => ['Nilai Stok', 'money', true],
                'is_low_stock' => ['Menipis', 'text', false],
            ],
            self::TYPE_LOW_STOCK => [
                'sku' => ['SKU', 'text', false],
                'name' => ['Nama Barang', 'text', false],
                'category_name' => ['Kategori', 'text', false],
                'supplier_name' => ['Supplier', 'text', false],
                'stock_quantity' => ['Stok', 'number', false],
                'minimum_stock' => ['Min.', 'number', false],
                'unit' => ['Satuan', 'text', false],
                'purchase_price' => ['Harga Beli', 'money', false],
            ],
            self::TYPE_ITEM_TRENDS => [
                'item_sku' => ['SKU', 'text', false],
                'item_name' => ['Nama Barang', 'text', false],
                'category_name' => ['Kategori', 'text', false],
                'total_sold' => ['Terjual', 'number', true],
                'transaction_count' => ['Transaksi', 'number', false],
                'average_price' => ['Harga Rata-rata', 'money', false],
                'total_revenue' => ['Pendapatan', 'money', true],
            ],
            self::TYPE_CASHIER_PERFORMANCE => [
                'cashier_name' => ['Kasir', 'text', false],
                'cashier_email' => ['Email', 'text', false],
                'transaction_count' => ['Transaksi', 'number', true],
                'average_transaction' => ['Rata-rata / Transaksi', 'money', false],
                'total_sales' => ['Total Penjualan', 'money', true],
            ],
            self::TYPE_SALES_BY_CATEGORY => [
                'category_code' => ['Kode', 'text', false],
                'category_name' => ['Kategori', 'text', false],
                'total_quantity' => ['Terjual', 'number', true],
                'transaction_count' => ['Transaksi', 'number', false],
                'average_revenue_per_transaction' => ['Rata-rata / Transaksi', 'money', false],
                'total_revenue' => ['Pendapatan', 'money', true],
            ],
            self::TYPE_PROFIT_ANALYSIS => [
                'item_sku' => ['SKU', 'text', false],
                'item_name' => ['Nama Barang', 'text', false],
                'category_name' => ['Kategori', 'text', false],
                'total_sold' => ['Terjual', 'number', true],
                'gross_sales' => ['Penjualan Kotor', 'money', true],
                'discount' => ['Diskon', 'money', true],
                'net_sales' => ['Penjualan Bersih', 'money', true],
                'total_cost' => ['HPP', 'money', true],
                'gross_profit' => ['Laba Kotor', 'money', true],
                'profit_margin' => ['Margin', 'percent', false],
            ],
            default => [],
        };
    }

    /**
     * Labels and formats of summary values, shared by all report types
     */
    public static function summaryLabels(): array
    {
        return [
            'transaction_count' => ['Jumlah Transaksi', 'number'],
            'total_transactions' => ['Jumlah Transaksi', 'number'],
            'items_sold' => ['Item Terjual', 'number'],
            'gross_sales' => ['Penjualan Kotor', 'money'],
            'sales_discount' => ['Total Diskon', 'money'],
            'discount' => ['Total Diskon', 'money'],
            'net_sales' => ['Penjualan Bersih', 'money'],
            'total_cost' => ['HPP (Modal)', 'money'],
            'gross_profit' => ['Laba Kotor', 'money'],
            'profit_margin' => ['Margin Laba', 'percent'],
            'average_transaction' => ['Rata-rata / Transaksi', 'money'],
            'cancelled_count' => ['Transaksi Dibatalkan', 'number'],
            'total_sales' => ['Total Penjualan', 'money'],
            'total_subtotal' => ['Subtotal', 'money'],
            'average_daily_sales' => ['Rata-rata Harian', 'money'],
            'average_monthly_sales' => ['Rata-rata Bulanan', 'money'],
            'total_items' => ['Jumlah Barang', 'number'],
            'total_stock_value' => ['Nilai Stok', 'money'],
            'low_stock_items' => ['Stok Menipis', 'number'],
            'out_of_stock_items' => ['Stok Habis', 'number'],
            'categories_count' => ['Jumlah Kategori', 'number'],
            'total_low_stock_items' => ['Barang Stok Menipis', 'number'],
            'critical_stock_items' => ['Stok Kritis', 'number'],
            'total_items_sold' => ['Jenis Barang Terjual', 'number'],
            'total_quantity_sold' => ['Jumlah Terjual', 'number'],
            'total_revenue' => ['Total Pendapatan', 'money'],
            'total_cashiers' => ['Jumlah Kasir', 'number'],
            'total_categories' => ['Jumlah Kategori', 'number'],
            'items_missing_purchase_price' => ['Barang Tanpa Harga Beli', 'number'],
        ];
    }

    /**
     * Relationship to user who generated the report
     */
    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * Scope for recent reports
     */
    public function scopeRecent($query, $days = 30)
    {
        return $query->where('generated_at', '>=', now()->subDays($days));
    }

    /**
     * Scope for specific type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Check if report is expired (older than 24 hours)
     */
    public function isExpired()
    {
        return $this->generated_at->diffInHours(now()) > 24;
    }

}
