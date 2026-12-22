<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\OutletReturn;
use App\Models\OutletStock;
use App\Models\OutletStockTransaction;
use App\Models\Product;
use App\Models\StockTransaction;
use App\Models\WorkflowStatusHistory;
use App\Services\LowStockNotificationService;
use App\Services\SystemNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OutletReturnManagementController extends Controller
{
    public function index(Request $request)
    {
        $query = OutletReturn::with([
            'outlet',
            'order',
            'dispatcher',
            'items.product',
            'statusHistory.user',
        ])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search) {
                $builder->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('outlet', fn ($outlet) => $outlet->where('name', 'like', "%{$search}%"));
            });
        }

        $returns = $query->paginate(15)->withQueryString();

        return view('warehouse.returns.index', compact('returns'));
    }

    public function evidence(Request $request, OutletReturn $return)
    {
        if ($request->user()->role === 'User Outlet') {
            abort_unless((int) $return->outlet_id === (int) $request->user()->outlet_id, 404);
        } else {
            abort_unless(in_array($request->user()->role, ['Manager', 'Admin Prolog', 'Kepala Logistik'], true), 403);
        }

        abort_unless($return->evidence_path, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($return->evidence_path), 404);

        return $disk->response($return->evidence_path);
    }

    public function review(
        Request $request,
        OutletReturn $return,
        SystemNotificationService $systemNotifications
    ) {
        abort_unless(in_array($request->user()->role, ['Manager', 'Kepala Logistik'], true), 403);
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'decision_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($validated, $request, $return) {
            $locked = OutletReturn::whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages([
                    'decision' => 'Pengajuan retur sudah diproses.',
                ]);
            }

            $locked->update([
                'status' => $validated['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'decision_notes' => $validated['decision_notes'] ?? null,
            ]);
            WorkflowStatusHistory::record(
                $locked,
                'requested',
                $locked->status,
                $request->user()->id,
                $validated['decision_notes'] ?? null,
                (int) $locked->items()->sum('requested_quantity')
            );
        });

        $return->loadMissing('outlet');
        $approved = $validated['decision'] === 'approve';
        $systemNotifications->record(
            'return-review:'.$return->id,
            'return',
            'Retur '.$return->return_number.($approved ? ' disetujui' : ' ditolak'),
            'Pengajuan retur dari '.$return->outlet->name.' '
                .($approved ? 'disetujui dan menunggu penjemputan logistik.' : 'ditolak.'),
            ['Manager', 'Admin Prolog'],
            'return',
            $return->id,
            $return->return_number
        );

        return back()->with('success', 'Keputusan retur berhasil disimpan.');
    }

    public function pickup(
        Request $request,
        OutletReturn $return,
        SystemNotificationService $systemNotifications
    ) {
        abort_unless($request->user()->role === 'Kepala Logistik', 403);

        DB::transaction(function () use ($request, $return) {
            $lockedReturn = OutletReturn::with('items.product')
                ->whereKey($return->id)
                ->lockForUpdate()
                ->firstOrFail();
            $outlet = Outlet::whereKey($lockedReturn->outlet_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReturn->status !== 'approved') {
                throw ValidationException::withMessages([
                    'return' => 'Hanya retur yang disetujui dan belum dijemput yang dapat diproses.',
                ]);
            }

            foreach ($lockedReturn->items as $item) {
                $quantity = (int) $item->requested_quantity;
                $stock = OutletStock::where('outlet_id', $outlet->id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $stock || $stock->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'return' => 'Stok outlet tidak cukup untuk dijemput: '
                            .$item->product->name.'.',
                    ]);
                }

                $before = $stock->quantity;
                $stock->quantity -= $quantity;
                $stock->save();
                $item->shipped_quantity = $quantity;
                $item->save();

                OutletStockTransaction::create([
                    'outlet_id' => $outlet->id,
                    'product_id' => $item->product_id,
                    'user_id' => $request->user()->id,
                    'type' => 'return',
                    'quantity' => $quantity,
                    'stock_before' => $before,
                    'stock_after' => $stock->quantity,
                    'source_type' => 'return_dispatch_item',
                    'source_id' => $item->id,
                    'transaction_date' => now(),
                    'notes' => 'Penjemputan retur '.$lockedReturn->return_number,
                ]);
            }

            $lockedReturn->update([
                'status' => 'dispatched',
                'dispatched_by' => $request->user()->id,
                'dispatched_at' => now(),
            ]);
            WorkflowStatusHistory::record(
                $lockedReturn,
                'approved',
                'dispatched',
                $request->user()->id,
                'Barang retur dijemput oleh logistik.',
                (int) $lockedReturn->items->sum('shipped_quantity')
            );
        });

        $return->loadMissing('outlet');
        $systemNotifications->record(
            'return-pickup:'.$return->id,
            'return',
            'Retur '.$return->return_number.' telah dijemput',
            'Barang retur dari '.$return->outlet->name.' telah dijemput logistik dan dibawa ke gudang.',
            ['Manager', 'Admin Prolog'],
            'return',
            $return->id,
            $return->return_number
        );

        return back()->with('success', 'Penjemputan retur dicatat. Stok outlet telah dikurangi.');
    }

    public function verify(
        Request $request,
        OutletReturn $return,
        LowStockNotificationService $notifications,
        SystemNotificationService $systemNotifications
    ) {
        abort_unless(in_array($request->user()->role, ['Manager', 'Admin Prolog'], true), 403);
        $validated = $request->validate([
            'verified' => ['required', 'array'],
            'verified.*' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ]);

        DB::transaction(function () use ($validated, $request, $return) {
            $return = OutletReturn::with('items.product')
                ->whereKey($return->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($return->status !== 'dispatched') {
                throw ValidationException::withMessages([
                    'verified' => 'Barang retur hanya dapat diverifikasi setelah dijemput logistik.',
                ]);
            }

            foreach ($return->items as $item) {
                if (! array_key_exists($item->id, $validated['verified'])) {
                    throw ValidationException::withMessages([
                        'verified' => 'Jumlah verifikasi setiap produk harus diisi.',
                    ]);
                }

                $quantity = (int) $validated['verified'][$item->id];
                if ($quantity > $item->shipped_quantity) {
                    throw ValidationException::withMessages([
                        'verified' => 'Jumlah layak yang diterima gudang tidak boleh melebihi jumlah retur yang dikirim.',
                    ]);
                }
                if ($quantity === 0) {
                    $item->verified_quantity = 0;
                    $item->save();

                    continue;
                }

                $product = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                if ($product->stock + $quantity > 4294967295) {
                    throw ValidationException::withMessages([
                        'verified' => 'Stok gudang melebihi kapasitas untuk '.$product->name.'.',
                    ]);
                }

                $item->verified_quantity = $quantity;
                $item->save();

                $warehouseBefore = $product->stock;
                $product->stock += $quantity;
                $product->save();
                StockTransaction::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'in',
                    'quantity' => $quantity,
                    'stock_before' => $warehouseBefore,
                    'stock_after' => $product->stock,
                    'reference_number' => $return->return_number,
                    'destination' => 'Gudang - Retur outlet '.$return->outlet->name,
                    'transaction_date' => now(),
                    'notes' => 'Retur diverifikasi dan diterima gudang',
                ]);
            }

            $return->update([
                'status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
            WorkflowStatusHistory::record(
                $return,
                'dispatched',
                'verified',
                $request->user()->id,
                'Gudang mencatat barang layak diterima.',
                (int) $return->items()->sum('verified_quantity')
            );
        });

        $notifications->sync();
        $return->loadMissing('outlet');
        $systemNotifications->record(
            'return-verified:'.$return->id,
            'return',
            'Retur '.$return->return_number.' telah diverifikasi',
            'Barang retur dari '.$return->outlet->name.' telah diperiksa dan stok gudang diperbarui.',
            ['Manager', 'Admin Prolog'],
            'return',
            $return->id,
            $return->return_number
        );

        return back()->with('success', 'Retur diverifikasi. Stok gudang bertambah sesuai barang yang layak jual.');
    }
}
