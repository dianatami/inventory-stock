<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletOrder;
use App\Models\OutletReceipt;
use App\Models\OutletReturn;
use App\Models\Product;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LowStockNotificationService;

class DashboardController extends Controller
{
    public function __invoke(LowStockNotificationService $notifications)
    {
        $notifications->sync();
        $role = auth()->user()->role;
        $metrics = [
            'products' => Product::count(),
            'stock' => Product::sum('stock'),
            'low_stock' => Product::where('is_active', true)
                ->whereColumn('stock', '<=', 'minimum_stock')
                ->count(),
            'today_in' => StockTransaction::where('type', 'in')
                ->whereDate('transaction_date', today())
                ->count(),
            'today_out' => StockTransaction::where('type', 'out')
                ->whereDate('transaction_date', today())
                ->count(),
            'suppliers' => Supplier::count(),
            'users' => User::count(),
            'categories' => Category::count(),
            'active_outlets' => Outlet::where('is_active', true)->count(),
            'pending_orders' => in_array($role, ['Manager', 'Admin Prolog'], true)
                ? OutletOrder::where('status', 'requested')->count()
                : 0,
            'dispatched_orders' => in_array($role, ['Manager', 'Admin Prolog'], true)
                ? OutletOrder::where('status', 'dispatched')->count()
                : 0,
            'total_distributions' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletOrder::whereNotNull('dispatched_at')->count()
                : 0,
            'in_transit_distributions' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletOrder::where('status', 'dispatched')->count()
                : 0,
            'pending_receipts' => in_array($role, ['Manager', 'Admin Prolog'], true)
                ? OutletReceipt::where('status', 'submitted')->count()
                : 0,
            'approved_orders' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletOrder::where('status', 'approved')->count()
                : 0,
            'pending_returns' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletReturn::where('status', 'requested')->count()
                : 0,
            'active_returns' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletReturn::whereIn('status', ['approved', 'dispatched'])->count()
                : 0,
            'returns_today' => in_array($role, ['Manager', 'Kepala Logistik'], true)
                ? OutletReturn::where('status', 'verified')->whereDate('verified_at', today())->count()
                : 0,
        ];

        $monthlyTransactions = collect(range(5, 0))
            ->map(function (int $monthsAgo) {
                $month = now()->startOfMonth()->subMonths($monthsAgo);
                $counts = StockTransaction::whereBetween('transaction_date', [
                    $month->copy(),
                    $month->copy()->endOfMonth(),
                ])->selectRaw(
                    'SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as incoming, '
                    .'SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as outgoing',
                    ['in', 'out']
                )->first();
                $distributions = in_array(auth()->user()->role, ['Manager', 'Kepala Logistik'], true)
                    ? OutletOrder::whereNotNull('dispatched_at')
                        ->whereBetween('dispatched_at', [$month->copy(), $month->copy()->endOfMonth()])
                        ->count()
                    : 0;

                return [
                    'label' => $month->locale('id')->translatedFormat('M'),
                    'incoming' => (int) ($counts->incoming ?? 0),
                    'outgoing' => (int) ($counts->outgoing ?? 0),
                    'distributions' => $distributions,
                ];
            });

        $chartMax = max(1, $monthlyTransactions->max(
            fn (array $month) => max($month['incoming'], $month['outgoing'], $month['distributions'])
        ));

        $recentStockTransactions = StockTransaction::with('product')
            ->whereIn('type', ['in', 'out'])
            ->latest('transaction_date')
            ->latest('id')
            ->limit(3)
            ->get();

        $lowStockProducts = Product::with('category')
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->orderBy('stock')
            ->limit(3)
            ->get();
        $newOrders = $role === 'Admin Prolog'
            ? OutletOrder::with('outlet', 'items.product')
                ->where('status', 'requested')
                ->latest()
                ->limit(3)
                ->get()
            : collect();
        $newOrdersCount = $role === 'Admin Prolog'
            ? OutletOrder::where('status', 'requested')->count()
            : 0;
        $recentReturns = in_array($role, ['Manager', 'Kepala Logistik'], true)
            ? OutletReturn::with('outlet')
                ->latest()
                ->limit(3)
                ->get()
            : collect();
        $recentDistributions = in_array($role, ['Manager', 'Kepala Logistik'], true)
            ? OutletOrder::with('outlet')
                ->whereIn('status', ['dispatched', 'receipt_submitted', 'completed'])
                ->latest('dispatched_at')
                ->limit(3)
                ->get()
            : collect();
        $recentActivities = collect();
        foreach ($recentStockTransactions as $transaction) {
            $recentActivities->push([
                'title' => $transaction->type === 'in' ? 'Barang masuk' : 'Barang keluar',
                'detail' => ($transaction->product?->name ?? 'Produk')
                    .' · '.number_format($transaction->quantity, 0, ',', '.')
                    .' '.($transaction->product?->unit ?? ''),
                'date' => $transaction->transaction_date,
                'url' => route($transaction->type === 'in' ? 'stock-in.index' : 'stock-out.index'),
            ]);
        }
        foreach ($recentDistributions as $distribution) {
            $recentActivities->push([
                'title' => $distribution->status === 'completed' ? 'Distribusi selesai' : 'Distribusi berjalan',
                'detail' => $distribution->order_number.' · '.($distribution->outlet?->name ?? 'Outlet'),
                'date' => $distribution->dispatched_at ?? $distribution->updated_at,
                'url' => route('distributions.index'),
            ]);
        }
        foreach ($recentReturns as $return) {
            $recentActivities->push([
                'title' => match ($return->status) {
                    'verified' => 'Retur diverifikasi',
                    'approved', 'dispatched' => 'Retur diproses',
                    'rejected' => 'Retur ditolak',
                    default => 'Retur diajukan',
                },
                'detail' => $return->return_number.' · '.($return->outlet?->name ?? 'Outlet'),
                'date' => $return->updated_at,
                'url' => route('warehouse.returns.index'),
            ]);
        }
        $recentActivities = $recentActivities->sortByDesc('date')->take(3)->values();

        return view('dashboard', compact(
            'role',
            'metrics',
            'monthlyTransactions',
            'chartMax',
            'lowStockProducts',
            'newOrders',
            'newOrdersCount',
            'recentReturns',
            'recentDistributions',
            'recentActivities'
        ));
    }
}
