<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\OutletStockTransaction;
use App\Models\OutletStocktakeItem;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OutletReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,low,safe'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);
        $status = $filters['status'] ?? 'all';
        $startDate = $filters['start_date'] ?? today()->startOfMonth()->toDateString();
        $endDate = $filters['end_date'] ?? today()->toDateString();
        if ($endDate < $startDate) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            ]);
        }
        $filters['start_date'] = $startDate;
        $filters['end_date'] = $endDate;

        $applyOutletFilters = function ($query) use ($filters, $status) {
            if ($filters['search'] ?? null) {
                $search = $filters['search'];
                $query->where(function ($builder) use ($search) {
                    $builder->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            }
            if ($status === 'low') {
                $query->whereHas('stocks', function ($stocks) {
                    $stocks->whereHas('product', function ($product) {
                        $product->whereColumn('outlet_stocks.quantity', '<=', 'products.minimum_stock');
                    });
                });
            } elseif ($status === 'safe') {
                $query->whereHas('stocks')
                    ->whereDoesntHave('stocks', function ($stocks) {
                        $stocks->whereHas('product', function ($product) {
                            $product->whereColumn('outlet_stocks.quantity', '<=', 'products.minimum_stock');
                        });
                    });
            }

            return $query;
        };
        $filteredOutletIds = function () use ($applyOutletFilters) {
            return $applyOutletFilters(Outlet::query())->select('id');
        };
        $query = $applyOutletFilters(Outlet::with(['stocks.product']))
            ->orderBy('name');
        $outlets = $query->paginate(15)->withQueryString();

        $startTimestamp = $startDate.' 00:00:00';
        $endTimestamp = $endDate.' 23:59:59';
        $periodTransactions = function () use ($filteredOutletIds, $startTimestamp, $endTimestamp) {
            return OutletStockTransaction::whereIn('outlet_id', $filteredOutletIds())
                ->whereBetween('transaction_date', [$startTimestamp, $endTimestamp]);
        };
        $periodStocktakeItems = function () use ($filteredOutletIds, $startDate, $endDate) {
            return OutletStocktakeItem::whereHas('stocktake', function ($query) use ($filteredOutletIds, $startDate, $endDate) {
                $query->whereIn('outlet_id', $filteredOutletIds())
                    ->whereBetween('stocktake_date', [$startDate, $endDate]);
            });
        };
        $summary = [
            'outlets' => Outlet::whereIn('id', $filteredOutletIds())->count(),
            'receipts' => $periodTransactions()->where('type', 'receipt')->count(),
            'returns' => $periodTransactions()->where('type', 'return')->count(),
            'stocktake_discrepancies' => $periodStocktakeItems()
                ->where('discrepancy', '>', 0)
                ->count(),
        ];

        $outletIds = $outlets->getCollection()->pluck('id');
        $transactionsByOutlet = OutletStockTransaction::with('product')
            ->whereIn('outlet_id', $outletIds)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get()
            ->groupBy('outlet_id');
        $stocktakeItemsByOutlet = OutletStocktakeItem::with(['product', 'stocktake'])
            ->whereHas('stocktake', function ($query) use ($outletIds, $startDate, $endDate) {
                $query->whereIn('outlet_id', $outletIds)
                    ->whereBetween('stocktake_date', [$startDate, $endDate]);
            })
            ->get()
            ->groupBy(fn (OutletStocktakeItem $item) => $item->stocktake->outlet_id);

        foreach ($outlets as $outlet) {
            $currentStocks = $outlet->stocks
                ->filter(fn ($stock) => $stock->product)
                ->keyBy('product_id');
            $transactions = $transactionsByOutlet->get($outlet->id, collect());
            $transactionsByProduct = $transactions->groupBy('product_id');
            $inPeriodTransactions = $transactions->filter(function ($transaction) use ($startDate, $endDate) {
                $date = $transaction->transaction_date->toDateString();

                return $date >= $startDate && $date <= $endDate;
            });
            $inPeriodByProduct = $inPeriodTransactions->groupBy('product_id');
            $stocktakeItems = $stocktakeItemsByOutlet->get($outlet->id, collect());
            $stocktakeItemsByProduct = $stocktakeItems->groupBy('product_id');
            $productIds = $currentStocks->keys()
                ->merge($inPeriodByProduct->keys())
                ->merge($stocktakeItemsByProduct->keys())
                ->unique();

            $reportItems = $productIds->map(function ($productId) use (
                $currentStocks,
                $transactionsByProduct,
                $inPeriodByProduct,
                $stocktakeItemsByProduct,
                $startDate,
                $endDate
            ) {
                $currentStock = $currentStocks->get($productId);
                $productTransactions = $transactionsByProduct->get($productId, collect());
                $periodTransactions = $inPeriodByProduct->get($productId, collect());
                $productStocktakes = $stocktakeItemsByProduct->get($productId, collect())
                    ->sortBy(fn ($item) => $item->stocktake->stocktake_date->toDateString());
                $previousTransaction = $productTransactions->filter(
                    fn ($transaction) => $transaction->transaction_date->toDateString() < $startDate
                )->last();
                $nextTransaction = $productTransactions->first(
                    fn ($transaction) => $transaction->transaction_date->toDateString() > $endDate
                );
                $firstPeriodTransaction = $periodTransactions->first();
                $lastPeriodTransaction = $periodTransactions->last();
                $lastStocktake = $productStocktakes->last();
                $openingStock = $firstPeriodTransaction?->stock_before
                    ?? $previousTransaction?->stock_after
                    ?? $nextTransaction?->stock_before
                    ?? $productStocktakes->first()?->opening_stock;
                $closingStock = $lastPeriodTransaction?->stock_after;
                if ($lastStocktake && (
                    ! $lastPeriodTransaction
                    || $lastStocktake->stocktake->stocktake_date->toDateString()
                        >= $lastPeriodTransaction->transaction_date->toDateString()
                )) {
                    $closingStock = $lastStocktake->closing_stock;
                }
                $closingStock ??= $previousTransaction?->stock_after
                    ?? $nextTransaction?->stock_before;

                if ($openingStock === null && $endDate >= today()->toDateString()) {
                    $openingStock = $currentStock?->quantity;
                }
                if ($closingStock === null && $endDate >= today()->toDateString()) {
                    $closingStock = $currentStock?->quantity;
                }

                $received = (int) $periodTransactions
                    ->where('type', 'receipt')
                    ->sum('quantity');
                $returned = (int) $periodTransactions
                    ->where('type', 'return')
                    ->sum('quantity');
                $used = $productStocktakes->isNotEmpty()
                    ? (int) $productStocktakes->sum('used_quantity')
                    : null;

                return [
                    'product' => $currentStock?->product
                        ?? $periodTransactions->first()?->product
                        ?? $productStocktakes->first()?->product,
                    'opening_stock' => $openingStock,
                    'received_quantity' => $received,
                    'returned_quantity' => $returned,
                    'used_quantity' => $used,
                    'closing_stock' => $closingStock,
                    'discrepancy' => (int) $productStocktakes->sum('discrepancy'),
                ];
            })->filter(fn ($item) => $item['product'] !== null)->sortBy(fn ($item) => $item['product']->name)->values();

            $outlet->setAttribute('report_items', $reportItems);
            $outlet->setAttribute('period_receipts', $inPeriodTransactions->where('type', 'receipt')->count());
            $outlet->setAttribute('period_returns', $inPeriodTransactions->where('type', 'return')->count());
        }

        return view('reports.outlets', compact('outlets', 'summary', 'status', 'filters'));
    }
}
