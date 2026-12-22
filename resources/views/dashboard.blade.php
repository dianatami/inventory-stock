@extends('layouts.app')

@section('title', 'Dashboard - MieTime Logistik')
@section('page-title', 'Dashboard')

@section('content')
    @php
        $dashboardCards = match ($role) {
            'Manager' => [
                ['key' => 'products', 'label' => 'Total Produk', 'detail' => 'Produk terdaftar', 'icon' => 'package'],
                ['key' => 'stock', 'label' => 'Total Stok', 'detail' => 'Unit inventori', 'icon' => 'layers'],
                ['key' => 'low_stock', 'label' => 'Stok Menipis', 'detail' => 'Perlu diperhatikan', 'icon' => 'alert', 'warning' => true],
                ['key' => 'active_outlets', 'label' => 'Outlet Aktif', 'detail' => 'Lokasi operasional', 'icon' => 'dashboard'],
            ],
            'Admin Prolog' => [
                ['key' => 'products', 'label' => 'Produk Gudang', 'detail' => 'Produk terdaftar', 'icon' => 'package'],
                ['key' => 'stock', 'label' => 'Total Stok Gudang', 'detail' => 'Unit inventori', 'icon' => 'layers'],
                ['key' => 'low_stock', 'label' => 'Stok Menipis', 'detail' => 'Perlu diperhatikan', 'icon' => 'alert', 'warning' => true],
                ['key' => 'today_in', 'label' => 'Barang Masuk Hari Ini', 'detail' => 'Transaksi tercatat', 'icon' => 'arrow-down'],
            ],
            'Kepala Logistik' => [
                ['key' => 'total_distributions', 'label' => 'Total Distribusi', 'detail' => 'Sudah dikirim', 'icon' => 'truck'],
                ['key' => 'in_transit_distributions', 'label' => 'Dalam Pengiriman', 'detail' => 'Menunggu penerimaan', 'icon' => 'arrow-up'],
                ['key' => 'pending_returns', 'label' => 'Retur Menunggu', 'detail' => 'Perlu keputusan', 'icon' => 'rotate', 'warning' => true],
            ],
            default => [],
        };
        $welcomeDescription = match ($role) {
            'Admin Prolog' => 'Pantau persediaan gudang dan aktivitas transaksi stok.',
            'Kepala Logistik' => 'Pantau aktivitas distribusi dan pengelolaan retur.',
            default => 'Pantau kondisi inventori, aktivitas perusahaan, dan performa distribusi.',
        };
        $summaryItems = match ($role) {
            'Manager' => [
                ['label' => 'Distribusi dalam proses', 'value' => $metrics['in_transit_distributions']],
                ['label' => 'Pesanan menunggu', 'value' => $metrics['pending_orders']],
                ['label' => 'Retur menunggu keputusan', 'value' => $metrics['pending_returns']],
            ],
            'Admin Prolog' => [
                ['label' => 'Pesanan outlet perlu diproses', 'value' => $metrics['pending_orders']],
                ['label' => 'Distribusi sedang diproses', 'value' => $metrics['dispatched_orders']],
                ['label' => 'Barang masuk hari ini', 'value' => $metrics['today_in']],
            ],
            'Kepala Logistik' => [
                ['label' => 'Distribusi perlu ditindaklanjuti', 'value' => $metrics['in_transit_distributions']],
                ['label' => 'Pengajuan retur menunggu', 'value' => $metrics['pending_returns']],
            ],
            default => [
                ['label' => 'Distribusi perlu ditindaklanjuti', 'value' => $metrics['in_transit_distributions']],
                ['label' => 'Penerimaan menunggu konfirmasi', 'value' => $metrics['pending_receipts']],
                ['label' => 'Pengajuan retur menunggu', 'value' => $metrics['pending_returns']],
            ],
        };
    @endphp

    <nav class="dashboard-breadcrumb" aria-label="Breadcrumb"><span>Dashboard</span><span aria-hidden="true">›</span><span>{{ $role }}</span></nav>
    @if ($newOrders->isNotEmpty())
        <dialog class="dashboard-order-modal" data-order-notification>
            <div class="dashboard-order-modal-content">
                <button type="button" class="dashboard-order-modal-close" data-close-order-notification aria-label="Tutup"><svg class="interface-icon" aria-hidden="true"><use href="#icon-close"/></svg></button>
                <span class="dashboard-order-modal-label">PESANAN BARU DARI OUTLET</span>
                <h2>{{ $newOrdersCount }} pesanan menunggu pemeriksaan</h2>
                <p>Ada pesanan outlet yang belum diperiksa dan disetujui.</p>
                <div class="dashboard-order-modal-list">
                    @foreach ($newOrders as $order)
                        <div>
                            <strong>{{ $order->outlet->name }}</strong>
                            <span>{{ $order->order_number }} · {{ $order->items->count() }} produk</span>
                        </div>
                        @if ($newOrdersCount > $newOrders->count())
                            <p>Menampilkan {{ $newOrders->count() }} pesanan terbaru.</p>
                        @endif
                    @endforeach
                </div>
                <a href="{{ route('warehouse.orders.index', ['status' => 'requested']) }}" class="btn btn-primary">Periksa Pesanan</a>
            </div>
        </dialog>
    @endif

    @include('components.dashboard-welcome', [
        'name' => auth()->user()->name,
        'description' => $welcomeDescription,
    ])

    <section class="overview-stats" aria-label="Statistik utama">
        @foreach ($dashboardCards as $card)
            <article class="overview-stat {{ ($card['warning'] ?? false) ? 'is-warning' : '' }}">
                <span class="overview-stat-icon" aria-hidden="true"><svg class="interface-icon"><use href="#icon-{{ $card['icon'] }}"/></svg></span>
                <span class="overview-stat-label">{{ $card['label'] }}</span>
                <strong>{{ number_format($metrics[$card['key']], 0, ',', '.') }}</strong>
                <small>{{ $card['detail'] }}</small>
            </article>
        @endforeach
    </section>

    <section class="overview-grid overview-primary-grid">
        <article class="overview-panel overview-chart-panel">
            <div class="overview-panel-heading">
                <div>
                    <h3>{{ $role === 'Kepala Logistik' ? 'Grafik Distribusi Bulanan' : 'Transaksi Stok Bulanan' }}</h3>
                    <p>{{ $role === 'Kepala Logistik' ? 'Distribusi gudang selama enam bulan.' : 'Barang masuk dan keluar selama enam bulan.' }}</p>
                </div>
                <span class="overview-period">6 bulan</span>
            </div>
            <div class="overview-legend">
                @if ($role === 'Kepala Logistik')
                    <span><i class="legend-distribution"></i> Distribusi</span>
                @else
                    <span><i class="legend-in"></i> Barang masuk</span>
                    <span><i class="legend-out"></i> Barang keluar</span>
                @endif
            </div>
            <div class="overview-chart" role="img" aria-label="Grafik aktivitas selama enam bulan">
                @foreach ($monthlyTransactions as $month)
                    <div class="overview-chart-month">
                        <div class="overview-chart-bars">
                            @if ($role === 'Kepala Logistik')
                                <span class="overview-chart-bar bar-distribution"
                                      style="height: {{ $month['distributions'] ? max(4, $month['distributions'] / $chartMax * 100) : 0 }}%"
                                      title="Distribusi: {{ $month['distributions'] }}"></span>
                            @else
                                <span class="overview-chart-bar bar-in"
                                      style="height: {{ $month['incoming'] ? max(4, $month['incoming'] / $chartMax * 100) : 0 }}%"
                                      title="Barang masuk: {{ $month['incoming'] }}"></span>
                                <span class="overview-chart-bar bar-out"
                                      style="height: {{ $month['outgoing'] ? max(4, $month['outgoing'] / $chartMax * 100) : 0 }}%"
                                      title="Barang keluar: {{ $month['outgoing'] }}"></span>
                            @endif
                        </div>
                        <span class="overview-chart-label">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="overview-panel">
            <div class="overview-panel-heading">
                <div>
                    <h3>{{ $role === 'Manager' ? 'Ringkasan Operasional' : ($role === 'Admin Prolog' ? 'Ringkasan Aktivitas Gudang' : 'Ringkasan Logistik') }}</h3>
                    <p>Kondisi yang memerlukan perhatian.</p>
                </div>
            </div>
            <div class="overview-summary-list">
                @foreach ($summaryItems as $item)
                    <div class="overview-summary-row">
                        <span>{{ $item['label'] }}</span>
                        <strong>{{ number_format($item['value'], 0, ',', '.') }}</strong>
                    </div>
                @endforeach
            </div>
        </article>
    </section>

    @if ($role === 'Manager')
        <section class="overview-grid overview-secondary-grid">
            <article class="overview-panel">
                <div class="overview-panel-heading">
                    <div>
                        <h3>Peringatan Stok</h3>
                        <p>Notifikasi Stok Gudang Menipis · {{ $metrics['low_stock'] }} produk perlu perhatian.</p>
                    </div>
                    <a class="overview-link" href="{{ route('notifications.low-stock', ['category' => 'stock_critical']) }}">Lihat Semua</a>
                </div>
                <div class="overview-compact-list">
                    @forelse ($lowStockProducts as $product)
                        <div class="overview-list-row">
                            <div><strong>{{ $product->name }}</strong><small>Minimum {{ number_format($product->minimum_stock, 0, ',', '.') }} {{ $product->unit }}</small></div>
                            <div class="overview-row-value"><strong>{{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}</strong><span class="overview-badge is-warning">Perlu dicek</span></div>
                        </div>
                        @empty
                        <p class="overview-empty">Tidak ada stok menipis.</p>
                    @endforelse
                </div>
            </article>

            <article class="overview-panel">
                <div class="overview-panel-heading"><div><h3>Aktivitas Terbaru</h3><p>Pergerakan operasional terkini.</p></div></div>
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
    @elseif ($role === 'Admin Prolog')
        <section class="overview-grid overview-secondary-grid">
            <article class="overview-panel">
                <div class="overview-panel-heading">
                    <div><h3>Peringatan Stok Gudang</h3><p>{{ $metrics['low_stock'] }} produk berada pada atau di bawah batas minimum.</p></div>
                    <a class="overview-link" href="{{ route('logistics-requests.index') }}">Lihat Semua</a>
                </div>
                <div class="overview-compact-list">
                    @forelse ($lowStockProducts as $product)
                        <div class="overview-list-row">
                            <div><strong>{{ $product->name }}</strong><small>Minimum {{ number_format($product->minimum_stock, 0, ',', '.') }} {{ $product->unit }}</small></div>
                            <div class="overview-row-value"><strong>{{ number_format($product->stock, 0, ',', '.') }} {{ $product->unit }}</strong><span class="overview-badge is-warning">Perlu dicek</span></div>
                        </div>
                    @empty
                        <p class="overview-empty">Tidak ada stok menipis.</p>
                    @endforelse
                </div>
            </article>
            <article class="overview-panel">
                <div class="overview-panel-heading">
                    <div><h3>Pesanan Outlet Terbaru</h3><p>{{ $newOrdersCount }} pesanan menunggu pemeriksaan.</p></div>
                    <a class="overview-link" href="{{ route('warehouse.orders.index', ['status' => 'requested']) }}">Lihat Semua</a>
                </div>
                <div class="overview-compact-list">
                    @forelse ($newOrders as $order)
                        <a class="overview-list-row overview-activity-row" href="{{ route('warehouse.orders.index', ['search' => $order->order_number]) }}">
                            <div><strong>{{ $order->order_number }}</strong><small>{{ $order->outlet?->name ?? 'Outlet' }}</small></div>
                            <span class="overview-badge is-warning">Menunggu</span>
                        </a>
                    @empty
                        <p class="overview-empty">Tidak ada pesanan menunggu.</p>
                    @endforelse
                </div>
            </article>
        </section>
    @else
        <section class="overview-grid overview-secondary-grid">
            <article class="overview-panel">
                <div class="overview-panel-heading">
                    <div><h3>Distribusi Terbaru</h3><p>Aktivitas pengiriman barang ke outlet.</p></div>
                    <a class="overview-link" href="{{ route('distributions.index') }}">Lihat Semua</a>
                </div>
                <div class="overview-compact-list">
                    @forelse ($recentDistributions as $distribution)
                        <a class="overview-list-row overview-activity-row" href="{{ route('distributions.index', ['search' => $distribution->order_number]) }}">
                            <div><strong>{{ $distribution->order_number }}</strong><small>{{ $distribution->outlet?->name ?? 'Outlet' }}</small></div>
                            <span class="overview-badge {{ $distribution->status === 'completed' ? 'is-success' : 'is-warning' }}">{{ str_replace('_', ' ', ucfirst($distribution->status)) }}</span>
                        </a>
                    @empty
                        <p class="overview-empty">Belum ada distribusi.</p>
                    @endforelse
                </div>
            </article>
            <article class="overview-panel">
                <div class="overview-panel-heading">
                    <div><h3>Pengajuan Retur Terbaru</h3><p>Retur yang masuk atau sedang diproses.</p></div>
                    <a class="overview-link" href="{{ route('warehouse.returns.index') }}">Lihat Semua</a>
                </div>
                <div class="overview-compact-list">
                    @forelse ($recentReturns as $return)
                        <a class="overview-list-row overview-activity-row" href="{{ route('warehouse.returns.index', ['search' => $return->return_number]) }}">
                            <div><strong>{{ $return->return_number }}</strong><small>{{ $return->outlet?->name ?? 'Outlet' }}</small></div>
                            <span class="overview-badge {{ $return->status === 'requested' ? 'is-warning' : 'is-neutral' }}">{{ str_replace('_', ' ', ucfirst($return->status)) }}</span>
                        </a>
                    @empty
                        <p class="overview-empty">Belum ada pengajuan retur.</p>
                    @endforelse
                </div>
            </article>
        </section>
    @endif

    @if ($newOrders->isNotEmpty())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const notification = document.querySelector('[data-order-notification]');
                const closeButton = document.querySelector('[data-close-order-notification]');
                if (notification && typeof notification.showModal === 'function') {
                    notification.showModal();
                    closeButton?.addEventListener('click', () => notification.close());
                }
            });
        </script>
    @endif
@endsection
