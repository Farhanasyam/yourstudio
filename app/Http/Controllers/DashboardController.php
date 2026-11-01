<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\Item;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\StockIn;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        // Get total counts
        $totalItems = Item::count();
        $totalCategories = Category::count();
        $totalSuppliers = Supplier::where('is_active', true)->count();
        $totalUsers = User::count();

        // Real totals (the lists below are limited, so their count() can't be used for the cards)
        $lowStockCount = Item::whereColumn('stock_quantity', '<=', 'minimum_stock')->count();
        $outOfStockCount = Item::where('stock_quantity', '<=', 0)->count();
        $recentDeliveriesCount = StockIn::where('transaction_date', '>=', now()->subDays(30)->toDateString())->count();
        
        // A kasir sees only their own sales (as on Riwayat Transaksi), never the store's takings
        // or what the store pays for its goods
        $isKasir = auth()->user()->isKasir();
        $own = fn ($query) => $query->when($isKasir, fn ($q) => $q->where('cashier_id', auth()->id()));

        // Get recent transactions with details
        $recentSales = $own(Transaction::with(['cashier', 'transactionItems.item']))
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Get recent stock ins (purchase amounts: not for kasir)
        $recentStockIns = $isKasir ? collect() : StockIn::with(['supplier', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
            
        // Get recent stock adjustments
        $recentAdjustments = StockAdjustment::with(['item', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();
            
        // Low stock items (stock at or below minimum), out-of-stock ones first
        $lowStockItems = Item::with('category:id,name')
            ->whereColumn('stock_quantity', '<=', 'minimum_stock')
            ->orderBy('stock_quantity', 'asc')
            ->orderBy('name')
            ->limit(10)
            ->get();
            
        // Sales figures use the sale time (transaction_date) and completed sales only, like the Sales page.
        // created_at would put offline sales on the day they were synced.
        $completed = fn () => $own(Transaction::where('status', 'completed'));

        // Get sales statistics for the current month
        $currentMonthSales = $completed()
            ->whereBetween('transaction_date', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total_amount');

        // Get total sales
        $totalSales = $completed()->sum('total_amount');

        // Get daily sales for the last 7 days
        $dailySales = $completed()->select(DB::raw('DATE(transaction_date) as date'), DB::raw('SUM(total_amount) as total'))
            ->where('transaction_date', '>=', now()->subDays(7))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Get yesterday vs today sales comparison
        $todaySales = $completed()->whereBetween('transaction_date', [today(), today()->endOfDay()])->sum('total_amount');
        $yesterdaySales = $completed()->whereBetween('transaction_date', [today()->subDay(), today()->subDay()->endOfDay()])->sum('total_amount');
        $salesGrowth = $yesterdaySales > 0 ? (($todaySales - $yesterdaySales) / $yesterdaySales) * 100 : 0;
        
        // Get items by category for chart
        $itemsByCategory = Category::withCount('items')->get();
        
            
        // Get pending users for superadmin
        $pendingUsers = collect();
        if (auth()->user()->isSuperAdmin()) {
            $pendingUsers = User::where('approval_status', 'pending')
                ->orderBy('created_at', 'desc')
                ->get();
        }
        
        return view('pages.dashboard.dashboard', compact(
            'totalItems',
            'totalCategories', 
            'totalSuppliers',
            'totalUsers',
            'recentSales',
            'recentStockIns',
            'recentAdjustments',
            'lowStockItems',
            'lowStockCount',
            'outOfStockCount',
            'recentDeliveriesCount',
            'currentMonthSales',
            'totalSales',
            'itemsByCategory',
            'pendingUsers',
            'dailySales',
            'todaySales',
            'yesterdaySales',
            'salesGrowth'
        ));
    }
}