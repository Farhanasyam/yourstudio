<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

use App\Http\Controllers\RegisterController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockInController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\TransactionHistoryController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\InvoiceSettingController;
use App\Http\Controllers\StockCardController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\SqlImportController;
use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\StockLocationController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\ShopeeController;

            

Route::get('/', function () {return redirect('/dashboard');})->middleware('auth');
	Route::get('/register', [RegisterController::class, 'create'])->middleware('guest')->name('register');
	Route::post('/register', [RegisterController::class, 'store'])->middleware('guest')->name('register.perform');
	Route::get('/login', [LoginController::class, 'show'])->middleware('guest')->name('login');
	Route::post('/login', [LoginController::class, 'login'])->middleware('guest')->name('login.perform');
	Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware(['auth', 'approved']);

// Routes for all approved users (Basic authenticated routes)
Route::group(['middleware' => ['auth', 'approved', 'prevent.back']], function () {
	// User guide: how to use each feature, filtered by the user's role
	Route::view('/panduan', 'pages.guide.index')->name('guide.index');
	Route::get('/profile', [UserProfileController::class, 'show'])->name('profile');
	Route::post('/profile', [UserProfileController::class, 'update'])->name('profile.update');
	Route::post('logout', [LoginController::class, 'logout'])->name('logout');
});

