<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\CashShiftMovement;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TransactionHistoryController extends Controller
{
    public const DELETE_ALL_PHRASE = 'HAPUS SEMUA';

    /**
     * Display transaction history
     */
    public function index(Request $request)
    {
        $query = Transaction::with(['transactionItems.item', 'cashier'])
                           ->orderBy('created_at', 'desc');

        // Filter by user role
        $user = Auth::user();
        if ($user->isKasir()) {
            // Kasir hanya bisa lihat transaksi sendiri
            $query->where('cashier_id', $user->id);
        }
        // Admin dan SuperAdmin bisa lihat semua transaksi

        // Filter by date range
        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->start_date);
        }
        
        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->end_date);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by payment method
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        // Search by transaction code
        if ($request->filled('search')) {
            $this->applySearch($query, $request->search);
        }

        $transactions = $query->paginate(20)->withQueryString();

        // Statistics
        $stats = $this->getStatistics($user);

        return view('pages.transaction-history.index', compact('transactions', 'stats'));
    }

    /**
     * Show transaction detail
     */
    public function show($id)
    {
        $user = Auth::user();
        
        $query = Transaction::with(['transactionItems.item', 'cashier']);
        
        // Filter by user role
        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }
        
        $transaction = $query->findOrFail($id);

        return view('pages.transaction-history.show', compact('transaction'));
    }

    /**
     * Bulk delete transactions
     */
    public function bulkDelete(Request $request)
    {
        try {
            // Deleting sales records is limited to the super admin (prevents hiding sales)
            if (!auth()->user()->isSuperAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya Super Admin yang dapat menghapus transaksi.'
                ], 403);
            }

            $request->validate([
                'transaction_ids' => 'required|array',
                'transaction_ids.*' => 'integer|exists:transactions,id'
            ]);

            $transactionIds = $request->input('transaction_ids');
            $deletedCount = 0;
            $errors = [];

            foreach ($transactionIds as $transactionId) {
                try {
                    $transaction = Transaction::find($transactionId);

                    if ($transaction) {
                        DB::transaction(function () use ($transaction) {
                            $this->restoreStock($transaction);
                            DB::table('transaction_items')->where('transaction_id', $transaction->id)->delete();
                            $transaction->delete();
                            StockMovement::detachReference(Transaction::class, [$transaction->id]);
                        });
                        $deletedCount++;
                    } else {
                        $errors[] = "Transaction with ID {$transactionId} not found.";
                    }
                } catch (\Exception $e) {
                    $errors[] = "Failed to delete transaction ID {$transactionId}: " . $e->getMessage();
                }
            }

            if ($deletedCount > 0) {
                $message = "Successfully deleted {$deletedCount} transaction(s) and all connected data.";
                if (!empty($errors)) {
                    $message .= " " . count($errors) . " transaction(s) could not be deleted.";
                }

                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'deleted_count' => $deletedCount,
                    'errors' => $errors
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'No transactions were deleted. ' . implode(' ', $errors)
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error processing bulk delete: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Delete ALL transactions in the entire database. Meant for clearing trial data, so it asks for
     * a typed phrase and the password, and refuses while a drawer is in use.
     */
    public function deleteAllInDatabase(Request $request)
    {
        $refuse = fn (string $message, int $status = 422) => response()->json(['success' => false, 'message' => $message], $status);

        // Deleting sales records is limited to the super admin (prevents hiding sales)
        if (!auth()->user()->isSuperAdmin()) {
            return $refuse('Hanya Super Admin yang dapat menghapus transaksi.', 403);
        }
        if ($request->input('confirmation') !== self::DELETE_ALL_PHRASE) {
            return $refuse('Ketik ' . self::DELETE_ALL_PHRASE . ' untuk mengonfirmasi.');
        }
        if (!Hash::check((string) $request->input('password'), auth()->user()->password)) {
            return $refuse('Password salah. Tidak ada transaksi yang dihapus.');
        }

        // Return sold quantities to stock and delete everything atomically
        // (DELETE instead of TRUNCATE: TRUNCATE auto-commits and can't be rolled back)
        return DB::transaction(function () use ($refuse) {
            // The expected cash of an open shift follows its sales
            if (CashShift::where('status', 'open')->lockForUpdate()->exists()) {
                return $refuse('Masih ada shift yang buka. Tutup semua shift dulu, lalu coba lagi.');
            }
            $count = Transaction::lockForUpdate()->count();
            if ($count === 0) {
                return $refuse('Tidak ada transaksi untuk dihapus.');
            }

            $this->restoreStock();
            DB::table('transaction_items')->delete();
            DB::table('transactions')->delete();
            StockMovement::detachReference(Transaction::class);
            // A raw delete skips the model events, so write the audit entry here
            AuditLog::record('deleted_all', "Menghapus semua transaksi ({$count} transaksi)");

            return response()->json([
                'success' => true,
                'message' => "{$count} transaksi dihapus dan stok barangnya dikembalikan.",
                'deleted_count' => $count,
            ]);
        });
    }

    /**
     * Put the quantities of completed sales back into item stock.
     * Pass a transaction to restore a single transaction, or null for all of them.
     */
    private function restoreStock(?Transaction $transaction = null)
    {
        $sold = DB::table('transaction_items')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->where('transactions.status', 'completed')
            ->when($transaction, fn ($q) => $q->where('transactions.id', $transaction->id))
            ->groupBy('transaction_items.item_id')
            ->select('transaction_items.item_id', DB::raw('SUM(transaction_items.quantity) as qty'))
            ->pluck('qty', 'item_id');

        $note = $transaction ? null : 'Semua transaksi dihapus';
        foreach (Item::whereIn('id', $sold->keys())->lockForUpdate()->get() as $item) {
            $item->stockMovementAs('sale_delete', $transaction, $note)->increment('stock_quantity', (int) $sold[$item->id]);
        }
    }

    /**
     * Get transaction statistics
     */
    private function getStatistics($user)
    {
        $query = Transaction::where('status', 'completed');
        
        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }

        $today = Carbon::today();
        $thisMonth = Carbon::now()->startOfMonth();

        return [
            'today_count' => (clone $query)->whereDate('transaction_date', $today)->count(),
            'today_total' => (clone $query)->whereDate('transaction_date', $today)->sum('total_amount'),
            'month_count' => (clone $query)->whereDate('transaction_date', '>=', $thisMonth)->count(),
            'month_total' => (clone $query)->whereDate('transaction_date', '>=', $thisMonth)->sum('total_amount'),
            'total_count' => $query->count(),
            'total_amount' => $query->sum('total_amount'),
        ];
    }

    /**
     * Export transactions to CSV
     */
    public function export(Request $request)
    {
        $query = Transaction::with(['transactionItems.item', 'cashier'])
                           ->orderBy('created_at', 'desc');

        $user = Auth::user();
        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }

        // Apply same filters as index
        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->start_date);
        }
        
        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->end_date);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('search')) {
            $this->applySearch($query, $request->search);
        }

        $transactions = $query->get();

        $filename = 'transaction-history-' . date('Y-m-d-H-i-s') . '.csv';
        
        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=$filename",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        $callback = function() use ($transactions) {
            $file = fopen('php://output', 'w');
            
            // CSV Headers
            fputcsv($file, [
                'Kode Transaksi',
                'Tanggal',
                'Kasir',
                'Total Item',
                'Subtotal',
                'Diskon',
                'Pajak',
                'Total',
                'Dibayar',
                'Kembalian',
                'Metode Bayar',
                'Status',
                'Catatan'
            ]);

            foreach ($transactions as $transaction) {
                fputcsv($file, [
                    $transaction->transaction_code,
                    $transaction->transaction_date->format('d/m/Y H:i:s'),
                    $transaction->cashier->name ?? '-',
                    $transaction->transactionItems->sum('quantity'),
                    number_format($transaction->subtotal, 0, ',', '.'),
                    number_format($transaction->discount_amount, 0, ',', '.'),
                    number_format($transaction->tax_amount, 0, ',', '.'),
                    number_format($transaction->total_amount, 0, ',', '.'),
                    number_format($transaction->paid_amount, 0, ',', '.'),
                    number_format($transaction->change_amount, 0, ',', '.'),
                    strtoupper($transaction->payment_method),
                    ucfirst($transaction->status),
                    $transaction->notes ?? '-'
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * API: Get recent transactions for dashboard widget
     */
    public function getRecentTransactions()
    {
        $user = Auth::user();
        
        $query = Transaction::with(['transactionItems', 'cashier'])
                           ->where('status', 'completed')
                           ->orderBy('created_at', 'desc')
                           ->limit(10);

        if ($user->isKasir()) {
            $query->where('cashier_id', $user->id);
        }

        // Only what the history list shows: no harga beli, no cashier account details
        $transactions = $query->get()->map(fn (Transaction $t) => [
            'id' => $t->id,
            'transaction_code' => $t->transaction_code,
            'transaction_date' => $t->transaction_date?->toIso8601String(),
            'total_amount' => (float) $t->total_amount,
            'payment_method' => $t->payment_method,
            'status' => $t->status,
            'cashier' => $t->cashier?->name,
            'items' => $t->transactionItems->map(fn ($line) => [
                'name' => $line->item_name,
                'quantity' => (int) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'subtotal' => (float) $line->subtotal,
            ])->values(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $transactions
        ]);
    }

    /**
     * Cancel (void/refund) a completed sale: the items go back into stock, the sale stays in the
     * history as "cancelled" with who, when and why, and drops out of every sales figure.
     * Admin / Super Admin only (route middleware).
     */
    public function cancel(Request $request, Transaction $transaction)
    {
        $request->validate([
            'cancel_reason' => 'required|string|max:255',
        ], [
            'cancel_reason.required' => 'Alasan pembatalan wajib diisi.',
        ]);

        $refundNote = '';
        $result = DB::transaction(function () use ($request, $transaction, &$refundNote) {
            // Lock the sale so two admins can't cancel it (and return the stock) twice
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (!$locked || $locked->status !== 'completed') {
                return false;
            }

            $quantities = $locked->transactionItems()->get(['item_id', 'quantity'])
                ->groupBy('item_id')->map->sum('quantity');
            $items = Item::whereIn('id', $quantities->keys())->lockForUpdate()->get();
            foreach ($items as $item) {
                $item->stockMovementAs('sale_cancel', $locked, trim($request->cancel_reason))
                    ->increment('stock_quantity', $quantities[$item->id]);
                // The kasir caches barcode lookups (with stock) for a few seconds
                Cache::forget('kasir_barcode_' . $item->barcode);
                foreach ($item->allBarcodes()->pluck('barcode_value') as $code) {
                    Cache::forget('kasir_barcode_' . $code);
                }
            }

            $refund = $locked->cashInDrawer();
            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => Auth::id(),
                'cancel_reason' => trim($request->cancel_reason),
            ]);

            $movement = $refund > 0 ? CashShift::cashMoved($locked, CashShiftMovement::REFUND, -$refund) : null;
            if ($movement) {
                $refundNote = ' Refund tunai Rp ' . number_format($refund, 0, ',', '.') . ($movement->shift
                    ? " dikurangkan dari shift {$movement->shift->user->name} yang sedang terbuka."
                    : ' tidak masuk hitungan shift mana pun karena tidak ada shift yang terbuka.');
            }
            return true;
        });

        if (!$result) {
            return redirect()->route('transaction-history.show', $transaction->id)
                ->with('error', 'Hanya transaksi yang sudah selesai yang bisa dibatalkan.');
        }

        return redirect()->route('transaction-history.show', $transaction->id)
            ->with('success', "Transaksi {$transaction->transaction_code} dibatalkan dan stok barang sudah dikembalikan.{$refundNote}");
    }

    /**
     * Search by transaction code, cashier name or the name/SKU of a sold item.
     */
    private function applySearch($query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('transaction_code', 'like', "%{$search}%")
              ->orWhere('customer_name', 'like', "%{$search}%")
              ->orWhereHas('cashier', fn ($c) => $c->where('name', 'like', "%{$search}%"))
              ->orWhereHas('transactionItems', fn ($i) => $i->where('item_name', 'like', "%{$search}%")->orWhere('item_sku', 'like', "%{$search}%"));
        });
    }
}
