<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\MasterDataActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = Supplier::query();

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $suppliers = $query->latest()->paginate(10)->withQueryString();

        return view('suppliers.index', compact('suppliers'));
    }

    public function create()
    {
        return view('suppliers.create');
    }

    public function store(Request $request, MasterDataActivityLogger $activities)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $activities) {
            $supplier = Supplier::create($validated);
            $activities->record(
                $supplier,
                'supplier',
                'created',
                $activities->snapshotChanges($supplier->getAttributes())
            );
        });

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.edit', compact('supplier'));
    }

    public function update(
        Request $request,
        Supplier $supplier,
        MasterDataActivityLogger $activities
    )
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($supplier, $validated, $activities) {
            $before = $supplier->getAttributes();
            $supplier->update($validated);
            $changes = $activities->diff($before, $supplier->getAttributes());

            if ($changes !== []) {
                $activities->record($supplier, 'supplier', 'updated', $changes);
            }
        });

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy(Supplier $supplier, MasterDataActivityLogger $activities)
    {
        if ($supplier->products()->exists()) {
            return redirect()
                ->route('suppliers.index')
                ->with('error', 'Supplier tidak dapat dihapus karena masih digunakan oleh produk.');
        }

        DB::transaction(function () use ($supplier, $activities) {
            $attributes = $supplier->getAttributes();
            $supplier->delete();
            $activities->record(
                $supplier,
                'supplier',
                'deleted',
                $activities->snapshotChanges($attributes, true)
            );
        });

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Supplier berhasil dihapus.');
    }
}
