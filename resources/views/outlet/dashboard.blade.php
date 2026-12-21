@extends('layouts.outlet')
@section('title', 'Dashboard Outlet - MieTime')
@section('page-title', 'Dashboard Outlet')
@section('content')
@php
    $safeStockCount = $stocks->count() - $lowStocks->count();
    $warningStockCount = $lowStocks->count() - $criticalStocks->count();
    $totalStockCount = max(1, $stocks->count());
    $stockSegments = [
        ['label' => 'Stok aman', 'count' => $safeStockCount, 'class' => 'is-safe'],
        ['label' => 'Stok menipis', 'count' => $warningStockCount, 'class' => 'is-warning'],
        ['label' => 'Stok kritis', 'count' => $criticalStocks->count(), 'class' => 'is-critical'],
    ];
    $dashboardCards = [
        ['label' => 'Jenis Produk', 'value' => $stocks->count(), 'detail' => 'Produk aktif di outlet', 'icon' => 'package'],
        ['label' => 'Total Stok Outlet', 'value' => number_format($stocks->sum('quantity'), 0, ',', '.'), 'detail' => 'Unit tersedia', 'icon' => 'layers'],
        ['label' => 'Stok Menipis', 'value' => $lowStocks->count(), 'detail' => 'Perlu diperhatikan', 'icon' => 'alert', 'warning' => true],
        ['label' => 'Pesanan Menunggu', 'value' => $pendingOrders, 'detail' => 'Menunggu pemeriksaan', 'icon' => 'shopping-cart'],
    ];
@endphp

<nav class="dashboard-breadcrumb" aria-label="Breadcrumb"><span>Dashboard</span><span aria-hidden="true">›</span><span>{{ $outlet->branch_display_name }}</span></nav>
@include('components.dashboard-welcome', [
    'eyebrow' => 'RINGKASAN OPERASIONAL OUTLET',
    'name' => auth()->user()->name,
    'description' => 'Pantau persediaan dan aktivitas operasional outlet Anda.',
])

<section class="overview-stats" aria-label="Statistik outlet">
    @foreach ($dashboardCards as $card)
        <article class="overview-stat {{ ($card['warning'] ?? false) ? 'is-warning' : '' }}">
            <span class="overview-stat-icon" aria-hidden="true"><svg class="interface-icon"><use href="#icon-{{ $card['icon'] }}"/></svg></span>
            <span class="overview-stat-label">{{ $card['label'] }}</span>
            <strong>{{ $card['value'] }}</strong>
            <small>{{ $card['detail'] }}</small>
        </article>
    @endforeach
</section>

<section class="overview-grid overview-primary-grid">
    <article class="overview-panel">
        <div class="overview-panel-heading"><div><h3>Kondisi Persediaan Outlet</h3><p>{{ $stocks->count() }} jenis produk aktif.</p></div></div>
        <div class="overview-stock-total"><strong>{{ number_format($stocks->sum('quantity'), 0, ',', '.') }}</strong><span>unit stok tersedia</span></div>
        <div class="overview-stock-bar" role="img" aria-label="{{ $safeStockCount }} aman, {{ $warningStockCount }} menipis, {{ $criticalStocks->count() }} kritis">
            @foreach ($stockSegments as $segment)
                <span class="{{ $segment['class'] }}" style="width: {{ $segment['count'] / $totalStockCount * 100 }}%"></span>
            @endforeach
        </div>
        <div class="overview-stock-legend">
            @foreach ($stockSegments as $segment)
                <div><span class="overview-stock-dot {{ $segment['class'] }}"></span><span>{{ $segment['label'] }}</span><strong>{{ $segment['count'] }}</strong></div>
            @endforeach
        </div>
    </article>

    <article class="overview-panel">
        <div class="overview-panel-heading"><div><h3>Status Pemesanan</h3><p>Proses pesanan dan penerimaan.</p></div></div>
        <div class="overview-summary-list">
            <div class="overview-summary-row"><span>Pesanan menunggu</span><span class="overview-badge is-warning">{{ $pendingOrders }}</span></div>
            <div class="overview-summary-row"><span>Pesanan diproses</span><span class="overview-badge is-neutral">{{ $processingOrders }}</span></div>
            <div class="overview-summary-row"><span>Distribusi dalam pengiriman</span><span class="overview-badge is-neutral">{{ $inTransitOrders }}</span></div>
            <div class="overview-summary-row"><span>Menunggu validasi penerimaan</span><span class="overview-badge is-warning">{{ $pendingReceipts }}</span></div>
        </div>
    </article>
</section>

<section class="overview-grid overview-secondary-grid">
    <article class="overview-panel">
        <div class="overview-panel-heading">
            <div><h3>Peringatan Stok Outlet</h3><p>{{ $lowStocks->count() }} produk berada pada atau di bawah minimum.</p></div>
            <a class="overview-link" href="{{ route('outlet.stocks.index') }}">Lihat Semua</a>
        </div>
        <div class="overview-compact-list">
            @forelse ($lowStocks->take(3) as $stock)
                <div class="overview-list-row">
                    <div><strong>{{ $stock->product->name }}</strong><small>Minimum {{ number_format($stock->product->minimum_stock, 0, ',', '.') }} {{ $stock->product->unit }}</small></div>
                    <div class="overview-row-value"><strong>{{ number_format($stock->quantity, 0, ',', '.') }} {{ $stock->product->unit }}</strong><span class="overview-badge {{ $criticalStocks->contains('id', $stock->id) ? 'is-critical' : 'is-warning' }}">{{ $criticalStocks->contains('id', $stock->id) ? 'Kritis' : 'Menipis' }}</span></div>
                </div>
            @empty
                <p class="overview-empty">Tidak ada stok menipis.</p>
            @endforelse
        </div>
    </article>

    <article class="overview-panel">
        <div class="overview-panel-heading"><div><h3>Aktivitas Terbaru Outlet</h3><p>Pemesanan, penerimaan, retur, dan stok opname.</p></div></div>
        <div class="overview-compact-list">
            @forelse ($recentActivities as $activity)
                <a class="overview-list-row overview-activity-row" href="{{ $activity['url'] }}">
                    <div><strong>{{ $activity['title'] }}</strong><small>{{ $activity['detail'] }}</small></div>
                    <time>{{ $activity['date']->format('d/m H:i') }}</time>
                </a>
            @empty
                <p class="overview-empty">Belum ada aktivitas terbaru.</p>
            @endforelse
        </div>
    </article>
</section>
@endsection
