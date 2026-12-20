<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\MasterDataActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = Category::withCount('products');
        $search = trim((string) $request->input('search', ''));

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $categories = $query->latest()
            ->paginate(10)
            ->withQueryString();

        return view('categories.index', compact('categories'));
    }

    public function create()
    {
        return view('categories.create');
    }

    public function store(Request $request, MasterDataActivityLogger $activities)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $activities) {
            $category = Category::create($validated);
            $activities->record(
                $category,
                'category',
                'created',
                $activities->snapshotChanges($category->getAttributes())
            );
        });

        return redirect()
            ->route('categories.index')
            ->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function edit(Category $category)
    {
        return view('categories.edit', compact('category'));
    }

    public function update(
        Request $request,
        Category $category,
        MasterDataActivityLogger $activities
    )
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->ignore($category->id),
            ],
            'description' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($category, $validated, $activities) {
            $before = $category->getAttributes();
            $category->update($validated);
            $changes = $activities->diff($before, $category->getAttributes());

            if ($changes !== []) {
                $activities->record($category, 'category', 'updated', $changes);
            }
        });

        return redirect()
            ->route('categories.index')
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Category $category, MasterDataActivityLogger $activities)
    {
        if ($category->products()->exists()) {
            return redirect()
                ->route('categories.index')
                ->with('error', 'Kategori tidak bisa dihapus karena masih digunakan oleh produk.');
        }

        DB::transaction(function () use ($category, $activities) {
            $attributes = $category->getAttributes();
            $category->delete();
            $activities->record(
                $category,
                'category',
                'deleted',
                $activities->snapshotChanges($attributes, true)
            );
        });

        return redirect()
            ->route('categories.index')
            ->with('success', 'Kategori berhasil dihapus.');
    }
}