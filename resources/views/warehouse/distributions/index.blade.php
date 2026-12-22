@extends('layouts.app')
@section('title', 'Distribusi Barang & Riwayat - MieTime Logistik')
@section('page-title', 'Distribusi Barang')
@section('content')
<div class="container">
    <div class="page-header">
        <div>
            <h1>Distribusi Barang &amp; Riwayat Distribusi</h1>
            <p>Kelola distribusi dan lihat riwayat perpindahan barang dari satu halaman.</p>
        </div>
        @if (in_array(auth()->user()->role, ['Manager', 'Admin Prolog'], true))
            <a href="{{ route('warehouse.orders.index', ['status' => 'approved']) }}" class="btn btn-primary">Pesanan siap dikirim</a>
        @endif
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-arrows-left-right"/></svg></div><div><p>Baris Barang Dikirim</p><h2>{{ number_format($totalMutations, 0, ',', '.') }}</h2></div></div>
        <div class="stat-card"><div class="stat-icon"><svg class="interface-icon" aria-hidden="true"><use href="#icon-package"/></svg></div><div><p>Total Unit Dikirim</p><h2>{{ number_format($totalQuantity, 0, ',', '.') }}</h2></div></div>
    </div>

    <div class="card">
        <form action="{{ route('distributions.index') }}" method="GET">
            <div class="filter-row">
                <div class="form-group"><label for="search">Cari distribusi atau riwayat</label><input class="form-control" type="search" name="search" id="search" value="{{ request('search') }}" placeholder="Pesanan, outlet, produk, atau lokasi"></div>
                <div class="form-group"><label for="start_date">Dari tanggal riwayat</label><input class="form-control" type="date" name="start_date" id="start_date" value="{{ request('start_date') }}"></div>
                <div class="form-group"><label for="end_date">Sampai tanggal riwayat</label><input class="form-control" type="date" name="end_date" id="end_date" value="{{ request('end_date') }}"></div>
            </div>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Cari</button><a class="btn btn-secondary" href="{{ route('distributions.index') }}">Reset</a></div>
        </form>
    </div>

    <div class="card">
        <div class="page-header"><div><h2>Distribusi Barang</h2></div></div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>No. distribusi / pesanan</th>
                        <th>Tanggal distribusi</th>
                        <th>Outlet tujuan</th>
                        <th>Daftar barang dan jumlah</th>
                        <th>Petugas</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($distributions as $distribution)
                        @php
                            $sentItems = $distribution->items->filter(fn ($item) => (int) $item->dispatched_quantity > 0);
                            $statusLabels = [
                                'dispatched' => 'Dalam pengiriman',
                                'receipt_submitted' => 'Menunggu validasi penerimaan',
                                'completed' => 'Selesai',
                            ];
                        @endphp
                        <tr>
                            <td><strong>{{ $distribution->order_number }}</strong></td>
                            <td>{{ $distribution->dispatched_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>{{ $distribution->outlet->name }}</td>
                            <td>
                                @forelse ($sentItems as $item)
                                    <div>{{ $item->product->name }} · {{ number_format($item->dispatched_quantity, 0, ',', '.') }} {{ $item->product->unit }}</div>
                                @empty
                                    -
                                @endforelse
                            </td>
                            <td>{{ $distribution->dispatcher?->name ?? '-' }}</td>
                            <td><span class="badge">{{ $statusLabels[$distribution->status] ?? $distribution->status }}</span></td>
                            <td>
                                <details>
                                    <summary class="section-link">Lihat detail</summary>
                                    <div class="distribution-detail">
                                        <p><strong>Outlet:</strong> {{ $distribution->outlet->name }}</p>
                                        <p><strong>Nomor pesanan:</strong> {{ $distribution->order_number }}</p>
                                        @if ($distribution->notes)<p><strong>Catatan:</strong> {{ $distribution->notes }}</p>@endif
                                        <div class="table-responsive">
                                            <table class="table">
                                                <thead><tr><th>Produk</th><th>Diminta</th><th>Disetujui</th><th>Dikirim</th></tr></thead>
                                                <tbody>
                                                    @foreach ($distribution->items as $item)
                                                        <tr>
                                                            <td>{{ $item->product->name }}</td>
                                                            <td>{{ $item->requested_quantity }} {{ $item->product->unit }}</td>
                                                            <td>{{ $item->approved_quantity ?? '-' }}</td>
                                                            <td>{{ $item->dispatched_quantity ?? '-' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        <h3>Riwayat Status</h3>
                                        <ul class="distribution-history">
                                            @foreach ($distribution->statusHistory->sortBy('changed_at') as $history)
                                                <li>
                                                    {{ $history->changed_at->format('d/m/Y H:i') }} ·
                                                    {{ $history->from_status ? str_replace('_', ' ', ucfirst($history->from_status)).' → ' : '' }}{{ str_replace('_', ' ', ucfirst($history->to_status)) }} ·
                                                    {{ $history->user?->name ?? 'Sistem' }}
                                                    @if ($history->quantity !== null) · {{ number_format($history->quantity, 0, ',', '.') }} unit @endif
                                                    @if ($history->notes) · {{ $history->notes }} @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                        <a class="btn btn-secondary" href="{{ route('distributions.waybill', $distribution) }}">Cetak Surat Jalan</a>
                                        @if ($distribution->status === 'receipt_submitted' && in_array(auth()->user()->role, ['Manager', 'Admin Prolog'], true))
                                            <a class="btn btn-primary" href="{{ route('warehouse.receipts.index') }}">{{ auth()->user()->role === 'Manager' ? 'Lihat penerimaan' : 'Validasi penerimaan' }}</a>
                                        @endif
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">Belum ada distribusi yang dikirim.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $distributions->links() }}
    </div>

    <div class="card">
        <div class="page-header"><div><h2>Riwayat Distribusi</h2><h3>Barang Dikirim ke Outlet</h3><p>Riwayat perpindahan barang dari gudang ke outlet berdasarkan transaksi pengiriman yang tersimpan.</p></div><span class="badge">{{ $mutations->total() }} baris barang</span></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>No. pesanan</th><th>Tanggal kirim</th><th>Produk</th><th>Dari lokasi</th><th>Ke outlet</th><th>Jumlah dikirim</th><th>Status</th><th>Petugas</th><th>Catatan</th></tr></thead>
                <tbody>
                    @forelse ($mutations as $mutation)
                        <tr>
                            <td><strong>{{ $mutation->outletOrderItem?->order?->order_number ?? '-' }}</strong></td>
                            <td>{{ $mutation->mutation_date->format('d M Y H:i') }}</td>
                            <td><strong>{{ $mutation->product?->name ?? 'Produk tidak tersedia' }}</strong><br><small>{{ $mutation->product?->code }}</small></td>
                            <td>{{ $mutation->from_location }}</td>
                            <td>{{ $mutation->to_location }}</td>
                            <td>{{ number_format($mutation->quantity, 0, ',', '.') }} {{ $mutation->product?->unit }}</td>
                            <td><span class="status-badge status-safe">{{ ucfirst($mutation->status) }}</span></td>
                            <td>{{ $mutation->user?->name ?? '-' }}</td>
                            <td>{{ $mutation->notes ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty-state">Belum ada mutasi stok antar lokasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-wrapper">{{ $mutations->links() }}</div>
    </div>
</div>
@endsection
