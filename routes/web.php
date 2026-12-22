<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LogisticsRequestController;
use App\Http\Controllers\LowStockController;
use App\Http\Controllers\MasterDataActivityController;
use App\Http\Controllers\OrderManagementController;
use App\Http\Controllers\OutletController;
use App\Http\Controllers\OutletOrderRecapController;
use App\Http\Controllers\OutletPortalController;
use App\Http\Controllers\OutletReportController;
use App\Http\Controllers\OutletReturnManagementController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\StockTransactionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserManagementController;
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

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.process');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::get('/home', function (\Illuminate\Http\Request $request) {
    $destination = $request->user()->role === 'User Outlet'
        ? route('outlet.dashboard')
        : route('dashboard');

    return redirect()->to($destination);
})->middleware('auth')->name('home');

Route::middleware(['auth', 'role:Manager,Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/reports/stock', [StockReportController::class, 'index'])
        ->name('reports.stock');
    Route::get('/settings', [SettingsController::class, 'index'])
        ->name('settings.index');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])
        ->name('settings.profile.update');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::resource('categories', CategoryController::class)->except(['show']);
    Route::get('/master-data-activities', [MasterDataActivityController::class, 'index'])
        ->name('master-data-activities.index');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::get('/reports/daily', [StockReportController::class, 'daily'])
        ->name('reports.daily');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::get('/statistics', [StatisticsController::class, 'index'])
        ->name('statistics.index');
});

Route::middleware(['auth', 'role:Manager'])->group(function () {
    Route::get('/outlet-orders/recap', [OutletOrderRecapController::class, 'index'])
        ->name('orders.recap.index');
    Route::get('/outlet-orders/recap/{order}', [OutletOrderRecapController::class, 'show'])
        ->name('orders.recap.show');
});

Route::middleware(['auth', 'role:Manager,Kepala Logistik'])->group(function () {
    Route::get('/reports/outlets', [OutletReportController::class, 'index'])
        ->name('reports.outlets');
});

Route::middleware(['auth', 'role:Manager'])->group(function () {
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])
        ->name('settings.password.update');
});

Route::middleware(['auth', 'role:Manager'])->group(function () {
    Route::resource('outlets', OutletController::class)->except(['show']);
    Route::resource('users', UserManagementController::class)
        ->except(['show']);

    Route::patch(
        '/users/{user}/toggle-status',
        [UserManagementController::class, 'toggleStatus']
    )->name('users.toggle-status');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::resource('suppliers', SupplierController::class)->except(['show']);
    Route::resource('products', ProductController::class)->except(['show']);
});

Route::middleware(['auth', 'role:Manager,Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/notifications', [LowStockController::class, 'index'])
        ->name('notifications.low-stock');
    Route::get('/notifications/low-stock', fn () => redirect()->route('notifications.low-stock'))
        ->name('notifications.low-stock.legacy');
    Route::get('/notifications/feed', [LowStockController::class, 'feed'])
        ->name('notifications.feed');
    Route::get('/notifications/stock-alerts', [LowStockController::class, 'stockAlerts'])
        ->middleware('role:Kepala Logistik')
        ->name('notifications.stock-alerts');
    Route::patch('/notifications/{notification}/read', [LowStockController::class, 'markRead'])
        ->name('notifications.read');
    Route::patch('/notifications/activity/{notification}/read', [LowStockController::class, 'markActivityRead'])
        ->name('notifications.activity.read');
    Route::post('/notifications/read-all', [LowStockController::class, 'markAllRead'])
        ->name('notifications.read-all');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/warehouse/orders', [OrderManagementController::class, 'index'])
        ->name('warehouse.orders.index');
});

Route::middleware(['auth', 'role:Admin Prolog'])->group(function () {
    Route::patch('/warehouse/orders/{order}/review', [OrderManagementController::class, 'review'])
        ->name('warehouse.orders.review');
});

Route::middleware(['auth', 'role:Kepala Logistik'])->group(function () {
    Route::post('/warehouse/orders/{order}/dispatch', [OrderManagementController::class, 'dispatch'])
        ->name('warehouse.orders.dispatch');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::get('/warehouse/receipts', [OrderManagementController::class, 'receipts'])
        ->name('warehouse.receipts.index');
});

