<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Jalan {{ $order->order_number }} - MieTime Logistik</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;background:#f3f4f6;color:#241b18;font:10px/1.45 Arial,sans-serif}
        .actions{width:210mm;margin:16px auto;display:flex;justify-content:space-between}
        .actions a,.actions button{padding:9px 14px;border:0;border-radius:5px;background:#8f1d14;color:#fff;text-decoration:none;font:inherit;cursor:pointer}
        .actions a{background:#615b58}
        .paper{width:210mm;min-height:297mm;margin:0 auto 24px;padding:12mm;background:#fff;box-shadow:0 2px 12px rgb(36 27 24 / 12%)}
        .heading{display:flex;align-items:center;gap:7mm;padding-bottom:4mm;border-bottom:1mm solid #d91e18}
        .heading img{width:25mm;height:25mm;object-fit:cover;border-radius:50%}
        .heading h1{margin:0;color:#c91e24;font-size:20px;letter-spacing:.2px}
        .heading p{margin:2px 0 0;color:#514b48;font-size:9px}
        .document-title{margin:9mm 0 7mm;text-align:center}
        .document-title h2{margin:0;font-size:16px;letter-spacing:.5px;text-decoration:underline}
        .document-title p{margin:2mm 0 0;font-size:9px}
        .meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 9mm;margin:0 0 9mm}
        .meta-item{display:grid;grid-template-columns:34mm 3mm minmax(0,1fr);align-items:end;min-height:10mm;border-bottom:1px dotted #a59a94;padding:2mm 0}
        .meta-item strong{font-size:8px;white-space:nowrap}
        .meta-item span:last-child{overflow-wrap:anywhere}
        table{width:100%;table-layout:fixed;border-collapse:collapse}
        th,td{border:1px solid #827a76;padding:2mm 1.2mm;text-align:left;vertical-align:top;overflow-wrap:anywhere}
        th{background:#f5f3f2;text-align:center;font-size:8px}
        td{font-size:8.5px}
        .center{text-align:center}
        .signatures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7mm;margin-top:14mm;text-align:center;break-inside:avoid}
        .signature-space{height:23mm}
        .signature-line{width:88%;min-height:6mm;margin:0 auto;border-top:1px solid #6d625d;padding-top:2mm}
        @page{size:A4 portrait;margin:0}
        @media print{
            body{background:#fff}
            .actions{display:none}
            .paper{width:210mm;min-height:297mm;margin:0;padding:12mm;box-shadow:none}
            thead{display:table-header-group}
            tr{break-inside:avoid}
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('distributions.index') }}">Kembali ke Distribusi Barang</a>
        <button type="button" onclick="window.print()">Cetak Surat Jalan</button>
    </div>
    <main class="paper">
        <header class="heading">
            <img src="{{ asset('images/mietime-logo.png') }}" alt="Logo MieTime">
            <div><h1>MieTime Logistik</h1><p>Dokumen pengiriman barang gudang ke outlet</p></div>
        </header>
        <div class="document-title"><h2>SURAT JALAN</h2><p>Dokumen pengiriman barang</p></div>
        <section class="meta">
            <div class="meta-item"><strong>NO SURAT JALAN</strong><span>:</span><span>{{ $order->order_number }}</span></div>
            <div class="meta-item"><strong>TANGGAL</strong><span>:</span><span>{{ $order->dispatched_at?->format('d/m/Y') ?? '-' }}</span></div>
            <div class="meta-item"><strong>ASAL GUDANG</strong><span>:</span><span>Gudang Pusat</span></div>
            <div class="meta-item"><strong>TUJUAN OUTLET</strong><span>:</span><span>{{ $order->outlet->name }}</span></div>
            <div class="meta-item"><strong>DISIAPKAN OLEH</strong><span>:</span><span>{{ $order->dispatcher?->name ?? '-' }}</span></div>
            <div class="meta-item"><strong>KENDARAAN</strong><span>:</span><span>{{ $order->vehicle_name ?: '-' }}</span></div>
            <div class="meta-item"><strong>DRIVER / PENGIRIM</strong><span>:</span><span>{{ $order->driver_name ?: '-' }}</span></div>
            <div class="meta-item"><strong>PENERIMA</strong><span>:</span><span>{{ $order->outlet->name }}</span></div>
        </section>
        <table>
            <thead>
                <tr>
                    <th style="width:5%">NO</th>
                    <th style="width:11%">KODE</th>
                    <th style="width:20%">NAMA PRODUK</th>
                    <th style="width:14%">KATEGORI</th>
                    <th style="width:8%">SATUAN</th>
                    <th style="width:8%">ORDER</th>
                    <th style="width:8%">KIRIM</th>
                    <th style="width:8%">TERIMA</th>
                    <th style="width:18%">KETERANGAN</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($order->items->filter(fn ($item) => (int) $item->dispatched_quantity > 0) as $item)
                    @php($receiptItem = $order->receipt?->items->firstWhere('outlet_order_item_id', $item->id))
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td>{{ $item->product->code }}</td>
                        <td>{{ $item->product->name }}</td>
                        <td>{{ $item->product->category?->name ?? '-' }}</td>
                        <td class="center">{{ $item->product->unit }}</td>
                        <td class="center">{{ number_format($item->approved_quantity ?? $item->requested_quantity, 0, ',', '.') }}</td>
                        <td class="center">{{ number_format($item->dispatched_quantity, 0, ',', '.') }}</td>
                        <td class="center">{{ $receiptItem ? number_format($receiptItem->received_quantity, 0, ',', '.') : '-' }}</td>
                        <td>{{ $loop->first ? ($order->notes ?: '-') : '-' }}</td>
                    </tr>
                @empty
                    <tr><td class="center" colspan="9">Tidak ada barang yang dikirim.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="signatures">
            <div><strong>Disiapkan oleh</strong><div class="signature-space"></div><div class="signature-line">{{ $order->dispatcher?->name ?? 'Nama dan tanda tangan' }}</div></div>
            <div><strong>Driver / Pengirim</strong><div class="signature-space"></div><div class="signature-line">{{ $order->driver_name ?: 'Nama dan tanda tangan' }}</div></div>
            <div><strong>Penerima</strong><div class="signature-space"></div><div class="signature-line">Nama dan tanda tangan</div></div>
        </div>
    </main>
</body>
</html>
