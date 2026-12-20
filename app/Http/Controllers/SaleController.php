<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\Item;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        // Get date range filter
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth());
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth());
        
        // Convert to Carbon if string
        // Include the whole start and end day (a bare date parses to 00:00)
        $startDate = Carbon::parse($startDate)->startOfDay();
        $endDate = Carbon::parse($endDate)->endOfDay();

        $user = auth()->user();

        // Get statistics
        $stats = $this->getSalesStatistics($startDate, $endDate, $user);
        
        // Get top selling items
        $topSellingItems = $this->getTopSellingItems($startDate, $endDate, $user);
        
        // Get sales by category
        $salesByCategory = $this->getSalesByCategory($startDate, $endDate, $user);
        
        // Get daily sales chart data
        $dailySales = $this->getDailySalesData($startDate, $endDate, $user);

        return view('pages.sales.index', compact(
            'stats', 
            'topSellingItems', 
            'salesByCategory', 
            'dailySales',
            'startDate',
            'endDate'
        ));
    }

    private function getSalesStatistics($startDate, $endDate, $user)
    {
        $query = Transaction::whereBetween('transaction_date', [$startDate, $endDate])
            ->where('status', 'completed');
        
        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }

        $totalSales = $query->sum('total_amount');
        $totalTransactions = $query->count();
        $averageTransaction = $totalTransactions > 0 ? $totalSales / $totalTransactions : 0;
        
        // Today's sales
        $todaySales = Transaction::whereDate('transaction_date', Carbon::today())
            ->where('status', 'completed');
        if ($user->isKasir()) {
            $todaySales->where('cashier_id', $user->id);
        }
        $todaySales = $todaySales->sum('total_amount');

        // Yesterday's sales
        $yesterdaySales = Transaction::whereDate('transaction_date', Carbon::yesterday())
            ->where('status', 'completed');
        if ($user->isKasir()) {
            $yesterdaySales->where('cashier_id', $user->id);
        }
        $yesterdaySales = $yesterdaySales->sum('total_amount');

        return [
            'total_sales' => $totalSales,
            'total_transactions' => $totalTransactions,
            'average_transaction' => $averageTransaction,
            'today_sales' => $todaySales,
            'yesterday_sales' => $yesterdaySales,
        ];
    }

    private function getTopSellingItems($startDate, $endDate, $user)
    {
        $query = TransactionItem::select('item_id', DB::raw('SUM(quantity) as total_sold'), DB::raw('SUM(subtotal) as total_revenue'))
            ->with('item.category')
            ->whereHas('transaction', function($q) use ($startDate, $endDate, $user) {
                $q->whereBetween('transaction_date', [$startDate, $endDate])
                  ->where('status', 'completed');
                if ($user->isKasir()) {
                    $q->where('cashier_id', $user->id);
                }
            })
            ->groupBy('item_id')
            ->orderBy('total_sold', 'desc')
            ->limit(10);

        return $query->get();
    }

    private function getSalesByCategory($startDate, $endDate, $user)
    {
        $query = TransactionItem::select('categories.name as category_name', DB::raw('SUM(transaction_items.subtotal) as total_sales'))
            ->join('items', 'transaction_items.item_id', '=', 'items.id')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->whereHas('transaction', function($q) use ($startDate, $endDate, $user) {
                $q->whereBetween('transaction_date', [$startDate, $endDate])
                  ->where('status', 'completed');
                if ($user->isKasir()) {
                    $q->where('cashier_id', $user->id);
                }
            })
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('total_sales', 'desc');

        return $query->get();
    }

    private function getDailySalesData($startDate, $endDate, $user)
    {
        $query = Transaction::select(DB::raw('DATE(transaction_date) as date'), DB::raw('SUM(total_amount) as total_sales'), DB::raw('COUNT(*) as transaction_count'))
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->where('status', 'completed');
            
        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }
        
        return $query->groupBy('date')
            ->orderBy('date')
            ->get();
    }
}
