<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\Item;
use App\Models\Category;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ReportController extends Controller
{
    private const PAYMENT_LABELS = ['cash' => 'Tunai', 'card' => 'Kartu Debit/Kredit', 'transfer' => 'Transfer Bank', 'qris' => 'QRIS'];

    public function __construct()
    {
        $this->middleware(['auth', 'superadmin']);
    }

    /**
     * Display the reports dashboard
     */
    public function index()
    {
        $recentReports = Report::with('generatedBy')
            ->recent(7)
            ->orderBy('generated_at', 'desc')
            ->get();

        $reportTypes = Report::getTypes();

        // Get quick statistics
        $stats = [
            'total_reports' => Report::count(),
            'reports_today' => Report::whereDate('generated_at', today())->count(),
            'reports_this_week' => Report::whereBetween('generated_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'reports_this_month' => Report::whereMonth('generated_at', now()->month)->count(),
        ];

        return view('pages.reports.index', compact('recentReports', 'reportTypes', 'stats'));
    }

    /**
     * Show report generation form
     */
    public function create(Request $request)
    {
        $type = $request->get('type', 'daily_sales');
        $reportTypes = Report::getTypes();
        
        return view('pages.reports.create', compact('type', 'reportTypes'));
    }

    /**
     * Generate and store report
     */
    public function store(Request $request)
    {
        $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(Report::getTypes())),
            'name' => 'nullable|string|max:255',
            'period_date' => 'nullable|date',
            'period_month' => 'nullable|date_format:Y-m',
            'period_year' => 'nullable|integer|min:2000|max:2100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ], [
            'type.required' => 'Jenis laporan harus dipilih.',
            'type.in' => 'Jenis laporan tidak valid.',
            'name.max' => 'Nama laporan maksimal 255 karakter.',
            'period_date.date' => 'Tanggal laporan harus berupa tanggal yang valid.',
            'period_month.date_format' => 'Bulan laporan tidak valid.',
            'period_year.*' => 'Tahun laporan tidak valid.',
            'start_date.date' => 'Tanggal mulai harus berupa tanggal yang valid.',
            'end_date.date' => 'Tanggal selesai harus berupa tanggal yang valid.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        $type = $request->type;

        if (in_array($type, Report::rangeTypes()) && (!$request->start_date || !$request->end_date)) {
            return back()->withErrors(['date_range' => 'Tanggal mulai dan selesai diperlukan untuk jenis laporan ini.'])->withInput();
        }

        [$startDate, $endDate] = $this->resolvePeriod($request, $type);

        try {
            // Generate report data
            $data = $this->generateReportData($type, $startDate, $endDate);
            if ($startDate) {
                $data['period']['label'] = $this->periodLabel($startDate, $endDate);
            }

            $name = trim((string) $request->name) !== ''
                ? $request->name
                : Report::getTypes()[$type] . ($startDate ? ' - ' . $data['period']['label'] : ' - ' . now()->locale('id')->translatedFormat('j F Y'));

            // Create report record
            $report = Report::create([
                'name' => $name,
                'type' => $type,
                'parameters' => [
                    'start_date' => $startDate ? $startDate->toDateString() : null,
                    'end_date' => $endDate ? $endDate->toDateString() : null,
                ],
                'data' => $data,
                'generated_by' => Auth::id(),
                'generated_at' => now()->setTimezone('Asia/Jakarta'),
            ]);

            return redirect()->route('reports.show', $report)
                ->with('success', 'Laporan berhasil dibuat!');

        } catch (\Exception $e) {
            \Log::error('Report generation failed: ' . $e->getMessage());
            return back()->withErrors(['error' => 'Terjadi kesalahan saat membuat laporan. Silakan coba lagi.'])->withInput();
        }
    }

    /**
     * Display generated report
     */
    public function show(Report $report)
    {
        $report->load('generatedBy:id,name');
        // Letterhead: store details from System Settings
        $store = SystemSetting::whereIn('key', ['store_name', 'store_address', 'store_phone', 'store_instagram'])
            ->pluck('value', 'key');

        return view('pages.reports.show', compact('report', 'store'));
    }



    /**
     * Delete report
     */
    public function destroy(Report $report)
    {
        try {
            $report->delete();

            return redirect()->route('reports.index')
                ->with('success', 'Laporan berhasil dihapus!');
        } catch (\Exception $e) {
            \Log::error('Report deletion failed: ' . $e->getMessage());
            return redirect()->route('reports.index')
                ->with('error', 'Gagal menghapus laporan. Silakan coba lagi.');
        }
    }

    /**
     * Start and end date of the report. Daily / monthly / yearly reports take one day, month or
     * year (period_date / period_month / period_year, default: the current one); an explicit
     * start_date + end_date still works for them. Stock reports have no period.
     */
    private function resolvePeriod(Request $request, string $type): array
    {
        if ($request->start_date && $request->end_date && !$request->hasAny(['period_date', 'period_month', 'period_year'])) {
            return [Carbon::parse($request->start_date)->startOfDay(), Carbon::parse($request->end_date)->startOfDay()];
        }

        switch ($type) {
            case Report::TYPE_DAILY_SALES:
                $day = $request->period_date ? Carbon::parse($request->period_date) : today();
                return [$day->copy()->startOfDay(), $day->copy()->startOfDay()];
            case Report::TYPE_MONTHLY_SALES:
                $month = $request->period_month ? Carbon::createFromFormat('Y-m-d', $request->period_month . '-01') : today();
                return [$month->copy()->startOfMonth()->startOfDay(), $month->copy()->endOfMonth()->startOfDay()];
            case Report::TYPE_YEARLY_SALES:
                $year = (int) ($request->period_year ?: today()->year);
                return [Carbon::create($year, 1, 1), Carbon::create($year, 12, 31)];
            default:
                return [null, null];
        }
    }

    /**
     * "Rabu, 30 September 2026", "September 2026", "Tahun 2026" or "1 Sep 2026 - 15 Sep 2026"
     */
    private function periodLabel(Carbon $start, Carbon $end): string
    {
        $start = $start->copy()->locale('id');
        $end = $end->copy()->locale('id');

        if ($start->isSameDay($end)) {
            return $start->translatedFormat('l, j F Y');
        }
        if ($start->isSameDay($start->copy()->startOfMonth()) && $end->isSameDay($start->copy()->endOfMonth())) {
            return $start->translatedFormat('F Y');
        }
        if ($start->isSameDay($start->copy()->startOfYear()) && $end->isSameDay($start->copy()->endOfYear())) {
            return 'Tahun ' . $start->year;
        }
        return $start->translatedFormat('j M Y') . ' - ' . $end->translatedFormat('j M Y');
    }

    /**
     * Generate report data based on type
     */
    private function generateReportData($type, $startDate, $endDate)
    {
        try {
            switch ($type) {
                case Report::TYPE_DAILY_SALES:
                case Report::TYPE_MONTHLY_SALES:
                case Report::TYPE_YEARLY_SALES:
                    return $this->generateSalesReport($type, $startDate, $endDate);
                
                case Report::TYPE_STOCK_REPORT:
                    return $this->generateStockReport();
                
                case Report::TYPE_LOW_STOCK:
                    return $this->generateLowStockReport();
                
                case Report::TYPE_ITEM_TRENDS:
                    return $this->generateItemTrendsReport($startDate, $endDate);
                
                case Report::TYPE_CASHIER_PERFORMANCE:
                    return $this->generateCashierPerformanceReport($startDate, $endDate);
                
                case Report::TYPE_SALES_BY_CATEGORY:
                    return $this->generateSalesByCategoryReport($startDate, $endDate);
                
                case Report::TYPE_PROFIT_ANALYSIS:
                    return $this->generateProfitAnalysisReport($startDate, $endDate);
                
                default:
                    return [
                        'type' => $type,
                        'summary' => ['error' => 'Jenis laporan tidak valid'],
                        'data' => []
                    ];
            }
        } catch (\Exception $e) {
            \Log::error('Error generating report: ' . $e->getMessage());
            return [
                'type' => $type,
                'summary' => ['error' => 'Terjadi kesalahan saat membuat laporan: ' . $e->getMessage()],
                'data' => []
            ];
        }
    }

    /**
     * Sales of one period, from completed transactions only. Net sales are after the transaction
     * discount; gross profit is net sales minus the cost of goods (purchase price when sold).
     * Detail rows: each transaction (daily), each day (monthly) or each month (yearly).
     */
    private function generateSalesReport(string $type, Carbon $startDate, Carbon $endDate): array
    {
        $range = [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()];
        $completedInPeriod = fn ($query) => $query
            ->where('transactions.status', 'completed')
            ->whereBetween('transactions.transaction_date', $range);
        // Sales from before cost_price was recorded fall back to the item's current purchase price
        $unitCost = 'COALESCE(transaction_items.cost_price, items.purchase_price, 0)';

        // Items sold and cost of goods per transaction
        $lines = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('items', 'items.id', '=', 'transaction_items.item_id')
            ->tap($completedInPeriod)
            ->groupBy('transaction_items.transaction_id')
            ->select(
                'transaction_items.transaction_id',
                DB::raw('SUM(transaction_items.quantity) as quantity'),
                DB::raw("SUM(transaction_items.quantity * {$unitCost}) as cost")
            )
            ->get()
            ->keyBy('transaction_id');

        $singleDay = $startDate->isSameDay($endDate);
        $transactions = Transaction::query()
            ->with('cashier:id,name')
            ->tap($completedInPeriod)
            ->orderBy('transaction_date')
            ->get(['id', 'transaction_code', 'cashier_id', 'transaction_date', 'subtotal', 'discount_amount', 'total_amount', 'payment_method'])
            ->map(function ($t) use ($lines, $singleDay) {
                $line = $lines->get($t->id);
                $gross = (float) ($t->subtotal ?? $t->total_amount);
                $discount = (float) $t->discount_amount;
                $cost = $line ? (float) $line->cost : 0;
                return [
                    'day' => $t->transaction_date->format('Y-m-d'),
                    'month' => $t->transaction_date->format('Y-m'),
                    'hour' => $t->transaction_date->format('H'),
                    'time' => $t->transaction_date->format($singleDay ? 'H:i' : 'd/m/Y H:i'),
                    'transaction_code' => $t->transaction_code,
                    'cashier_name' => $t->cashier->name ?? '-',
                    'payment_method' => self::PAYMENT_LABELS[$t->payment_method] ?? strtoupper((string) $t->payment_method),
                    'transaction_count' => 1,
                    'items_sold' => $line ? (int) $line->quantity : 0,
                    'gross_sales' => $gross,
                    'discount' => $discount,
                    'net_sales' => $gross - $discount,
                    'total_cost' => $cost,
                    'gross_profit' => $gross - $discount - $cost,
                ];
            });

        $totals = fn ($rows) => [
            'transaction_count' => $rows->count(),
            'items_sold' => (int) $rows->sum('items_sold'),
            'gross_sales' => round($rows->sum('gross_sales'), 2),
            'discount' => round($rows->sum('discount'), 2),
            'net_sales' => round($rows->sum('net_sales'), 2),
            'total_cost' => round($rows->sum('total_cost'), 2),
            'gross_profit' => round($rows->sum('gross_profit'), 2),
        ];

        $highlights = [];
        if ($type === Report::TYPE_MONTHLY_SALES) {
            // Every day of the period, days without sales included
            $byDay = $transactions->groupBy('day');
            $rows = collect(CarbonPeriod::create($startDate, $endDate))
                ->map(fn ($day) => ['date' => $day->format('Y-m-d')] + $totals($byDay->get($day->format('Y-m-d'), collect())));
            $active = $rows->where('transaction_count', '>', 0);
            if ($best = $active->sortByDesc('net_sales')->first()) {
                $highlights[] = ['label' => 'Hari Penjualan Tertinggi', 'value' => Carbon::parse($best['date'])->locale('id')->translatedFormat('l, j F Y'), 'amount' => $best['net_sales']];
            }
            $highlights[] = ['label' => 'Rata-rata per Hari Berjualan', 'value' => $active->count() . ' hari berjualan', 'amount' => $active->count() ? round($active->sum('net_sales') / $active->count(), 2) : 0];
        } elseif ($type === Report::TYPE_YEARLY_SALES) {
            // Every month of the period
            $byMonth = $transactions->groupBy('month');
            $rows = collect(CarbonPeriod::create($startDate->copy()->startOfMonth(), '1 month', $endDate))
                ->map(fn ($month) => [
                    'month' => $month->format('Y-m'),
                    'month_label' => $month->copy()->locale('id')->translatedFormat('F Y'),
                ] + $totals($byMonth->get($month->format('Y-m'), collect())));
            $active = $rows->where('transaction_count', '>', 0);
            if ($best = $active->sortByDesc('net_sales')->first()) {
                $highlights[] = ['label' => 'Bulan Penjualan Tertinggi', 'value' => $best['month_label'], 'amount' => $best['net_sales']];
            }
            $highlights[] = ['label' => 'Rata-rata per Bulan Berjualan', 'value' => $active->count() . ' bulan berjualan', 'amount' => $active->count() ? round($active->sum('net_sales') / $active->count(), 2) : 0];
        } else {
            $rows = $transactions->map(fn ($row) => array_diff_key($row, array_flip(['day', 'month', 'hour', 'transaction_count'])));
            if ($busiest = $transactions->groupBy('hour')->sortByDesc(fn ($hour) => $hour->count())->keys()->first()) {
                $highlights[] = ['label' => 'Jam Tersibuk', 'value' => $busiest . ':00 - ' . $busiest . ':59 WIB', 'amount' => null];
            }
            if ($largest = $transactions->sortByDesc('net_sales')->first()) {
                $highlights[] = ['label' => 'Transaksi Terbesar', 'value' => $largest['transaction_code'], 'amount' => $largest['net_sales']];
            }
        }

        $summary = $totals($transactions);
        $summary['profit_margin'] = $summary['net_sales'] > 0 ? round($summary['gross_profit'] / $summary['net_sales'] * 100, 2) : 0;
        $summary['average_transaction'] = $summary['transaction_count'] ? round($summary['net_sales'] / $summary['transaction_count'], 2) : 0;
        $summary['cancelled_count'] = Transaction::where('status', 'cancelled')->whereBetween('transaction_date', $range)->count();

        $payments = $transactions->groupBy('payment_method')
            ->map(fn ($group, $method) => [
                'method' => $method,
                'transaction_count' => $group->count(),
                'net_sales' => round($group->sum('net_sales'), 2),
            ])
            ->sortByDesc('net_sales')
            ->values();

        $topItems = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('items', 'items.id', '=', 'transaction_items.item_id')
            ->tap($completedInPeriod)
            ->groupBy('transaction_items.item_id')
            ->select(
                DB::raw('COALESCE(MAX(transaction_items.item_name), MAX(items.name)) as item_name'),
                DB::raw('COALESCE(MAX(transaction_items.item_sku), MAX(items.sku)) as item_sku'),
                DB::raw('SUM(transaction_items.quantity) as quantity'),
                DB::raw('SUM(transaction_items.subtotal) as revenue')
            )
            ->orderByDesc('quantity')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'item_name' => $row->item_name ?? 'Barang Terhapus',
                'item_sku' => $row->item_sku ?? '-',
                'quantity' => (int) $row->quantity,
                'revenue' => round((float) $row->revenue, 2),
            ]);

        return [
            'type' => $type,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'highlights' => $highlights,
            'payments' => $payments,
            'top_items' => $topItems,
            'data' => $rows->values(),
        ];
    }

    /**
     * Generate stock report
     */
    private function generateStockReport()
    {
        $items = Item::with(['category', 'supplier'])
            ->select([
                'id', 'name', 'description', 'sku', 'category_id', 'supplier_id',
                'purchase_price', 'selling_price', 'stock_quantity', 'minimum_stock', 'unit', 'is_active'
            ])
            ->orderBy('stock_quantity', 'desc')
            ->get()
            ->map(function($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'sku' => $item->sku,
                    'category_name' => $item->category ? $item->category->name : 'Tidak Ada Kategori',
                    'supplier_name' => $item->supplier ? $item->supplier->name : 'Tidak Ada Supplier',
                    'purchase_price' => $item->purchase_price,
                    'selling_price' => $item->selling_price,
                    'stock_quantity' => $item->stock_quantity,
                    'minimum_stock' => $item->minimum_stock,
                    'unit' => $item->unit,
                    'is_active' => $item->is_active ? 'Aktif' : 'Tidak Aktif',
                    'stock_value' => $item->stock_quantity * $item->purchase_price,
                    'is_low_stock' => $item->stock_quantity <= $item->minimum_stock ? 'Ya' : 'Tidak',
                ];
            });

        $summary = [
            'total_items' => $items->count(),
            'total_stock_value' => $items->sum('stock_value'),
            'low_stock_items' => $items->where('is_low_stock', 'Ya')->count(),
            'out_of_stock_items' => $items->where('stock_quantity', 0)->count(),
            'categories_count' => $items->groupBy('category_name')->count(),
        ];

        return [
            'type' => 'stock_report',
            'summary' => $summary,
            'data' => $items,
        ];
    }

    /**
     * Generate low stock report
     */
    private function generateLowStockReport()
    {
        $lowStockItems = Item::with(['category', 'supplier'])
            ->select([
                'id', 'name', 'description', 'sku', 'category_id', 'supplier_id',
                'purchase_price', 'selling_price', 'stock_quantity', 'minimum_stock', 'unit', 'is_active'
            ])
            ->get()
            ->filter(function($item) {
                return $item->stock_quantity <= $item->minimum_stock;
            })
            ->sortBy('stock_quantity')
            ->map(function($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'sku' => $item->sku,
                    'category_name' => $item->category ? $item->category->name : 'Tidak Ada Kategori',
                    'supplier_name' => $item->supplier ? $item->supplier->name : 'Tidak Ada Supplier',
                    'purchase_price' => $item->purchase_price,
                    'selling_price' => $item->selling_price,
                    'stock_quantity' => $item->stock_quantity,
                    'minimum_stock' => $item->minimum_stock,
                    'unit' => $item->unit,
                    'is_active' => $item->is_active ? 'Aktif' : 'Tidak Aktif',
                    'stock_value' => $item->stock_quantity * $item->purchase_price,
                    'is_low_stock' => $item->stock_quantity <= $item->minimum_stock ? 'Ya' : 'Tidak',
                ];
            })
            // filter()/sortBy() keep the original keys; reindex so it is stored as a JSON list
            ->values();

        $summary = [
            'total_low_stock_items' => $lowStockItems->count(),
            'out_of_stock_items' => $lowStockItems->where('stock_quantity', 0)->count(),
            'critical_stock_items' => $lowStockItems->filter(function($item) {
                return $item['stock_quantity'] <= ($item['minimum_stock'] * 0.5);
            })->count(),
        ];

        return [
            'type' => 'low_stock',
            'summary' => $summary,
            'data' => $lowStockItems,
        ];
    }

    /**
     * Generate item trends report
     */
    private function generateItemTrendsReport($startDate, $endDate)
    {
        $itemTrends = TransactionItem::select(
                'item_id',
                DB::raw('SUM(quantity) as total_sold'),
                DB::raw('SUM(quantity * unit_price) as total_revenue'),
                DB::raw('COUNT(DISTINCT transaction_id) as transaction_count')
            )
            ->with(['item' => function($query) {
                $query->with('category');
            }])
            ->whereHas('transaction', function($query) use ($startDate, $endDate) {
                $query->where(function($q) use ($startDate, $endDate) {
                    $q->whereDate('transaction_date', '>=', $startDate->toDateString())
                      ->whereDate('transaction_date', '<=', $endDate->toDateString())
                      ->orWhere(function($subQ) use ($startDate, $endDate) {
                          $subQ->whereDate('created_at', '>=', $startDate->toDateString())
                               ->whereDate('created_at', '<=', $endDate->toDateString());
                      });
                })
                ->where(function($q) {
                    $q->where('status', 'completed')
                      ->orWhereNull('status')
                      ->orWhere('status', '');
                });
            })
            ->groupBy('item_id')
            ->orderBy('total_sold', 'desc')
            ->get()
            ->map(function($item) {
                return [
                    'item_id' => $item->item_id,
                    'item_name' => $item->item ? $item->item->name : 'Item Tidak Ditemukan',
                    'item_sku' => $item->item ? $item->item->sku : '-',
                    'category_name' => $item->item && $item->item->category ? $item->item->category->name : 'Tidak Ada Kategori',
                    'total_sold' => $item->total_sold,
                    'total_revenue' => $item->total_revenue,
                    'transaction_count' => $item->transaction_count,
                    'average_price' => $item->total_sold > 0 ? $item->total_revenue / $item->total_sold : 0,
                ];
            });

        $topSellingItem = $itemTrends->first();
        $summary = [
            'total_items_sold' => $itemTrends->count(),
            'total_quantity_sold' => $itemTrends->sum('total_sold'),
            'total_revenue' => $itemTrends->sum('total_revenue'),
            'top_selling_item' => $topSellingItem ? [
                'name' => $topSellingItem['item_name'],
                'sku' => $topSellingItem['item_sku'],
                'total_sold' => $topSellingItem['total_sold'],
                'total_revenue' => $topSellingItem['total_revenue'],
            ] : null,
        ];

        return [
            'type' => 'item_trends',
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'data' => $itemTrends,
        ];
    }

    /**
     * Generate cashier performance report
     */
    private function generateCashierPerformanceReport($startDate, $endDate)
    {
        $cashierPerformance = Transaction::select(
                'cashier_id',
                DB::raw('COUNT(*) as transaction_count'),
                DB::raw('SUM(total_amount) as total_sales'),
                DB::raw('AVG(total_amount) as average_transaction'),
                DB::raw('SUM(COALESCE(subtotal, total_amount)) as subtotal'),
            )
            ->with('cashier')
            ->where(function($query) use ($startDate, $endDate) {
                $query->whereDate('transaction_date', '>=', $startDate->toDateString())
                      ->whereDate('transaction_date', '<=', $endDate->toDateString())
                      ->orWhere(function($q) use ($startDate, $endDate) {
                          $q->whereDate('created_at', '>=', $startDate->toDateString())
                            ->whereDate('created_at', '<=', $endDate->toDateString());
                      });
            })
            ->where(function($query) {
                $query->where('status', 'completed')
                      ->orWhereNull('status')
                      ->orWhere('status', '');
            })
            ->groupBy('cashier_id')
            ->orderBy('total_sales', 'desc')
            ->get()
            ->map(function($transaction) {
                return [
                    'cashier_id' => $transaction->cashier_id,
                    'cashier_name' => $transaction->cashier ? $transaction->cashier->name : 'Kasir Tidak Ditemukan',
                    'cashier_email' => $transaction->cashier ? $transaction->cashier->email : '-',
                    'transaction_count' => $transaction->transaction_count,
                    'total_sales' => $transaction->total_sales,
                    'average_transaction' => $transaction->average_transaction,
                    'subtotal' => $transaction->subtotal,
                ];
            });

        $topPerformer = $cashierPerformance->first();
        $summary = [
            'total_cashiers' => $cashierPerformance->count(),
            'total_transactions' => $cashierPerformance->sum('transaction_count'),
            'total_sales' => $cashierPerformance->sum('total_sales'),
            'top_performer' => $topPerformer ? [
                'name' => $topPerformer['cashier_name'],
                'email' => $topPerformer['cashier_email'],
                'total_sales' => $topPerformer['total_sales'],
                'transaction_count' => $topPerformer['transaction_count'],
            ] : null,
        ];

        return [
            'type' => 'cashier_performance',
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'data' => $cashierPerformance,
        ];
    }

    /**
     * Generate sales by category report
     */
    private function generateSalesByCategoryReport($startDate, $endDate)
    {
        $salesByCategory = TransactionItem::select(
                'items.category_id',
                'categories.name as category_name',
                'categories.code as category_code',
                DB::raw('SUM(transaction_items.quantity) as total_quantity'),
                DB::raw('SUM(transaction_items.quantity * transaction_items.unit_price) as total_revenue'),
                DB::raw('COUNT(DISTINCT transaction_items.transaction_id) as transaction_count')
            )
            ->join('items', 'transaction_items.item_id', '=', 'items.id')
            ->leftJoin('categories', 'items.category_id', '=', 'categories.id')
            ->whereHas('transaction', function($query) use ($startDate, $endDate) {
                $query->where(function($q) use ($startDate, $endDate) {
                    $q->whereDate('transaction_date', '>=', $startDate->toDateString())
                      ->whereDate('transaction_date', '<=', $endDate->toDateString())
                      ->orWhere(function($subQ) use ($startDate, $endDate) {
                          $subQ->whereDate('created_at', '>=', $startDate->toDateString())
                               ->whereDate('created_at', '<=', $endDate->toDateString());
                      });
                })
                ->where(function($q) {
                    $q->where('status', 'completed')
                      ->orWhereNull('status')
                      ->orWhere('status', '');
                });
            })
            ->groupBy('items.category_id', 'categories.name', 'categories.code')
            ->orderBy('total_revenue', 'desc')
            ->get()
            ->map(function($item) {
                return [
                    'category_id' => $item->category_id,
                    'category_name' => $item->category_name ?? 'Tidak Ada Kategori',
                    'category_code' => $item->category_code ?? '-',
                    'total_quantity' => $item->total_quantity,
                    'total_revenue' => $item->total_revenue,
                    'transaction_count' => $item->transaction_count,
                    'average_revenue_per_transaction' => $item->transaction_count > 0 ? $item->total_revenue / $item->transaction_count : 0,
                ];
            });

        $topCategory = $salesByCategory->first();
        $summary = [
            'total_categories' => $salesByCategory->count(),
            'total_quantity_sold' => $salesByCategory->sum('total_quantity'),
            'total_revenue' => $salesByCategory->sum('total_revenue'),
            'top_category' => $topCategory ? [
                'name' => $topCategory['category_name'],
                'code' => $topCategory['category_code'],
                'total_revenue' => $topCategory['total_revenue'],
                'total_quantity' => $topCategory['total_quantity'],
            ] : null,
        ];

        return [
            'type' => 'sales_by_category',
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'data' => $salesByCategory,
        ];
    }

    /**
     * Gross profit per item: net sales (after the sale's discount, spread over its lines by value)
     * minus the cost of goods sold, at the purchase price recorded when each item was sold.
     */
    private function generateProfitAnalysisReport($startDate, $endDate)
    {
        // Share of the whole-sale discount carried by one line, in proportion to its value
        $discountShare = 'CASE WHEN transactions.subtotal > 0 THEN transaction_items.subtotal * transactions.discount_amount / transactions.subtotal ELSE 0 END';
        // Sales from before cost_price was recorded fall back to the item's current purchase price
        $unitCost = 'COALESCE(transaction_items.cost_price, items.purchase_price, 0)';

        $completedInPeriod = fn ($query) => $query
            ->where('transactions.status', 'completed')
            ->whereBetween('transactions.transaction_date', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()]);

        $profitAnalysis = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('items', 'items.id', '=', 'transaction_items.item_id')
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->tap($completedInPeriod)
            ->groupBy('transaction_items.item_id')
            ->select(
                'transaction_items.item_id',
                DB::raw('MAX(transaction_items.item_name) as item_name'),
                DB::raw('MAX(transaction_items.item_sku) as item_sku'),
                DB::raw('MAX(categories.name) as category_name'),
                DB::raw('SUM(transaction_items.quantity) as total_sold'),
                DB::raw('SUM(transaction_items.subtotal) as gross_sales'),
                DB::raw("SUM({$discountShare}) as discount"),
                DB::raw("SUM(transaction_items.quantity * {$unitCost}) as total_cost"),
                DB::raw("SUM(CASE WHEN {$unitCost} <= 0 THEN 1 ELSE 0 END) as lines_without_cost")
            )
            ->get()
            ->map(function ($row) {
                $netSales = (float) $row->gross_sales - (float) $row->discount;
                $profit = $netSales - (float) $row->total_cost;
                return [
                    'item_id' => $row->item_id,
                    'item_name' => $row->item_name,
                    'item_sku' => $row->item_sku,
                    'category_name' => $row->category_name ?? 'Tidak Ada Kategori',
                    'total_sold' => (int) $row->total_sold,
                    'gross_sales' => round((float) $row->gross_sales, 2),
                    'discount' => round((float) $row->discount, 2),
                    'net_sales' => round($netSales, 2),
                    'total_cost' => round((float) $row->total_cost, 2),
                    'gross_profit' => round($profit, 2),
                    'profit_margin' => $netSales > 0 ? round($profit / $netSales * 100, 2) : 0,
                    'missing_purchase_price' => $row->lines_without_cost > 0 ? 'Ya' : 'Tidak',
                ];
            })
            ->sortByDesc('gross_profit')
            ->values();

        $netSales = $profitAnalysis->sum('net_sales');
        $grossProfit = $profitAnalysis->sum('gross_profit');
        $topProfitItem = $profitAnalysis->first();
        $summary = [
            'transaction_count' => Transaction::query()->tap($completedInPeriod)->count(),
            'gross_sales' => $profitAnalysis->sum('gross_sales'),
            'sales_discount' => $profitAnalysis->sum('discount'),
            'net_sales' => $netSales,
            'total_cost' => $profitAnalysis->sum('total_cost'),
            'gross_profit' => $grossProfit,
            'profit_margin' => $netSales > 0 ? round($grossProfit / $netSales * 100, 2) : 0,
            // Items sold without a purchase price: their whole price counts as profit, fill it in under Items
            'items_missing_purchase_price' => $profitAnalysis->where('missing_purchase_price', 'Ya')->count(),
            'top_profit_item' => $topProfitItem ? [
                'name' => $topProfitItem['item_name'],
                'sku' => $topProfitItem['item_sku'],
                'gross_profit' => $topProfitItem['gross_profit'],
                'profit_margin' => $topProfitItem['profit_margin'],
            ] : null,
        ];

        return [
            'type' => 'profit_analysis',
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'data' => $profitAnalysis,
        ];
    }
}
