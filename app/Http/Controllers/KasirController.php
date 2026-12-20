<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\Item;
use App\Models\Barcode;
use App\Models\CashShift;
use App\Models\CashShiftMovement;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\SystemSetting;
use App\Support\InvoiceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Notifications\LowStockNotification;
use App\Notifications\NewTransactionNotification;
use App\Notifications\OfflineSaleReviewNotification;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class KasirController extends Controller
{
    /**
     * Display kasir interface
     */
    public function index()
    {
        return view('pages.kasir.index', [
            'shiftState' => CashShift::stateFor(Auth::id()),
        ]);
    }

    /**
     * API: Search item by barcode (optimized for online kasir: cache + minimal columns)
     */
    public function searchByBarcode(Request $request)
    {
        try {
            $request->validate([
                'barcode' => 'required|string'
            ]);

            $barcode = trim($request->barcode);
            $cacheKey = 'kasir_barcode_' . $barcode;

            // Cache 45 detik agar scan berulang/online tidak selalu hit DB
            $responseData = Cache::remember($cacheKey, 45, function () use ($barcode) {
                $item = Item::where('barcode', $barcode)
                    ->where('is_active', true)
                    ->select(['id', 'name', 'barcode', 'selling_price', 'stock_quantity', 'category_id'])
                    ->with('category:id,name')
                    ->first();

                if (!$item) {
                    $barcodeRecord = Barcode::where('barcode_value', $barcode)
                        ->where('is_active', true)
                        ->select('item_id')
                        ->first();

                    if ($barcodeRecord) {
                        $item = Item::where('id', $barcodeRecord->item_id)
                            ->where('is_active', true)
                            ->select(['id', 'name', 'barcode', 'selling_price', 'stock_quantity', 'category_id'])
                            ->with('category:id,name')
                            ->first();
                    }
                }

                if (!$item) {
                    return null;
                }

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'barcode' => $item->barcode ?? $barcode,
                    'selling_price' => (float) $item->selling_price,
                    'stock_quantity' => (int) $item->stock_quantity,
                    'category' => $item->category ? $item->category->name : 'General',
                ];
            });

            if ($responseData !== null) {
                if ($responseData['selling_price'] <= 0) {
                    Cache::forget($cacheKey);
                    return response()->json([
                        'success' => false,
                        'message' => "Harga jual {$responseData['name']} belum diatur. Atur harga di menu Barang.",
                        'type' => 'error'
                    ]);
                }
                if ($responseData['stock_quantity'] <= 0 && !SystemSetting::get('allow_sell_without_stock', false)) {
                    Cache::forget($cacheKey);
                    return response()->json([
                        'success' => false,
                        'message' => 'Stok produk habis',
                        'type' => 'error'
                    ]);
                }
                return response()->json([
                    'success' => true,
                    'data' => $responseData,
                    'message' => 'Produk ditemukan'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan! Pastikan barcode terdaftar dan produk aktif.',
                'type' => 'error'
            ]);
        } catch (\Exception $e) {
            Log::error('Error in searchByBarcode:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari produk: ' . $e->getMessage(),
                'type' => 'error'
            ]);
        }
    }

    /**
     * Everything the cashier page needs to work without asking the server per scan:
     * active items with all their barcodes, the receipt settings and a fresh CSRF token.
     * The page keeps this in the browser so scanning keeps working offline.
     */
    public function catalog()
    {
        $items = Item::where('is_active', true)
            ->with(['barcodes:item_id,barcode_value'])
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'barcode', 'selling_price', 'stock_quantity', 'unit'])
            ->map(function ($item) {
                $codes = $item->barcodes->pluck('barcode_value');
                if ($item->barcode) {
                    $codes->prepend($item->barcode);
                }
                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'sku' => $item->sku,
                    'price' => (float) $item->selling_price,
                    'stock' => (int) $item->stock_quantity,
                    'unit' => $item->unit,
                    'codes' => $codes->unique()->values(),
                ];
            });

        $settings = SystemSetting::whereIn('key', [
            'store_name', 'store_address', 'store_phone', 'store_instagram',
            'receipt_header', 'receipt_footer', 'auto_print_receipt', 'max_discount_percent',
            'allow_sell_without_stock',
        ])->pluck('value', 'key');

        return response()->json([
            'items' => $items,
            'settings' => $settings,
            'cashier' => ['id' => Auth::id(), 'name' => Auth::user()->name],
            'shift' => CashShift::stateFor(Auth::id()),
            'csrf_token' => csrf_token(),
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Store a sale.
     *
     * Online sales are checked strictly (price from the database, enough stock, enough payment).
     * Sales made while offline (`offline: true`, sent later from the browser queue) already happened:
     * the customer paid and took the goods. They are always recorded with the price the cashier saw;
     * anything that no longer adds up (stock going negative, a changed price) is written to the notes,
     * the sale is marked `needs_review` and admins are notified.
     *
     * Every request may carry a `client_uuid`; sending the same one again returns the sale that was
     * already saved instead of creating a duplicate (safe retries after a lost response).
     */
    public function store(Request $request)
    {
        try {
            if ($request->isJson()) {
                $request->merge($request->json()->all());
            }

            if (!$request->has('items') || empty($request->items)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Items tidak boleh kosong'
                ], 400);
            }

            $request->validate([
                'items' => 'required|array|min:1',
                'items.*.id' => 'required|integer',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.price' => 'nullable|numeric|min:0',
                'items.*.barcode' => 'nullable|string|max:100',
                'client_uuid' => 'nullable|uuid',
                'offline' => 'nullable|boolean',
                'transaction_code' => ['nullable', 'string', 'max:50', 'regex:/^OFF-[A-Z0-9-]+$/'],
                'created_at' => 'nullable|date',
                'discount_amount' => 'nullable|numeric|min:0',
                'customer_name' => 'nullable|string|max:100',
            ]);

            // Same sale sent again (retry, or queue sync after a response that got lost)
            if ($request->filled('client_uuid')) {
                $existing = Transaction::where('client_uuid', $request->client_uuid)->first();
                if ($existing) {
                    if ($existing->cashier_id !== Auth::id()) {
                        return response()->json(['success' => false, 'message' => 'Kode transaksi sudah dipakai kasir lain.'], 409);
                    }
                    return $this->saleResponse($existing, true);
                }
            }

            $offline = $request->boolean('offline');

            // The sale goes into the cashier's open shift. Offline sales already happened, so they
            // are accepted even when the store requires a shift, but then an admin is told.
            $shift = CashShift::openFor(Auth::id());
            if (!$shift && !$offline && SystemSetting::get('require_cash_shift', false)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Buka shift dulu di bagian atas halaman Kasir, lalu proses lagi pembayarannya.',
                ], 422);
            }

            // Merge duplicate lines so stock is checked against the combined quantity
            $quantities = [];
            $offlinePrices = [];
            $scannedCodes = []; // the code the cashier scanned for each item (audit), first one wins
            foreach ($request->items as $itemData) {
                $quantities[$itemData['id']] = ($quantities[$itemData['id']] ?? 0) + (int) $itemData['quantity'];
                if (isset($itemData['price']) && !isset($offlinePrices[$itemData['id']])) {
                    $offlinePrices[$itemData['id']] = (float) $itemData['price'];
                }
                if (!empty($itemData['barcode']) && !isset($scannedCodes[$itemData['id']])) {
                    $scannedCodes[$itemData['id']] = trim((string) $itemData['barcode']);
                }
            }
            $allowOverStock = (bool) SystemSetting::get('allow_sell_without_stock', false);

            DB::beginTransaction();

            try {
                // Lock the rows so two cashiers can't sell the same last unit at once.
                // Offline sales already happened, so an item deactivated meanwhile is still recorded.
                $items = Item::whereIn('id', array_keys($quantities))
                    ->when(!$offline, fn ($q) => $q->where('is_active', true))
                    ->lockForUpdate()
                    ->get(['id', 'name', 'sku', 'barcode', 'purchase_price', 'selling_price', 'stock_quantity', 'minimum_stock', 'unit'])
                    ->keyBy('id');

                $total = 0;
                $unitPrices = [];
                $issues = [];
                foreach ($quantities as $itemId => $qty) {
                    $item = $items->get($itemId);
                    if (!$item) {
                        DB::rollBack();
                        return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan atau tidak aktif'], 422);
                    }

                    $dbPrice = (float) $item->selling_price;
                    if ($offline) {
                        // What the customer was actually charged
                        $unitPrice = ($offlinePrices[$itemId] ?? 0) > 0 ? $offlinePrices[$itemId] : $dbPrice;
                        if (abs($unitPrice - $dbPrice) >= 0.01) {
                            $issues[] = "Harga {$item->name} saat offline Rp " . number_format($unitPrice, 0, ',', '.')
                                . ", harga sekarang Rp " . number_format($dbPrice, 0, ',', '.');
                        }
                        if ($item->stock_quantity < $qty) {
                            $issues[] = "Stok {$item->name} menjadi " . ($item->stock_quantity - $qty)
                                . " (stok {$item->stock_quantity}, terjual {$qty})";
                        }
                    } else {
                        // Online: prices and stock always come from the database, never from the browser
                        if ($dbPrice <= 0) {
                            DB::rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => "Harga jual {$item->name} belum diatur. Atur harga di menu Barang."
                            ], 422);
                        }
                        if ($item->stock_quantity < $qty) {
                            if (!$allowOverStock) {
                                DB::rollBack();
                                return response()->json([
                                    'success' => false,
                                    'message' => "Stok {$item->name} tidak cukup. Tersedia: {$item->stock_quantity}, diminta: {$qty}"
                                ], 422);
                            }
                            // Allowed by "Boleh Jual Melebihi Stok": the goods were there, the stock data is behind
                            $issues[] = "Stok {$item->name} menjadi " . ($item->stock_quantity - $qty)
                                . " (stok tercatat {$item->stock_quantity}, terjual {$qty})";
                        }
                        $unitPrice = $dbPrice;
                    }
                    $unitPrices[$itemId] = $unitPrice;
                    $total += $unitPrice * $qty;
                }

                // Discount on the whole sale, in rupiah. Kasir are capped by the "Maksimal Diskon Kasir" setting.
                $subtotal = $total;
                $discount = round((float) ($request->discount_amount ?? 0));
                if ($discount > $subtotal) {
                    if (!$offline) {
                        DB::rollBack();
                        return response()->json(['success' => false, 'message' => 'Diskon tidak boleh lebih besar dari subtotal'], 422);
                    }
                    $issues[] = 'Diskon Rp ' . number_format($discount, 0, ',', '.') . ' melebihi subtotal, dipotong menjadi subtotal';
                    $discount = $subtotal;
                }
                if ($discount > 0 && Auth::user()->isKasir()) {
                    $maxPercent = (float) SystemSetting::get('max_discount_percent', 100);
                    $maxDiscount = floor($subtotal * $maxPercent / 100);
                    if ($discount > $maxDiscount) {
                        if (!$offline) {
                            DB::rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => 'Diskon maksimal kasir ' . rtrim(rtrim(number_format($maxPercent, 2, ',', ''), '0'), ',') . '% (Rp ' . number_format($maxDiscount, 0, ',', '.') . ')'
                            ], 422);
                        }
                        // Already given to the customer: record it, but let an admin check it
                        $issues[] = 'Diskon Rp ' . number_format($discount, 0, ',', '.') . ' melebihi batas kasir Rp ' . number_format($maxDiscount, 0, ',', '.');
                    }
                }
                $total = $subtotal - $discount;

                $paid = (float) ($request->paid_amount ?? $total);
                if ($paid < $total) {
                    if (!$offline) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Pembayaran kurang dari total belanja (Rp ' . number_format($total, 0, ',', '.') . ')'
                        ], 422);
                    }
                    $issues[] = 'Pembayaran Rp ' . number_format($paid, 0, ',', '.') . ' kurang dari total Rp ' . number_format($total, 0, ',', '.');
                }

                // Offline receipts were already printed with the browser's code, keep it
                $transactionCode = null;
                if ($offline && $request->filled('transaction_code')
                    && !Transaction::where('transaction_code', $request->transaction_code)->exists()) {
                    $transactionCode = $request->transaction_code;
                }
                $transactionCode = $transactionCode ?? 'TRX-' . date('YmdHis') . '-' . rand(1000, 9999);

                // Offline sales keep the time they happened (within a sane window)
                $transactionDate = now();
                if ($offline && $request->filled('created_at')) {
                    $soldAt = Carbon::parse($request->created_at)->setTimezone(config('app.timezone'));
                    if ($soldAt->between(now()->subDays(30), now()->addMinutes(10))) {
                        $transactionDate = $soldAt;
                    }
                }

                // An offline sale belongs to the shift running when it happened (its cash went into
                // that drawer), not to whichever shift is open when it syncs
                if ($offline) {
                    $shift = CashShift::runningAt(Auth::id(), $transactionDate);
                    if ($shift && !$shift->isOpen()) {
                        $issues[] = 'Masuk ke shift ' . $shift->opened_at->format('d/m/Y H:i') . ' yang sudah ditutup; selisih kas shift itu dihitung ulang';
                    } elseif (!$shift && SystemSetting::get('require_cash_shift', false)) {
                        $issues[] = 'Tidak ada shift yang terbuka saat penjualan ini, jadi tidak masuk hitungan kas shift mana pun';
                    }
                }

                $notes = $offline ? 'Transaksi offline, disinkron ' . now()->format('d-m-Y H:i') : null;
                if ($issues) {
                    $notes = trim(($notes ?? '') . "\nPerlu dicek: " . implode('; ', $issues));
                }

                $paymentMethod = $this->convertPaymentMethod($request->payment_method ?? 'cash');

                $transaction = Transaction::create([
                    'transaction_code' => $transactionCode,
                    'client_uuid' => $request->client_uuid,
                    'transaction_date' => $transactionDate,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discount,
                    'tax_amount' => 0,
                    'total_amount' => $total,
                    'paid_amount' => $paid,
                    'change_amount' => max(0, $paid - $total),
                    'payment_method' => $paymentMethod,
                    'cashier_id' => Auth::id(),
                    'shift_id' => $shift?->id,
                    'customer_name' => $request->filled('customer_name') ? trim($request->customer_name) : null,
                    'status' => 'completed',
                    'is_offline' => $offline,
                    'needs_review' => !empty($issues),
                    'notes' => $notes,
                ]);

                $barcodesByItem = Barcode::whereIn('item_id', $items->keys())->where('is_active', true)->get(['item_id', 'barcode_value'])->groupBy('item_id');
                $stockBefore = [];

                foreach ($quantities as $itemId => $qty) {
                    $item = $items->get($itemId);
                    $stockBefore[$item->id] = $item->stock_quantity;

                    TransactionItem::create([
                        'transaction_id' => $transaction->id,
                        'item_id' => $item->id,
                        'item_name' => $item->name,
                        'item_sku' => $item->sku ?? '',
                        'barcode_scanned' => $scannedCodes[$itemId] ?? '',
                        'quantity' => $qty,
                        'unit_price' => $unitPrices[$itemId],
                        'cost_price' => $item->purchase_price ?? 0,
                        'discount_per_item' => 0,
                        'subtotal' => $unitPrices[$itemId] * $qty
                    ]);

                    $item->stockMovementAs('sale', $transaction)->decrement('stock_quantity', $qty);
                    if ($item->barcode) {
                        Cache::forget('kasir_barcode_' . $item->barcode);
                    }
                    foreach ($barcodesByItem->get($item->id, []) as $b) {
                        Cache::forget('kasir_barcode_' . $b->barcode_value);
                    }
                }

                if ($shift && !$shift->isOpen()) {
                    CashShift::whereKey($shift->id)->lockForUpdate()->first()->refreshClosedTotals();
                }

                DB::commit();
            } catch (\Illuminate\Database\QueryException $e) {
                DB::rollBack();
                // Two copies of the same queued sale arriving at once: the unique client_uuid wins
                if ($request->filled('client_uuid') && ($existing = Transaction::where('client_uuid', $request->client_uuid)->first())) {
                    return $this->saleResponse($existing, true);
                }
                throw $e;
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Transaction store error:', [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ]);
                throw $e;
            }

            // After commit, so a rolled-back sale never produces a notification
            $this->notifyLowStock($items, $stockBefore);
            if ($issues) {
                $this->notifyOfflineReview($transaction, $issues);
            }

            return $this->saleResponse($transaction, false);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Data transaksi tidak valid: ' . collect($e->errors())->flatten()->first(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan transaksi: ' . $e->getMessage(),
                'debug_info' => config('app.debug') ? [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ] : null
            ], 500);
        }
    }

    private function saleResponse(Transaction $transaction, bool $duplicate)
    {
        return response()->json([
            'success' => true,
            'message' => $duplicate ? 'Transaksi sudah tersimpan sebelumnya' : 'Transaksi berhasil disimpan',
            'duplicate' => $duplicate,
            'transaction_id' => $transaction->id,
            'transaction_code' => $transaction->transaction_code,
            'needs_review' => (bool) $transaction->needs_review,
        ]);
    }

    /**
     * Tell admins about an offline sale that didn't add up when it was synced.
     */
    private function notifyOfflineReview(Transaction $transaction, array $issues)
    {
        try {
            $recipients = User::whereIn('role', ['admin', 'superadmin'])
                ->where('is_active', true)
                ->where('approval_status', 'approved')
                ->get();
            foreach ($recipients as $user) {
                $user->notify(new OfflineSaleReviewNotification($transaction, $issues));
            }
        } catch (\Exception $e) {
            Log::error('Offline review notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Notify admins about items whose stock just dropped to (or below) their limit in this sale.
     * Only the sale that crosses the limit notifies, so later sales don't repeat the alert.
     * The limit is the item's minimum stock, or the "Batas Stok Minimum" setting when the item has none.
     */
    private function notifyLowStock($items, array $stockBefore)
    {
        try {
            if (!SystemSetting::get('enable_low_stock_notification', true)) {
                return;
            }

            $defaultLimit = (int) SystemSetting::get('low_stock_threshold', 10);

            $crossed = $items->filter(function ($item) use ($stockBefore, $defaultLimit) {
                $limit = $item->minimum_stock > 0 ? $item->minimum_stock : $defaultLimit;
                return $stockBefore[$item->id] > $limit && $item->stock_quantity <= $limit;
            });

            if ($crossed->isEmpty()) {
                return;
            }

            $recipients = User::whereIn('role', ['admin', 'superadmin'])
                ->where('is_active', true)
                ->where('approval_status', 'approved')
                ->get();

            foreach ($crossed as $item) {
                foreach ($recipients as $user) {
                    $user->notify(new LowStockNotification($item));
                }
            }
        } catch (\Exception $e) {
            // The sale is already saved; a notification problem must not turn it into an error
            Log::error('Low stock notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Convert payment method to match enum
     */
    private function convertPaymentMethod($method)
    {
        // The kasir page sends cash/card/transfer/qris; older labels are still accepted
        $methodMap = [
            'tunai' => 'cash',
            'cash' => 'cash',
            'kartu' => 'card',
            'card' => 'card',
            'transfer' => 'transfer',
            'qris' => 'qris',
        ];

        return $methodMap[strtolower(trim((string) $method))] ?? 'cash';
    }

    /**
     * Display receipt for a transaction
     */
    public function receipt(Transaction $transaction, Request $request)
    {
        $this->ensureCanView($transaction);

        try {
            $transaction->load([
                'transactionItems:id,transaction_id,item_name,quantity,unit_price,subtotal',
                'cashier:id,name'
            ]);

            $systemSettings = \App\Models\SystemSetting::pluck('value', 'key')->toArray();
            
            // Check if this is a copy request
            $isCopy = $request->has('copy') && $request->get('copy') == '1';
            
            return view('pages.kasir.receipt', compact('transaction', 'systemSettings', 'isCopy'));
        } catch (\Exception $e) {
            Log::error('Error displaying receipt:', [
                'transaction_id' => $transaction->id ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return redirect()->route('kasir.index')
                ->with('error', 'Gagal menampilkan struk: ' . $e->getMessage());
        }
    }

    /**
     * Printable A4 invoice for a transaction. Texts come from Pengaturan Invoice (Super Admin),
     * store details from System Settings.
     */
    public function invoice(Transaction $transaction)
    {
        $this->ensureCanView($transaction);

        $transaction->load([
            'transactionItems:id,transaction_id,item_name,quantity,unit_price,subtotal',
            'cashier:id,name'
        ]);

        $store = SystemSetting::whereIn('key', ['store_name', 'store_address', 'store_phone', 'store_instagram'])
            ->pluck('value', 'key');
        $invoice = InvoiceSettings::values();

        $prefix = $invoice['invoice_number_prefix'];
        $invoiceNumber = ($prefix !== '' ? $prefix . '/' : '')
            . $transaction->transaction_date->format('Ymd') . '/'
            . str_pad($transaction->id, 6, '0', STR_PAD_LEFT);

        return view('pages.kasir.invoice', compact('transaction', 'store', 'invoice', 'invoiceNumber'));
    }

    /**
     * Invoice page: change the payment status (LUNAS / BELUM LUNAS, only what the invoice shows)
     * and/or the payment method (corrects the sale, so reports per method follow).
     * Non-cash payments are always for the exact amount, so switching to one sets paid = total, no change.
     */
    public function updateInvoicePayment(Request $request, Transaction $transaction)
    {
        $this->ensureCanView($transaction);

        $request->validate([
            'payment_status' => 'required_without:payment_method|in:paid,unpaid',
            'payment_method' => 'required_without:payment_status|in:cash,card,transfer,qris',
        ]);

        return DB::transaction(function () use ($request, $transaction) {
            // Locked, so a double click can't put the same payment in the drawer twice
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($transaction->status === 'cancelled') {
                return response()->json(['success' => false, 'message' => 'Transaksi sudah dibatalkan.'], 422);
            }

            $changes = $request->only(['payment_status', 'payment_method']);

            // A cash sale that is paid is money in the drawer, which the shift counts. A kasir could take that
            // money and then mark the sale non-cash or unpaid so the shift still adds up: only an admin may
            // make a change that lowers the cash. Changes the other way (e.g. QRIS chosen by mistake) are fine.
            $inDrawer = fn (string $method, ?string $status) => $method === 'cash' && $status !== 'unpaid';
            $before = $inDrawer($transaction->payment_method, $transaction->payment_status);
            $after = $inDrawer($changes['payment_method'] ?? $transaction->payment_method, $changes['payment_status'] ?? $transaction->payment_status);
            if ($before && !$after && Auth::user()->isKasir()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mengubah transaksi tunai menjadi non-tunai atau belum lunas hanya bisa dilakukan admin.',
                ], 403);
            }

            if (($changes['payment_method'] ?? 'cash') !== 'cash') {
                $changes['paid_amount'] = $transaction->total_amount;
                $changes['change_amount'] = 0;
            }
            $wasUnpaid = $transaction->payment_status === 'unpaid';
            $transaction->update($changes);

            // Unpaid invoice paid now: the cash goes into today's drawer. Any other change corrects how the
            // sale was recorded.
            if ($wasUnpaid && $transaction->payment_status === 'paid') {
                // Also recorded when non-cash (amount 0): the method may still be corrected to cash after this
                CashShift::cashMoved($transaction, CashShiftMovement::SETTLEMENT, $transaction->cashInDrawer());
            } elseif ($transaction->wasChanged(['payment_method', 'payment_status'])) {
                CashShift::paymentCorrected($transaction);
            }

            return response()->json([
                'success' => true,
                'payment_status' => $transaction->payment_status,
                'payment_method' => $transaction->payment_method,
                'paid_amount' => (float) $transaction->paid_amount,
                'change_amount' => (float) $transaction->change_amount,
            ]);
        });
    }

    /**
     * Kasir may only see their own sales (same rule as Transaction History).
     */
    private function ensureCanView(Transaction $transaction): void
    {
        if (Auth::user()->isKasir() && (int) $transaction->cashier_id !== (int) Auth::id()) {
            abort(404);
        }
    }
}