// Routes for Super Admin Only
Route::group(['middleware' => ['auth', 'superadmin', 'prevent.back']], function () {
	// User Management Routes
	Route::resource('user-management', UserManagementController::class)->parameters(['user-management' => 'user']);
	Route::post('/user-management/{user}/approve', [UserManagementController::class, 'approve'])->name('user-management.approve');
	Route::post('/user-management/{user}/reject', [UserManagementController::class, 'reject'])->name('user-management.reject');
	Route::post('/user-management/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('user-management.toggle-status');
	
	// Reports Routes
	Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
	Route::get('/reports/create', [ReportController::class, 'create'])->name('reports.create');
	Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
	Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
	Route::delete('/reports/{report}', [ReportController::class, 'destroy'])->name('reports.destroy');

	// Invoice texts
	Route::get('/invoice-settings', [InvoiceSettingController::class, 'index'])->name('invoice-settings.index');
	Route::put('/invoice-settings', [InvoiceSettingController::class, 'update'])->name('invoice-settings.update');

	// Audit log (read only)
	Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

	// Import an .sql file of item data (prices etc.)
	Route::get('/sql-import', [SqlImportController::class, 'index'])->name('sql-import.index');
	Route::post('/sql-import', [SqlImportController::class, 'store'])->name('sql-import.store');
	Route::get('/sql-import/files/{file}', [SqlImportController::class, 'download'])->name('sql-import.download');
});

// Routes for Admin and Super Admin (Inventory Management)
Route::group(['middleware' => ['auth', 'approved', 'admin', 'prevent.back']], function () {
	// Categories CRUD Routes - Admin only
	Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
	Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
	Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
	Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
	Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
	Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
	Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
	
	// Items CRUD Routes - Admin only
	Route::get('/items', [ItemController::class, 'index'])->name('items.index');
	Route::get('/items/create', [ItemController::class, 'create'])->name('items.create');
	Route::post('/items', [ItemController::class, 'store'])->name('items.store');
	Route::get('/items/import', [ItemController::class, 'showImport'])->name('items.import.show');
	Route::post('/items/import', [ItemController::class, 'import'])->name('items.import');
	Route::get('/items/{item}/print-barcode', [BarcodeController::class, 'legacyItemPrint'])->name('barcodes.print-select');

	Route::get('/items/{item}', [ItemController::class, 'show'])->name('items.show');
	Route::get('/items/{item}/edit', [ItemController::class, 'edit'])->name('items.edit');
	Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
	Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
	
	// Suppliers CRUD Routes - Admin only
	Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
	Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
	Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
	Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
	Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
	Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
	Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
	
	// Stock In CRUD Routes - Admin only
	Route::get('/stock-in', [StockInController::class, 'index'])->name('stock-in.index');
	Route::get('/stock-in/create', [StockInController::class, 'create'])->name('stock-in.create');
	Route::post('/stock-in', [StockInController::class, 'store'])->name('stock-in.store');
	Route::get('/stock-in/{stockIn}', [StockInController::class, 'show'])->name('stock-in.show');
	Route::get('/stock-in/{stockIn}/edit', [StockInController::class, 'edit'])->name('stock-in.edit');
	Route::put('/stock-in/{stockIn}', [StockInController::class, 'update'])->name('stock-in.update');
	Route::delete('/stock-in/{stockIn}', [StockInController::class, 'destroy'])->name('stock-in.destroy');
	
	// Opname and corrections of any place, on one form
	Route::get('/stock-opname', [StockOpnameController::class, 'create'])->name('stock-opname.create');
	Route::post('/stock-opname', [StockOpnameController::class, 'store'])->name('stock-opname.store');

	// Records of shop floor corrections (made on the opname form above)
	Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
	Route::redirect('/stock-adjustments/create', '/stock-opname');
	Route::get('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'show'])->name('stock-adjustments.show');
	Route::get('/stock-adjustments/{stockAdjustment}/edit', [StockAdjustmentController::class, 'edit'])->name('stock-adjustments.edit');
	Route::put('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'update'])->name('stock-adjustments.update');
	Route::delete('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'destroy'])->name('stock-adjustments.destroy');
	
	// Kartu stok: every stock movement, or one item's card with ?item_id=
	Route::get('/stock-card', [StockCardController::class, 'index'])->name('stock-card.index');

	// Stock per place: gudang atas, toko (offline) and online
	Route::get('/stock-locations', [StockLocationController::class, 'index'])->name('stock-locations.index');
	Route::get('/stock-locations/movements', [StockLocationController::class, 'movements'])->name('stock-locations.movements');
	Route::redirect('/stock-locations/adjust', '/stock-opname');
	// Fresh items for the scan box of the stock forms
	Route::get('/stock-locations/items', [StockLocationController::class, 'items'])->name('stock-locations.items');

	// Moving stock between places (e.g. gudang atas -> toko / online)
	Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
	Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('stock-transfers.create');
	Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
	Route::delete('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'destroy'])->name('stock-transfers.destroy');

	// Shopee sales: API sync or export import, taken off the online stock
	Route::get('/shopee', [ShopeeController::class, 'index'])->name('shopee.index');
	Route::get('/shopee/connect', [ShopeeController::class, 'connect'])->name('shopee.connect');
	Route::get('/shopee/callback', [ShopeeController::class, 'callback'])->name('shopee.callback');
	Route::post('/shopee/disconnect', [ShopeeController::class, 'disconnect'])->name('shopee.disconnect');
	Route::post('/shopee/sync', [ShopeeController::class, 'sync'])->name('shopee.sync');
	Route::post('/shopee/import', [ShopeeController::class, 'import'])->name('shopee.import');
	Route::post('/shopee/rematch', [ShopeeController::class, 'rematch'])->name('shopee.rematch');

	// Barcode Management Routes (Admin and Super Admin only)
	Route::post('/barcodes/generate', [BarcodeController::class, 'generate'])->name('barcodes.generate');
	Route::post('/barcodes/assign', [BarcodeController::class, 'assign'])->name('barcodes.assign');
	Route::delete('/barcodes/{barcode}', [BarcodeController::class, 'destroy'])->name('barcodes.destroy');
	// Old pages (create / bulk generate / edit) now live on the Barcode page
	Route::get('/barcodes/create', [BarcodeController::class, 'legacyIndex'])->name('barcodes.create');
	Route::get('/barcodes/bulk-generate', [BarcodeController::class, 'legacyIndex'])->name('barcodes.bulk-generate-form');
	Route::get('/barcodes/{barcode}/edit', [BarcodeController::class, 'legacyShow'])->name('barcodes.edit');
});

// Routes for Kasir, Admin, and Super Admin (Sales and Barcode viewing)
Route::group(['middleware' => ['auth', 'approved', 'prevent.back']], function () {
	// Sales summary (tab of Riwayat Transaksi)
	Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
	Route::get('/sales/{sale}', fn ($sale) => redirect()->route('transaction-history.show', $sale))->whereNumber('sale'); // old links
	
	// Barcode Routes (View and Search for all)
	Route::get('/barcodes', [BarcodeController::class, 'index'])->name('barcodes.index');
	Route::post('/barcodes/search', [BarcodeController::class, 'search'])->name('barcodes.search');
	Route::get('/barcodes/labels', [BarcodeController::class, 'labels'])->name('barcodes.labels');
	Route::get('/barcodes/{barcode}', [BarcodeController::class, 'legacyShow'])->name('barcodes.show');
	Route::get('/barcodes/{barcode}/print', [BarcodeController::class, 'legacyBarcodePrint'])->name('barcodes.print');
	
	// Kasir Routes
	Route::get('/kasir', [KasirController::class, 'index'])->name('kasir.index');
	Route::post('/kasir/search-barcode', [KasirController::class, 'searchByBarcode'])->name('kasir.search-barcode');
	Route::get('/kasir/catalog', [KasirController::class, 'catalog'])->name('kasir.catalog');
	Route::post('/kasir/transaction', [KasirController::class, 'store'])->name('kasir.store');
	Route::get('/kasir/receipt/{transaction}', [KasirController::class, 'receipt'])->name('kasir.receipt');
	Route::get('/kasir/invoice/{transaction}', [KasirController::class, 'invoice'])->name('kasir.invoice');
	Route::post('/kasir/invoice/{transaction}/payment', [KasirController::class, 'updateInvoicePayment'])->name('kasir.invoice.payment');
	
	// Cashier shifts (a kasir sees only their own)
	Route::get('/shifts', [CashShiftController::class, 'index'])->name('shifts.index');
	Route::post('/shifts', [CashShiftController::class, 'store'])->name('shifts.store');
	Route::get('/shifts/{shift}', [CashShiftController::class, 'show'])->name('shifts.show');
	Route::post('/shifts/{shift}/close', [CashShiftController::class, 'close'])->name('shifts.close');

	// Transaction History Routes
	Route::get('/transaction-history', [TransactionHistoryController::class, 'index'])->name('transaction-history.index');
	Route::get('/transaction-history/{transaction}', [TransactionHistoryController::class, 'show'])->name('transaction-history.show');
	Route::get('/transaction-history-export', [TransactionHistoryController::class, 'export'])->name('transaction-history.export');
	Route::get('/api/recent-transactions', [TransactionHistoryController::class, 'getRecentTransactions'])->name('api.recent-transactions');
	Route::post('/transaction-history/bulk-delete', [TransactionHistoryController::class, 'bulkDelete'])->name('transaction-history.bulk-delete');
	Route::post('/transaction-history/delete-all-in-database', [TransactionHistoryController::class, 'deleteAllInDatabase'])->middleware('throttle:5,1')->name('transaction-history.delete-all-in-database');
	
	// Search Routes
	Route::get('/api/search/global', [SearchController::class, 'globalSearch'])->name('api.search.global');
	Route::get('/api/search/items', [SearchController::class, 'quickItemSearch'])->name('api.search.items');
});

// Notification routes - untuk semua user yang sudah disetujui
Route::group(['middleware' => ['auth', 'approved']], function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/mark-read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/{id}/mark-read-ajax', [NotificationController::class, 'markAsReadAjax'])->name('notifications.mark-read-ajax');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::get('/api/notifications/unread-count', [NotificationController::class, 'getUnreadCount'])->name('api.notifications.unread-count');
    Route::get('/api/notifications', [NotificationController::class, 'getNotifications'])->name('api.notifications');
});

// System Settings routes (Admin and Super Admin only)
Route::group(['middleware' => ['auth', 'approved', 'admin']], function () {
    // Cancel a sale and return its items to stock
    Route::post('/transaction-history/{transaction}/cancel', [TransactionHistoryController::class, 'cancel'])->name('transaction-history.cancel');

    Route::get('/settings', [SystemSettingController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SystemSettingController::class, 'update'])->name('settings.update');
    Route::get('/settings/{key}', [SystemSettingController::class, 'getValue'])->name('settings.get');
});


