@extends('layouts.app')
@section('title', 'Laporan Rekap Outlet - MieTime Logistik')
@section('page-title', 'Laporan Rekap Outlet')
@section('content')
<div class="container">
    <div class="outlet-report-hero">
        <div class="outlet-report-heading">
            <span class="outlet-report-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-store"/></svg></span>
            <div>
                <p class="outlet-report-eyebrow">LAPORAN PERGERAKAN STOK</p>
                <h1>Laporan Rekap Outlet</h1>
                <p>Rekap barang masuk, retur, pemakaian, dan stok akhir untuk periode yang dipilih.</p>
            </div>
        </div>
    </div>

    <div class="outlet-report-stats">
        <article class="outlet-report-stat">
            <span class="outlet-report-stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-store"/></svg></span>
            <div><p>Outlet Tercakup</p><strong>{{ number_format($summary['outlets'], 0, ',', '.') }}</strong><small>Sesuai filter</small></div>
        </article>
        <article class="outlet-report-stat">
            <span class="outlet-report-stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-package"/></svg></span>
            <div><p>Baris Penerimaan</p><strong>{{ number_format($summary['receipts'], 0, ',', '.') }}</strong><small>Produk diterima</small></div>
        </article>
        <article class="outlet-report-stat">
            <span class="outlet-report-stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-rotate"/></svg></span>
            <div><p>Baris Retur Dijemput</p><strong>{{ number_format($summary['returns'], 0, ',', '.') }}</strong><small>Produk dijemput logistik</small></div>
        </article>
        <article class="outlet-report-stat is-warning">
            <span class="outlet-report-stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-alert"/></svg></span>
            <div><p>Produk Selisih Opname</p><strong>{{ number_format($summary['stocktake_discrepancies'], 0, ',', '.') }}</strong><small>Dalam periode</small></div>
        </article>
    </div>

    <section class="card outlet-report-content">
        <div class="outlet-report-section-heading">
            <div>
                <h2>Pergerakan Stok per Outlet</h2>
                <p>Pemakaian dan selisih diambil dari stok opname yang dicatat dalam periode.</p>
            </div>
            <span class="outlet-report-count">{{ number_format($outlets->total(), 0, ',', '.') }} outlet</span>
        </div>

        <form action="{{ route('reports.outlets') }}" method="GET" class="outlet-report-filters">
            <div class="form-group">
                <label for="outlet-search">Cari cabang</label>
                <input class="form-control" type="search" id="outlet-search" name="search"
                       value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau kode outlet">
            </div>
            <div class="form-group">
                <label for="stock-status">Status stok saat ini</label>
                <select class="form-control" id="stock-status" name="status">
                    <option value="all" @selected($status === 'all')>Semua status</option>
                    <option value="low" @selected($status === 'low')>Ada stok menipis</option>
                    <option value="safe" @selected($status === 'safe')>Stok aman</option>
                </select>
            </div>
            <div class="form-group">
                <label for="start-date">Dari tanggal</label>
                <input class="form-control" type="date" id="start-date" name="start_date" value="{{ $filters['start_date'] }}">
            </div>
            <div class="form-group">
                <label for="end-date">Sampai tanggal</label>
                <input class="form-control" type="date" id="end-date" name="end_date" value="{{ $filters['end_date'] }}">
            </div>
            <div class="outlet-report-filter-actions">
                <button class="btn btn-primary" type="submit">Tampilkan</button>
                <a class="btn btn-secondary" href="{{ route('reports.outlets') }}">Reset</a>
            </div>
        </form>

        <div class="outlet-report-list">
        @forelse ($outlets as $outlet)
            @php
                $lowStockCount = $outlet->stocks->filter(fn ($stock) => $stock->product && $stock->quantity <= $stock->product->minimum_stock)->count();
            @endphp
            <details class="outlet-report-card">
                <summary class="outlet-report-card-summary">
                    <span class="outlet-report-branch-mark">{{ mb_strtoupper(mb_substr($outlet->name, 0, 1)) }}</span>
                    <span class="outlet-report-branch-name"><strong>{{ $outlet->branch_display_name }}</strong><small>{{ $outlet->code }}</small></span>
                    <span class="outlet-report-metric"><strong>{{ number_format($outlet->period_receipts, 0, ',', '.') }}</strong><small>Penerimaan</small></span>
                    <span class="outlet-report-metric"><strong>{{ number_format($outlet->period_returns, 0, ',', '.') }}</strong><small>Retur dijemput</small></span>
                    <span class="report-status {{ $lowStockCount > 0 ? 'low' : ($outlet->stocks->isEmpty() ? 'inactive' : 'safe') }}">
                        {{ $lowStockCount > 0 ? $lowStockCount.' stok menipis saat ini' : ($outlet->stocks->isEmpty() ? 'Belum ada stok saat ini' : 'Stok saat ini aman') }}
                    </span>
                    <span class="outlet-report-chevron" aria-hidden="true">⌄</span>
                </summary>
                <div class="table-responsive outlet-report-table-wrap">
                    <table class="table">
                        <thead><tr><th>Kode barang</th><th>Nama barang</th><th>Stok awal</th><th>Barang masuk</th><th>Retur dijemput</th><th>Pemakaian tercatat</th><th>Stok akhir</th><th>Selisih opname</th><th>Status akhir</th></tr></thead>
                        <tbody>
                            @forelse ($outlet->report_items as $item)
                                @php($product = $item['product'])
                                <tr>
                                    <td><span class="outlet-report-code">{{ $product->code }}</span></td>
                                    <td><strong>{{ $product->name }}</strong></td>
                                    <td>{{ $item['opening_stock'] === null ? '-' : number_format($item['opening_stock'], 0, ',', '.').' '.$product->unit }}</td>
                                    <td>{{ number_format($item['received_quantity'], 0, ',', '.') }} {{ $product->unit }}</td>
                                    <td>{{ number_format($item['returned_quantity'], 0, ',', '.') }} {{ $product->unit }}</td>
                                    <td>{{ $item['used_quantity'] === null ? '-' : number_format($item['used_quantity'], 0, ',', '.').' '.$product->unit }}</td>
                                    <td>{{ $item['closing_stock'] === null ? '-' : number_format($item['closing_stock'], 0, ',', '.').' '.$product->unit }}</td>
                                    <td>{{ number_format($item['discrepancy'], 0, ',', '.') }} {{ $product->unit }}</td>
                                    <td>
                                        @if ($item['closing_stock'] === null)
                                            <span class="report-status inactive">Belum ada data</span>
                                        @else
                                            <span class="report-status {{ $item['closing_stock'] <= $product->minimum_stock ? 'low' : 'safe' }}">
                                                {{ $item['closing_stock'] <= $product->minimum_stock ? 'Menipis' : 'Aman' }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="empty-state">Belum ada data stok atau pergerakan pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <div class="outlet-report-empty">
                <span class="outlet-report-empty-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-search"/></svg></span>
                <strong>{{ ($filters['search'] ?? '') || $status !== 'all' ? 'Outlet tidak ditemukan' : 'Belum ada data outlet' }}</strong>
                <p>{{ ($filters['search'] ?? '') || $status !== 'all' ? 'Coba ubah kata kunci atau filter status stok saat ini.' : 'Data outlet akan tampil di sini setelah tersedia.' }}</p>
            </div>
        @endforelse
        </div>
        @if ($outlets->hasPages())
            <div class="outlet-report-pagination">{{ $outlets->links() }}</div>
        @endif
    </div>
</div>
@endsection
