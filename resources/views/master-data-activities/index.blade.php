@extends('layouts.app')

@section('title', 'Riwayat Aktivitas Master Data')
@section('page-title', 'Riwayat Aktivitas Master Data')

@section('content')
    <div class="section-panel">
        <div class="page-header">
            <div>
                <h3 style="font-size: 30px; font-weight: 700;">Riwayat Aktivitas Master Data</h3>
                <p>Catatan perubahan kategori, produk, dan supplier.</p>
            </div>
        </div>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Role</th>
                        <th>Aktivitas</th>
                        <th>Data</th>
                        <th>Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($activities as $activity)
                        <tr>
                            <td>{{ $activity->created_at->format('d/m/Y H:i:s') }}</td>
                            <td>{{ $activity->actor_name }} ({{ '@'.$activity->actor_username }})</td>
                            <td>{{ $activity->actor_role }}</td>
                            <td>
                                {{ ['created' => 'Ditambahkan', 'updated' => 'Diubah', 'deleted' => 'Dihapus'][$activity->action] ?? ucfirst($activity->action) }}
                                {{ ['category' => 'Kategori', 'product' => 'Produk', 'supplier' => 'Supplier'][$activity->entity_type] ?? ucfirst($activity->entity_type) }}
                            </td>
                            <td>{{ $activity->entity_name }}</td>
                            <td>
                                @if ($activity->changes)
                                    <ul>
                                        @foreach ($activity->changes as $field => $change)
                                            <li>
                                                <strong>{{ ucfirst(str_replace('_', ' ', $field)) }}:</strong>
                                                {{ is_null($change['old']) ? '-' : (is_bool($change['old']) ? ($change['old'] ? 'Ya' : 'Tidak') : $change['old']) }}
                                                -&gt;
                                                {{ is_null($change['new']) ? '-' : (is_bool($change['new']) ? ($change['new'] ? 'Ya' : 'Tidak') : $change['new']) }}
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty-state">Belum ada aktivitas master data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            {{ $activities->links() }}
        </div>
    </div>
@endsection
