@extends('layouts.app')
@section('title', 'Ajukan Permintaan Barang - MieTime Logistik')
@section('page-title', 'Permintaan Barang')
@section('content')
<div class="container">
    <div class="page-header"><div><h1>Ajukan Permintaan Barang</h1></div><a href="{{ route('logistics-requests.index') }}" class="btn btn-secondary">Kembali</a></div>
    @if ($errors->any())
        <div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="card">
        <form method="POST" action="{{ route('logistics-requests.store') }}">
            @csrf
            @php
                $requestItems = old('items');
                if (! is_array($requestItems) || $requestItems === []) {
                    $requestItems = [['product_id' => '', 'quantity' => '']];
                }
                $requestItems = array_map(fn ($item) => is_array($item) ? $item : [], $requestItems);
            @endphp
            <div id="request-items">
                @foreach ($requestItems as $index => $requestItem)
                    <div data-request-item>
                        <div class="form-group">
                            <label for="product_id_{{ $index }}">Barang gudang menipis <span>*</span></label>
                            <select id="product_id_{{ $index }}" name="items[{{ $index }}][product_id]" required>
                                <option value="">Pilih barang yang perlu diisi ulang</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}" @selected(($requestItem['product_id'] ?? '') == $product->id)>
                                        {{ $product->name }} · Stok {{ number_format($product->stock, 0, ',', '.') }} / minimum {{ number_format($product->minimum_stock, 0, ',', '.') }} {{ $product->unit }} · Supplier: {{ $product->supplier?->name ?? 'belum diatur' }}
                                    </option>
                                @endforeach
                            </select>
                            @error("items.{$index}.product_id")<p class="text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div class="form-group">
                            <label for="quantity_{{ $index }}">Jumlah yang dibutuhkan <span>*</span></label>
                            <input id="quantity_{{ $index }}" name="items[{{ $index }}][quantity]" type="number" min="1" max="4294967295" value="{{ $requestItem['quantity'] ?? '' }}" required>
                            @error("items.{$index}.quantity")<p class="text-danger">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn btn-secondary" type="button" data-remove-request-item>Hapus barang</button>
                    </div>
                @endforeach
            </div>
            <button class="btn btn-secondary" type="button" id="add-request-item">Tambah Barang</button>
            <div class="form-group">
                <label for="reason">Keterangan / alasan <span>*</span></label>
                <textarea id="reason" name="reason" rows="4" maxlength="5000" required>{{ old('reason') }}</textarea>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" @disabled($products->isEmpty())>Kirim Permintaan</button>
                <a href="{{ route('logistics-requests.index') }}" class="btn btn-secondary">Batal</a>
            </div>
            @if ($products->isEmpty())<p class="text-muted">Saat ini tidak ada barang aktif dengan stok di bawah atau sama dengan batas minimum.</p>@endif
        </form>
    </div>
</div>
<template id="request-item-template">
    <div data-request-item>
        <div class="form-group">
            <label for="product_id___INDEX__">Barang gudang menipis <span>*</span></label>
            <select id="product_id___INDEX__" name="items[__INDEX__][product_id]" required>
                <option value="">Pilih barang yang perlu diisi ulang</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">
                        {{ $product->name }} · Stok {{ number_format($product->stock, 0, ',', '.') }} / minimum {{ number_format($product->minimum_stock, 0, ',', '.') }} {{ $product->unit }} · Supplier: {{ $product->supplier?->name ?? 'belum diatur' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="quantity___INDEX__">Jumlah yang dibutuhkan <span>*</span></label>
            <input id="quantity___INDEX__" name="items[__INDEX__][quantity]" type="number" min="1" max="4294967295" required>
        </div>
        <button class="btn btn-secondary" type="button" data-remove-request-item>Hapus barang</button>
    </div>
</template>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const items = document.getElementById('request-items');
        const template = document.getElementById('request-item-template');
        const addButton = document.getElementById('add-request-item');
        if (!items || !template || !addButton) return;

        let nextIndex = items.querySelectorAll('[data-request-item]').length;
        const updateRemoveButtons = () => {
            const rows = items.querySelectorAll('[data-request-item]');
            rows.forEach((row) => {
                row.querySelector('[data-remove-request-item]').hidden = rows.length === 1;
            });
        };
        updateRemoveButtons();

        addButton.addEventListener('click', () => {
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name], [id], label[for]').forEach((element) => {
                ['name', 'id', 'for'].forEach((attribute) => {
                    if (element.hasAttribute(attribute)) {
                        element.setAttribute(attribute, element.getAttribute(attribute).replace(/__INDEX__/g, String(nextIndex)));
                    }
                });
            });
            nextIndex += 1;
            items.append(row);
            updateRemoveButtons();
        });

        items.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-request-item]');
            if (removeButton && items.querySelectorAll('[data-request-item]').length > 1) {
                removeButton.closest('[data-request-item]').remove();
                updateRemoveButtons();
            }
        });
    });
</script>
@endsection