Route::middleware(['auth', 'role:Admin Prolog'])->group(function () {
    Route::post('/warehouse/receipts/{receipt}/validate', [OrderManagementController::class, 'validateReceipt'])
        ->name('warehouse.receipts.validate');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/distributions', [OrderManagementController::class, 'distributions'])
        ->name('distributions.index');
    Route::get('/distributions/{order}/waybill', [OrderManagementController::class, 'waybill'])
        ->name('distributions.waybill');
    Route::get('/stock-in', [StockTransactionController::class, 'stockIn'])
        ->name('stock-in.index');
    Route::get('/stock-in/create', [StockTransactionController::class, 'createStockIn'])
        ->name('stock-in.create');
    Route::post('/stock-in', [StockTransactionController::class, 'storeStockIn'])
        ->name('stock-in.store');

    Route::get('/stock-out', [StockTransactionController::class, 'stockOut'])
        ->name('stock-out.index');
    Route::get('/stock-out/create', [StockTransactionController::class, 'createStockOut'])
        ->name('stock-out.create');
    Route::post('/stock-out', [StockTransactionController::class, 'storeStockOut'])
        ->name('stock-out.store');

    Route::get('/stock-mutations', [OrderManagementController::class, 'distributions'])
        ->name('stock-mutations.index');
});

Route::middleware(['auth', 'role:Kepala Logistik'])->group(function () {
    Route::get('/logistics-requests/create', [LogisticsRequestController::class, 'create'])
        ->name('logistics-requests.create');
    Route::post('/logistics-requests', [LogisticsRequestController::class, 'store'])
        ->name('logistics-requests.store');
});

Route::middleware(['auth', 'role:Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/logistics-requests', [LogisticsRequestController::class, 'index'])
        ->name('logistics-requests.index');
    Route::get('/logistics-requests/{logisticsRequest}', [LogisticsRequestController::class, 'show'])
        ->name('logistics-requests.show');
});

Route::middleware(['auth', 'role:Admin Prolog'])->group(function () {
    Route::patch('/logistics-requests/{logisticsRequest}/status', [LogisticsRequestController::class, 'updateStatus'])
        ->name('logistics-requests.status');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog,Kepala Logistik'])->group(function () {
    Route::get('/warehouse/returns', [OutletReturnManagementController::class, 'index'])
        ->name('warehouse.returns.index');
    Route::get('/warehouse/returns/{return}/evidence', [OutletReturnManagementController::class, 'evidence'])
        ->name('warehouse.returns.evidence');
});

Route::middleware(['auth', 'role:Manager,Kepala Logistik'])->group(function () {
    Route::patch('/warehouse/returns/{return}/review', [OutletReturnManagementController::class, 'review'])
        ->name('warehouse.returns.review');
});

Route::middleware(['auth', 'role:Kepala Logistik'])->group(function () {
    Route::post('/warehouse/returns/{return}/pickup', [OutletReturnManagementController::class, 'pickup'])
        ->name('warehouse.returns.pickup');
});

Route::middleware(['auth', 'role:Manager,Admin Prolog'])->group(function () {
    Route::post('/warehouse/returns/{return}/verify', [OutletReturnManagementController::class, 'verify'])
        ->name('warehouse.returns.verify');
});

Route::middleware(['auth', 'role:User Outlet'])->prefix('outlet')->name('outlet.')->group(function () {
    Route::get('/dashboard', [OutletPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/stocks', [OutletPortalController::class, 'stocks'])->name('stocks.index');
    Route::get('/orders', [OutletPortalController::class, 'orders'])->name('orders.index');
    Route::get('/orders/create', [OutletPortalController::class, 'createOrder'])->name('orders.create');
    Route::post('/orders', [OutletPortalController::class, 'storeOrder'])->name('orders.store');
    Route::post('/orders/{order}/receipt', [OutletPortalController::class, 'submitReceipt'])
        ->name('orders.receipt');
    Route::get('/returns', [OutletPortalController::class, 'returns'])->name('returns.index');
    Route::get('/returns/create', [OutletPortalController::class, 'createReturn'])->name('returns.create');
    Route::post('/returns', [OutletPortalController::class, 'storeReturn'])->name('returns.store');
    Route::get('/returns/{return}/evidence', [OutletReturnManagementController::class, 'evidence'])
        ->name('returns.evidence');
    Route::get('/stocktake', [OutletPortalController::class, 'stocktake'])->name('stocktake');
    Route::post('/stocktake', [OutletPortalController::class, 'storeStocktake'])->name('stocktake.store');
    Route::get('/usage', [OutletPortalController::class, 'usage'])->name('usage.index');
});
