@extends('layouts.app')

@section('title', 'Pemakaian Barang')
@section('page-title', 'Catat Pemakaian Barang')

@section('content')
@php
    $stockValue = (int) ($stock->stock ?? 0);
    $isCritical = $stockValue <= 2;
    $itemImg    = $stock->item?->image_url;
    $badge      = $isCritical ? 'bg-red-50 text-red-700 border-red-200'
                : ($stockValue <= 5 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200');
    $secondary  = 'inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700';
@endphp

<div class="max-w-2xl mx-auto space-y-6 pb-12">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900 dark:text-white">Catat Pemakaian Barang</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Kurangi stok barang departemen sesuai pemakaian aktual.</p>
        </div>
        <a href="{{ route('inventory.stock.index') }}" class="{{ $secondary }}">Kembali</a>
    </div>

    @if($errors->any() || session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') ?? $errors->first() }}</div>
    @endif

    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6 space-y-6 shadow-sm">
        <div class="flex flex-col sm:flex-row gap-5">
            @if($itemImg)
                <a href="{{ $itemImg }}" target="_blank" class="shrink-0">
                    <img src="{{ $itemImg }}" alt="{{ $stock->item->item_name ?? 'Foto barang' }}" class="h-36 w-36 rounded-xl border border-gray-200 dark:border-gray-700 object-contain bg-white">
                </a>
            @else
                <div class="h-36 w-36 shrink-0 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 flex items-center justify-center text-xs text-gray-400">Tanpa foto</div>
            @endif

            <div class="min-w-0 flex-1 space-y-2">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white break-words">{{ $stock->item->item_name ?? '-' }}</h2>
                <p class="text-xs font-mono text-gray-500">{{ $stock->item->item_code ?? '-' }}</p>
                <p class="text-sm text-gray-600 dark:text-gray-300">Departemen: <b>{{ $stock->department->name ?? '-' }}</b></p>
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Sisa stok:
                    <span class="rounded-md border px-2 py-0.5 text-sm font-bold {{ $badge }}">{{ $stockValue }} Unit</span>
                </p>
                <p class="text-xs text-gray-500">Perkiraan sisa setelah pemakaian: <b id="remainingPreview">{{ $stockValue }} Unit</b></p>
            </div>
        </div>

        <form action="{{ route('inventory.stock.process-use', $stock->id) }}" method="POST" class="space-y-4 border-t border-gray-100 dark:border-gray-700 pt-5">
            @csrf
            <div>
                <label for="used_stock" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Jumlah yang dipakai</label>
                <input type="number" id="used_stock" name="used_stock" min="1" max="{{ $stockValue }}" value="{{ old('used_stock') }}" required @disabled($stockValue <= 0)
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2.5 text-sm text-gray-900 dark:text-white disabled:opacity-50">
                @if($stockValue > 0)
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach([1, 5, 10] as $qty)
                            @if($qty < $stockValue)
                                <button type="button" data-qty="{{ $qty }}" class="quick-qty-btn rounded-md border border-gray-200 dark:border-gray-600 px-3 py-1 text-xs font-medium text-gray-600 dark:text-gray-300">{{ $qty }}</button>
                            @endif
                        @endforeach
                        <button type="button" data-qty="{{ $stockValue }}" class="quick-qty-btn rounded-md border border-red-200 px-3 py-1 text-xs font-medium text-red-600">Semua ({{ $stockValue }})</button>
                    </div>
                @endif
            </div>

            @if($isCritical)
                <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">Stok barang ini tersisa sedikit. Pastikan jumlahnya sudah sesuai.</p>
            @endif

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-3">
                <a href="{{ route('inventory.stock.index') }}" class="{{ $secondary }}">Batal</a>
                <button type="submit" @disabled($stockValue <= 0) class="rounded-lg bg-red-600 px-5 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50">Simpan & Kurangi Stok</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    (() => {
        const max = {{ $stockValue }};
        const input = document.getElementById('used_stock');
        const preview = document.getElementById('remainingPreview');
        const update = () => {
            const used = Math.min(Math.max(parseInt(input.value, 10) || 0, 0), max);
            preview.textContent = `${Math.max(0, max - used)} Unit`;
        };

        input.addEventListener('input', update);
        document.querySelectorAll('.quick-qty-btn').forEach(btn => btn.addEventListener('click', () => {
            if (input.disabled) return;
            input.value = btn.dataset.qty;
            update();
        }));
        update();
    })();
</script>
@endpush
@endsection