@extends('layouts.app')

@section('title', 'Tambah Stok Departemen')
@section('page-title', 'Tambah Stok Departemen')

@section('content')
<div class="max-w-2xl mx-auto space-y-6 pb-12">

    {{-- PAGE HEADER --}}
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                Tambah Stok Departemen
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Daftarkan stok awal barang untuk departemen tertentu.
            </p>
        </div>
        <a href="{{ route('inventory.stock.index') }}"
           class="hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali
        </a>
    </div>

    {{-- ERROR ALERT --}}
    @if ($errors->any())
        <div class="rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800/60 px-5 py-4">
            <div class="flex gap-3">
                <svg class="h-5 w-5 flex-shrink-0 text-red-500" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" />
                </svg>
                <div>
                    <h3 class="text-sm font-semibold text-red-800 dark:text-red-300">
                        Terdapat {{ $errors->count() }} kesalahan pada form
                    </h3>
                    <ul class="mt-2 list-disc list-inside space-y-0.5 text-sm text-red-700 dark:text-red-300/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- FORM CARD --}}
    <form id="stockCreateForm" action="{{ route('inventory.stock.store') }}" method="POST"
          class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        @csrf

        <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Detail Stok</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Lengkapi informasi stok yang akan ditambahkan</p>
                </div>
            </div>
        </header>

        <div class="p-6 space-y-5">
            {{-- Departemen --}}
            <div>
                <label for="department_id" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">
                    Pilih Departemen <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <select name="department_id" id="department_id" required
                            class="appearance-none w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 pl-3 pr-9 py-2.5 text-sm text-gray-900 dark:text-white shadow-sm focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 transition cursor-pointer">
                        <option value="">— Pilih Departemen —</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
                @error('department_id')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            {{-- Item (Searchable Select) --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="itemSearchInput" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Pilih Barang / Item <span class="text-red-500">*</span>
                    </label>
                    <button type="button" id="btnOpenNewItemModal"
                            class="inline-flex items-center gap-1 rounded-md bg-primary-50 dark:bg-primary-900/30 px-2.5 py-1 text-xs font-semibold text-primary-600 hover:bg-primary-100 dark:text-primary-400 dark:hover:bg-primary-900/50 transition">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        Tambah Barang Baru
                    </button>
                </div>

                <div id="itemSearchWrapper" class="relative">
                    <select name="item_id" id="item_id" required disabled class="sr-only" tabindex="-1" aria-hidden="true">
                        <option value="">— Pilih Departemen Terlebih Dahulu —</option>
                    </select>

                    <div class="relative">
                        <input type="text"
                               id="itemSearchInput"
                               autocomplete="off"
                               disabled
                               placeholder="— Pilih Departemen Terlebih Dahulu —"
                               class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 pl-3 pr-16 py-2.5 text-sm text-gray-900 dark:text-white shadow-sm placeholder:text-gray-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 transition disabled:opacity-50 disabled:cursor-not-allowed">

                        <button type="button"
                                id="btnClearItemSearch"
                                title="Hapus pilihan"
                                class="hidden absolute right-8 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 p-1">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </div>

                    <div id="itemDropdownList"
                         class="hidden absolute z-30 mt-1.5 max-h-60 w-full overflow-y-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg py-1 text-sm">
                    </div>
                </div>

                @error('item_id')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            {{-- Jumlah Stok --}}
            <div>
                <label for="stock" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">
                    Jumlah Stok Awal <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <input type="number" step="0.01" min="0" id="stock" name="stock"
                           value="{{ old('stock', 0) }}" required
                           placeholder="0"
                           class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 pl-3 pr-16 py-2.5 text-sm text-gray-900 dark:text-white shadow-sm placeholder:text-gray-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 transition">
                    <span id="unitLabel" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-medium text-gray-400 dark:text-gray-500">
                        Unit
                    </span>
                </div>
                <p class="mt-1.5 text-xs text-gray-400 dark:text-gray-500">
                    Masukkan jumlah stok fisik yang tersedia saat ini.
                </p>
                @error('stock')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50 flex items-center justify-end gap-3">
            <a href="{{ route('inventory.stock.index') }}"
               class="inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                Batal
            </a>
            <button type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
                Simpan Stok
            </button>
        </footer>
    </form>
</div>

{{-- MODAL TAMBAH BARANG BARU --}}
<div id="newItemModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
        <div id="newItemModalBackdrop" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"></div>

        <div class="relative w-full max-w-md transform overflow-hidden rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-left shadow-xl transition-all">
            <form id="newItemForm" enctype="multipart/form-data">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white" id="modal-title">
                        Tambah Barang Baru
                    </h3>
                    <button type="button" id="btnCloseNewItemModal" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-6 space-y-4">
                    <div id="newItemError" class="hidden rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800/60 p-3 text-xs text-red-700 dark:text-red-300"></div>

                    <div>
                        <label for="new_item_code" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                            Kode Barang <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="new_item_code" name="item_code" required placeholder="Contoh: ITM-001"
                               class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                    </div>

                    <div>
                        <label for="new_item_name" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                            Nama Barang <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="new_item_name" name="item_name" required placeholder="Contoh: Kertas A4 80gsm"
                               class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                    </div>

                    <div>
                        <label for="new_category_id" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                            Kategori <span class="text-red-500">*</span>
                        </label>
                        <select id="new_category_id" name="category_id" required
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                            <option value="">— Pilih Kategori —</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="new_unit_id" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                            Satuan <span class="text-red-500">*</span>
                        </label>
                        <select id="new_unit_id" name="unit_id" required
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                            <option value="">— Pilih Satuan —</option>
                            @foreach($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="new_minimum_stock" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                            Minimum Stock (Will Be Order)
                        </label>
                        <input type="number"
                               id="new_minimum_stock"
                               name="minimum_stock"
                               min="0"
                               step="1"
                               value="0"
                               placeholder="0"
                               class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20">
                        <p class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">
                            Isi 0 jika tanpa batas minimum khusus. Report akan menandai "Will be order" saat sisa stok ≤ minimum + buffer 20%.
                        </p>
                    </div>

                    <div id="newItemDropZone" class="rounded-lg border border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/70 dark:bg-gray-900/40 p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <label for="new_item_image" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                Foto Barang (Upload / Paste Ctrl+V / Drop / URL)
                            </label>
                            <span id="newItemImgBadge" class="font-mono text-[10px] text-gray-400"></span>
                        </div>
                        <div class="flex items-center gap-3">
                            <img id="newItemImagePreview" src="" alt="Preview barang"
                                 class="hidden h-12 w-12 rounded-lg object-cover border border-gray-200 dark:border-gray-700 shrink-0 bg-white">
                            <div class="flex-1 min-w-0 space-y-1.5">
                                <input type="file" id="new_item_image" name="image" accept="image/png,image/jpeg,image/webp,image/gif"
                                       class="block w-full text-xs text-gray-500 dark:text-gray-400 file:mr-2 file:rounded-md file:border file:border-gray-300 dark:file:border-gray-600 file:bg-white dark:file:bg-gray-800 file:px-2 file:py-1 file:text-xs file:font-medium">
                                <input type="text" id="new_item_image_url" name="image_url" placeholder="Atau URL gambar (https://...)"
                                       class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2.5 py-1.5 text-xs text-gray-900 dark:text-white">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50 flex justify-end gap-2">
                    <button type="button" id="btnCancelNewItemModal"
                            class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">
                        Batal
                    </button>
                    <button type="submit" id="btnSubmitNewItem"
                            class="rounded-lg bg-primary-600 px-4 py-2 text-xs font-semibold text-white hover:bg-primary-700 disabled:opacity-50">
                        Simpan Barang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const stockCreateForm = document.getElementById('stockCreateForm');
    const departmentSelect = document.getElementById('department_id');
    const itemSelect = document.getElementById('item_id');
    const itemSearchWrapper = document.getElementById('itemSearchWrapper');
    const itemSearchInput = document.getElementById('itemSearchInput');
    const itemDropdownList = document.getElementById('itemDropdownList');
    const btnClearItemSearch = document.getElementById('btnClearItemSearch');
    const unitLabel = document.getElementById('unitLabel');

    const itemsUrl = "{{ route('inventory.stock.items-by-department') }}";
    const storeItemUrl = "{{ route('inventory.stock.quick-store-item') }}";
    const oldItemId = "{{ old('item_id') }}";

    const modal = document.getElementById('newItemModal');
    const btnOpen = document.getElementById('btnOpenNewItemModal');
    const btnClose = document.getElementById('btnCloseNewItemModal');
    const btnCancel = document.getElementById('btnCancelNewItemModal');
    const backdrop = document.getElementById('newItemModalBackdrop');
    const newItemForm = document.getElementById('newItemForm');
    const newItemError = document.getElementById('newItemError');
    const btnSubmit = document.getElementById('btnSubmitNewItem');

    const newItemDropZone = document.getElementById('newItemDropZone');
    const newItemImageInput = document.getElementById('new_item_image');
    const newItemImageUrl = document.getElementById('new_item_image_url');
    const newItemImagePreview = document.getElementById('newItemImagePreview');
    const newItemImgBadge = document.getElementById('newItemImgBadge');

    let availableItems = [];
    let filteredItems = [];
    let activeIndex = -1;
    let isFilteringQuery = false;

    function unitText(item) {
        if (!item || !item.unit) return '';
        if (typeof item.unit === 'object') return item.unit.name || item.unit.code || '';
        return String(item.unit);
    }

    function updateUnitLabel() {
        const selectedOption = itemSelect.options[itemSelect.selectedIndex];
        const unit = selectedOption ? selectedOption.getAttribute('data-unit') : null;
        unitLabel.textContent = unit || 'Unit';
    }

    function syncNativeSelect(item) {
        if (!item || !item.id) {
            itemSelect.value = '';
            updateUnitLabel();
            return;
        }
        const exists = Array.from(itemSelect.options).some(opt => String(opt.value) === String(item.id));
        if (!exists) {
            const option = document.createElement('option');
            option.value = item.id;
            option.textContent = `${item.item_code} — ${item.item_name}`;
            const u = unitText(item);
            if (u) option.setAttribute('data-unit', u);
            option.setAttribute('data-minimum-stock', item.minimum_stock ?? 0);
            itemSelect.appendChild(option);
        }
        itemSelect.value = String(item.id);
        updateUnitLabel();
    }

    function selectItem(item, closeAfter = true) {
        if (!item) return;
        syncNativeSelect(item);
        itemSearchInput.value = `${item.item_code} — ${item.item_name}`;
        isFilteringQuery = false;
        btnClearItemSearch.classList.remove('hidden');
        if (closeAfter) closeDropdown();
    }

    function clearSelectedItem(focusInput = true) {
        itemSelect.value = '';
        itemSearchInput.value = '';
        isFilteringQuery = false;
        btnClearItemSearch.classList.add('hidden');
        updateUnitLabel();
        renderDropdown('');
        openDropdown();
        if (focusInput) itemSearchInput.focus();
    }

    function openDropdown() {
        if (itemSearchInput.disabled) return;
        const query = isFilteringQuery ? itemSearchInput.value.trim() : '';
        renderDropdown(query);
        itemDropdownList.classList.remove('hidden');
    }

    function closeDropdown() {
        itemDropdownList.classList.add('hidden');
        activeIndex = -1;
    }

    function renderDropdown(query = '') {
        const q = query.toLowerCase();
        filteredItems = !q
            ? availableItems.slice()
            : availableItems.filter(it =>
                String(it.item_code || '').toLowerCase().includes(q) ||
                String(it.item_name || '').toLowerCase().includes(q)
            );

        activeIndex = filteredItems.length > 0 ? 0 : -1;
        itemDropdownList.innerHTML = '';

        if (filteredItems.length === 0) {
            const emptyDiv = document.createElement('div');
            emptyDiv.className = 'px-3.5 py-2.5 text-xs text-gray-500 dark:text-gray-400';
            emptyDiv.textContent = 'Barang tidak ditemukan.';
            itemDropdownList.appendChild(emptyDiv);
            return;
        }

        filteredItems.forEach((item, idx) => {
            const isSelected = String(item.id) === String(itemSelect.value);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.index = idx;
            btn.className = `w-full text-left px-3.5 py-2 flex items-center justify-between gap-2 transition ${
                isSelected
                    ? 'bg-primary-50 dark:bg-primary-900/30 text-primary-700 dark:text-primary-300 font-medium'
                    : 'text-gray-800 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700/60'
            }`;

            const labelSpan = document.createElement('span');
            labelSpan.className = 'truncate';
            labelSpan.textContent = `${item.item_code} — ${item.item_name}`;
            btn.appendChild(labelSpan);

            const rightWrap = document.createElement('span');
            rightWrap.className = 'flex items-center gap-1.5 shrink-0';

            const minStock = Number(item.minimum_stock || 0);
            if (minStock > 0) {
                const minBadge = document.createElement('span');
                minBadge.className = 'text-[10px] font-semibold text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20 px-1.5 py-0.5 rounded';
                minBadge.textContent = `min ${minStock}`;
                rightWrap.appendChild(minBadge);
            }

            const u = unitText(item);
            if (u) {
                const unitBadge = document.createElement('span');
                unitBadge.className = 'text-[11px] text-gray-400 dark:text-gray-500';
                unitBadge.textContent = u;
                rightWrap.appendChild(unitBadge);
            }

            btn.appendChild(rightWrap);

            btn.addEventListener('click', () => selectItem(item, true));
            itemDropdownList.appendChild(btn);
        });

        highlightActiveOption();
    }

    function highlightActiveOption() {
        const buttons = itemDropdownList.querySelectorAll('button[data-index]');
        buttons.forEach((b, i) => {
            if (i === activeIndex) {
                b.classList.add('ring-1', 'ring-inset', 'ring-primary-500/40', 'bg-gray-50', 'dark:bg-gray-700/40');
                b.scrollIntoView({ block: 'nearest' });
            } else {
                b.classList.remove('ring-1', 'ring-inset', 'ring-primary-500/40', 'bg-gray-50', 'dark:bg-gray-700/40');
            }
        });
    }

    async function loadItems(departmentId, selectedItemId = null, fallbackItem = null) {
        availableItems = [];
        filteredItems = [];
        itemSelect.innerHTML = '<option value="">— Memuat barang... —</option>';
        itemSelect.value = '';
        itemSelect.disabled = true;
        itemSearchInput.value = '';
        itemSearchInput.placeholder = '— Memuat barang... —';
        itemSearchInput.disabled = true;
        btnClearItemSearch.classList.add('hidden');
        unitLabel.textContent = 'Unit';
        closeDropdown();

        if (!departmentId) {
            itemSelect.innerHTML = '<option value="">— Pilih Departemen Terlebih Dahulu —</option>';
            itemSearchInput.placeholder = '— Pilih Departemen Terlebih Dahulu —';
            return;
        }

        try {
            const separator = itemsUrl.includes('?') ? '&' : '?';
            const response = await fetch(`${itemsUrl}${separator}department_id=${encodeURIComponent(departmentId)}&all_active=1&_t=${Date.now()}`, {
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) throw new Error('Network response was not ok');
            const payload = await response.json();
            const items = Array.isArray(payload) ? payload : (payload.items || payload.data || []);

            itemSelect.innerHTML = '<option value="">— Pilih Barang —</option>';
            availableItems = items.slice();

            if (fallbackItem && fallbackItem.id && !availableItems.some(it => String(it.id) === String(fallbackItem.id))) {
                availableItems.unshift(fallbackItem);
            }

            availableItems.forEach(item => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = `${item.item_code} — ${item.item_name}`;
                const u = unitText(item);
                if (u) option.setAttribute('data-unit', u);
                option.setAttribute('data-minimum-stock', item.minimum_stock ?? 0);
                itemSelect.appendChild(option);
            });

            itemSelect.disabled = false;
            itemSearchInput.disabled = false;
            itemSearchInput.placeholder = availableItems.length
                ? 'Ketik kode atau nama barang untuk mencari...'
                : '— Tidak ada barang tersedia —';

            if (selectedItemId) {
                const matched = availableItems.find(it => String(it.id) === String(selectedItemId));
                if (matched) selectItem(matched, true);
            }
        } catch (error) {
            console.error('Error loading items:', error);
            itemSearchInput.placeholder = '— Gagal memuat barang —';
            if (fallbackItem && fallbackItem.id) {
                availableItems = [fallbackItem];
                itemSelect.disabled = false;
                itemSearchInput.disabled = false;
                selectItem(fallbackItem, true);
            }
        }
    }

    function setNewItemPreview(src, label = '') {
        if (newItemImgBadge) newItemImgBadge.textContent = label;
        if (src) {
            newItemImagePreview.src = src;
            newItemImagePreview.classList.remove('hidden');
        } else {
            newItemImagePreview.removeAttribute('src');
            newItemImagePreview.classList.add('hidden');
        }
    }

    function applyFileToNewItem(file, label = 'FILE') {
        if (!file || !file.type.startsWith('image/')) return;
        if (newItemImageInput && typeof DataTransfer !== 'undefined') {
            const dt = new DataTransfer();
            dt.items.add(file);
            newItemImageInput.files = dt.files;
        }
        if (newItemImageUrl) newItemImageUrl.value = '';
        const reader = new FileReader();
        reader.onload = ev => setNewItemPreview(ev.target?.result || '', label);
        reader.readAsDataURL(file);
    }

    newItemImageInput?.addEventListener('change', function () {
        const f = this.files && this.files[0];
        if (f) applyFileToNewItem(f, 'UPLOAD');
    });

    newItemImageUrl?.addEventListener('input', function () {
        const val = this.value.trim();
        if (!val) {
            setNewItemPreview('', '');
            return;
        }
        if (newItemImageInput) newItemImageInput.value = '';
        setNewItemPreview(val, 'URL');
    });

    ['dragenter', 'dragover'].forEach(evt => {
        newItemDropZone?.addEventListener(evt, e => {
            e.preventDefault();
            newItemDropZone.classList.add('border-primary-500');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        newItemDropZone?.addEventListener(evt, e => {
            e.preventDefault();
            newItemDropZone.classList.remove('border-primary-500');
        });
    });
    newItemDropZone?.addEventListener('drop', e => {
        const f = e.dataTransfer?.files?.[0];
        if (f) applyFileToNewItem(f, 'DROP');
    });

    document.addEventListener('paste', function (e) {
        if (!modal || modal.classList.contains('hidden')) return;
        const items = e.clipboardData?.items || [];
        for (const item of items) {
            if (item.kind === 'file' && item.type.startsWith('image/')) {
                const raw = item.getAsFile();
                if (raw) {
                    const ext = (item.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                    const file = new File([raw], `pasted-item-${Date.now()}.${ext}`, { type: item.type });
                    applyFileToNewItem(file, 'PASTED');
                    e.preventDefault();
                    return;
                }
            }
        }
        const text = e.clipboardData?.getData('text')?.trim() || '';
        if (/^https?:\/\/\S+/i.test(text) && document.activeElement !== newItemImageUrl && newItemImageUrl) {
            newItemImageUrl.value = text;
            if (newItemImageInput) newItemImageInput.value = '';
            setNewItemPreview(text, 'PASTED URL');
            e.preventDefault();
        }
    });

    stockCreateForm.addEventListener('submit', function (e) {
        if (!itemSearchInput.disabled && !itemSelect.value) {
            e.preventDefault();
            openDropdown();
            itemSearchInput.focus();
        }
    });

    itemSearchInput.addEventListener('focus', function () {
        if (this.disabled) return;
        isFilteringQuery = false;
        openDropdown();
    });

    itemSearchInput.addEventListener('input', function () {
        if (this.disabled) return;
        isFilteringQuery = true;
        itemSelect.value = '';
        updateUnitLabel();
        btnClearItemSearch.classList.toggle('hidden', this.value.length === 0);
        renderDropdown(this.value);
        itemDropdownList.classList.remove('hidden');
    });

    itemSearchInput.addEventListener('keydown', function (e) {
        if (this.disabled) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (itemDropdownList.classList.contains('hidden')) {
                openDropdown();
            } else if (filteredItems.length > 0) {
                activeIndex = (activeIndex + 1) % filteredItems.length;
                highlightActiveOption();
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (!itemDropdownList.classList.contains('hidden') && filteredItems.length > 0) {
                activeIndex = (activeIndex - 1 + filteredItems.length) % filteredItems.length;
                highlightActiveOption();
            }
        } else if (e.key === 'Enter') {
            if (!itemDropdownList.classList.contains('hidden') && activeIndex >= 0 && filteredItems[activeIndex]) {
                e.preventDefault();
                selectItem(filteredItems[activeIndex], true);
            }
        } else if (e.key === 'Escape') {
            closeDropdown();
        }
    });

    btnClearItemSearch.addEventListener('click', () => clearSelectedItem(true));

    document.addEventListener('click', e => {
        if (!itemSearchWrapper.contains(e.target)) closeDropdown();
    });

    departmentSelect.addEventListener('change', function () {
        loadItems(this.value);
    });

    if (departmentSelect.value) {
        loadItems(departmentSelect.value, oldItemId);
    }

    function openModal() {
        if (!departmentSelect.value) {
            alert('Silakan pilih departemen terlebih dahulu sebelum menambahkan barang baru.');
            departmentSelect.focus();
            return;
        }
        closeDropdown();
        newItemError.classList.add('hidden');
        newItemError.textContent = '';
        setNewItemPreview('', '');
        modal.classList.remove('hidden');
        document.getElementById('new_item_code').focus();
    }

    function closeModal() {
        modal.classList.add('hidden');
        newItemForm.reset();
        document.getElementById('new_minimum_stock').value = '0';
        setNewItemPreview('', '');
    }

    btnOpen.addEventListener('click', openModal);
    btnClose.addEventListener('click', closeModal);
    btnCancel.addEventListener('click', closeModal);
    backdrop.addEventListener('click', closeModal);

    newItemForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        newItemError.classList.add('hidden');
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Menyimpan...';

        const codeVal = document.getElementById('new_item_code').value.trim();
        const nameVal = document.getElementById('new_item_name').value.trim();
        const categoryVal = document.getElementById('new_category_id').value;
        const unitVal = document.getElementById('new_unit_id').value;
        const imageUrlVal = newItemImageUrl ? newItemImageUrl.value.trim() : '';
        const selectedUnitText = document.getElementById('new_unit_id').selectedOptions[0]?.textContent?.trim() || 'Unit';
        const minimumStockVal = document.getElementById('new_minimum_stock')?.value ?? '0';

        const formData = new FormData();
        formData.append('department_id', departmentSelect.value);
        formData.append('item_code', codeVal);
        formData.append('item_name', nameVal);
        formData.append('category_id', categoryVal);
        formData.append('unit_id', unitVal);
        formData.append('minimum_stock', minimumStockVal || '0');
        if (imageUrlVal) formData.append('image_url', imageUrlVal);
        if (newItemImageInput?.files && newItemImageInput.files[0]) {
            formData.append('image', newItemImageInput.files[0]);
        }

        try {
            const response = await fetch(storeItemUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });

            const data = await response.json();
            if (!response.ok) {
                throw new Error(data.message || 'Gagal menyimpan barang baru.');
            }

            const createdItem = data.item || data.data || {
                id: data.id,
                item_code: codeVal,
                item_name: nameVal,
                unit: selectedUnitText,
                minimum_stock: parseInt(minimumStockVal || '0', 10)
            };

            await loadItems(departmentSelect.value, createdItem.id, createdItem);
            closeModal();
        } catch (err) {
            newItemError.textContent = err.message;
            newItemError.classList.remove('hidden');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Simpan Barang';
        }
    });
});
</script>
@endpush