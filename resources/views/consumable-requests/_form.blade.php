{{-- resources/views/consumable-requests/_form.blade.php --}}
@php
    $isEdit = isset($consumableRequest) && !empty($consumableRequest->id);
    $signerList = collect($signers ?? []);
    $authUser = auth()->user();
    $isAdminRole = $authUser && (
        $authUser->hasRole('Super Admin')
        || $authUser->hasRole('Admin Utama')
        || $authUser->hasRole('Admin Departemen')
    );

    $defaultDate = old('date');
    if (!$defaultDate) {
        $defaultDate = ($isEdit && !empty($consumableRequest->date))
            ? \Carbon\Carbon::parse($consumableRequest->date)->format('Y-m-d')
            : date('Y-m-d');
    }

    $defaultDepartment = old(
        'department',
        $isEdit
            ? (optional(optional($consumableRequest->user)->department)->name ?? '')
            : (!$isAdminRole ? (optional($authUser->department)->name ?? '-') : '')
    );

    $defaultRequestBy = old(
        'request_by',
        $isEdit
            ? ($consumableRequest->request_by ?? '')
            : (!$isAdminRole ? ($authUser->name ?? '') : '')
    );

    $unitOptions = collect($units ?? ['Pcs', 'Unit', 'Set', 'Box', 'Rim', 'Pack', 'Botol', 'Roll', 'Kg', 'Liter'])
        ->map(fn ($u) => is_object($u) ? ($u->name ?? $u->code ?? '') : (string) $u)
        ->filter()
        ->values()
        ->all();

    $initialItems = old('items');
    if (!is_array($initialItems)) {
        if ($isEdit && isset($consumableRequest->items)) {
            $r2Base = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
            $initialItems = collect($consumableRequest->items)->map(function ($item) use ($r2Base) {
                $picPath = (string) ($item->picture ?? '');
                $picUrl = '';
                if ($picPath !== '') {
                    $picUrl = str_starts_with($picPath, 'http')
                        ? $picPath
                        : ($r2Base !== '' ? $r2Base . '/' . ltrim($picPath, '/') : asset('storage/' . ltrim($picPath, '/')));
                }

                return [
                    'item_name'        => $item->item_name ?? '',
                    'brand'            => $item->brand ?? '',
                    'type'             => $item->type ?? '',
                    'model'            => $item->model ?? '',
                    'capacity'         => $item->capacity ?? '',
                    'specs'            => $item->specs ?? '',
                    'purpose_1'        => $item->purpose_1 ?? '',
                    'purpose_2'        => $item->purpose_2 ?? '',
                    'purpose_3'        => $item->purpose_3 ?? '',
                    'quantity'         => $item->quantity ?? $item->quantity_requested ?? 1,
                    'unit'             => $item->unit ?? 'Pcs',
                    'existing_picture' => $picPath,
                    'picture_url'      => $picUrl,
                ];
            })->values()->all();
        } else {
            $initialItems = [[
                'item_name'        => '',
                'brand'            => '',
                'type'             => '',
                'model'            => '',
                'capacity'         => '',
                'specs'            => '',
                'purpose_1'        => '',
                'purpose_2'        => '',
                'purpose_3'        => '',
                'quantity'         => 1,
                'unit'             => 'Pcs',
                'existing_picture' => '',
                'picture_url'      => '',
            ]];
        }
    }

    if (empty($initialItems)) {
        $initialItems = [[
            'item_name'        => '',
            'brand'            => '',
            'type'             => '',
            'model'            => '',
            'capacity'         => '',
            'specs'            => '',
            'purpose_1'        => '',
            'purpose_2'        => '',
            'purpose_3'        => '',
            'quantity'         => 1,
            'unit'             => 'Pcs',
            'existing_picture' => '',
            'picture_url'      => '',
        ]];
    }

    $defaultApprovedBy = old('approved_by', $isEdit ? ($consumableRequest->approved_by ?? '') : '');
    $defaultVerifiedBy = old('verified_by', $isEdit ? ($consumableRequest->verified_by ?? '') : '');
@endphp

<script>
    window.__UNIT_OPTIONS = @json($unitOptions);
    window.__INITIAL_ITEMS = @json($initialItems);
</script>

<form id="consumableForm"
      method="POST"
      action="{{ $isEdit ? route('consumable-requests.update', $consumableRequest) : route('consumable-requests.store') }}"
      enctype="multipart/form-data"
      class="space-y-6">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-xs text-red-700 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
            <p class="font-semibold mb-1">Periksa kembali inputan Anda:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- SECTION 1: General Information --}}
    <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">General Information</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Basic details of the procurement request</p>
        </div>

        <div class="p-5">
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-5">
                <div class="sm:col-span-4">
                    <label for="date" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                        Date <span class="text-red-500">*</span>
                    </label>
                    <input type="date"
                           id="date"
                           name="date"
                           value="{{ $defaultDate }}"
                           required
                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                </div>
                <div class="sm:col-span-8">
                    <label for="subject" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                        Subject <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           id="subject"
                           name="subject"
                           value="{{ old('subject', $isEdit ? ($consumableRequest->subject ?? '') : '') }}"
                           required
                           placeholder="e.g. Power Tools for Operation Need"
                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                </div>
            </div>
        </div>
    </section>

    {{-- SECTION 2: Item Request --}}
    <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Item List</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                    Item details, purpose, and picture (klik kotak gambar lalu tekan <kbd class="px-1.5 py-0.5 text-[10px] font-mono bg-gray-100 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded">Ctrl + V</kbd> atau pilih file)
                </p>
            </div>
            <span id="itemCounterBadge" class="inline-flex items-center self-start sm:self-auto rounded-full bg-gray-100 dark:bg-gray-700 px-3 py-1 text-xs font-semibold text-gray-700 dark:text-gray-200">
                {{ count($initialItems) }} Item{{ count($initialItems) > 1 ? 's' : '' }}
            </span>
        </div>

        {{-- Container baris item (langsung di-render server-side agar langsung muncul di modal AJAX tanpa menunggu script) --}}
        <div class="p-5 space-y-4 bg-gray-50/50 dark:bg-gray-900/20" id="itemsContainer" data-next-idx="{{ count($initialItems) }}">
            @foreach($initialItems as $idx => $item)
                @php
                    $hasInitialImg = !empty($item['picture_url']);
                    $selectedUnit  = (string) ($item['unit'] ?? 'Pcs');
                @endphp
                <div class="consumable-item-row rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 sm:p-5 shadow-sm space-y-4 transition-all"
                     data-row-idx="{{ $idx }}"
                     onclick="window.__setActivePasteZone && window.__setActivePasteZone({{ $idx }})">

                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-900/30 text-xs font-bold text-primary-600 dark:text-primary-400">
                                #
                            </span>
                            <h3 class="item-row-number text-sm font-semibold text-gray-900 dark:text-white">Item #{{ $idx + 1 }}</h3>
                        </div>
                        <button type="button"
                                onclick="window.__removeItemRow ? window.__removeItemRow(this) : this.closest('.consumable-item-row').remove()"
                                class="remove-item-btn {{ count($initialItems) <= 1 ? 'hidden' : '' }} inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30 transition-colors">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                            Remove
                        </button>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                        <div class="lg:col-span-8 space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                                <div class="sm:col-span-7">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                        Item Name <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text"
                                           name="items[{{ $idx }}][item_name]"
                                           value="{{ $item['item_name'] ?? '' }}"
                                           required
                                           placeholder="e.g. Impact Wrench / Sarung Tangan"
                                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                        Qty <span class="text-red-500">*</span>
                                    </label>
                                    <input type="number"
                                           name="items[{{ $idx }}][quantity]"
                                           value="{{ $item['quantity'] ?? 1 }}"
                                           min="1"
                                           step="any"
                                           required
                                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                        Unit <span class="text-red-500">*</span>
                                    </label>
                                    <select name="items[{{ $idx }}][unit]"
                                            required
                                            class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                        @if($selectedUnit !== '' && !in_array($selectedUnit, $unitOptions, true))
                                            <option value="{{ $selectedUnit }}" selected>{{ $selectedUnit }}</option>
                                        @endif
                                        @foreach($unitOptions as $uOpt)
                                            <option value="{{ $uOpt }}" {{ strcasecmp($uOpt, $selectedUnit) === 0 ? 'selected' : '' }}>{{ $uOpt }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Brand</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][brand]"
                                           value="{{ $item['brand'] ?? '' }}"
                                           placeholder="e.g. Makita"
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Type</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][type]"
                                           value="{{ $item['type'] ?? '' }}"
                                           placeholder="e.g. Cordless"
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Model</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][model]"
                                           value="{{ $item['model'] ?? '' }}"
                                           placeholder="e.g. DTW300"
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Capacity</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][capacity]"
                                           value="{{ $item['capacity'] ?? '' }}"
                                           placeholder="e.g. 18V / 330Nm"
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Specifications / Note</label>
                                <input type="text"
                                       name="items[{{ $idx }}][specs]"
                                       value="{{ $item['specs'] ?? '' }}"
                                       placeholder="Additional specification details..."
                                       class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">Purpose 1</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][purpose_1]"
                                           value="{{ $item['purpose_1'] ?? '' }}"
                                           placeholder="Primary usage..."
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">Purpose 2</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][purpose_2]"
                                           value="{{ $item['purpose_2'] ?? '' }}"
                                           placeholder="Optional..."
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">Purpose 3</label>
                                    <input type="text"
                                           name="items[{{ $idx }}][purpose_3]"
                                           value="{{ $item['purpose_3'] ?? '' }}"
                                           placeholder="Optional..."
                                           class="w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500">
                                </div>
                            </div>
                        </div>

                        <div class="lg:col-span-4 flex flex-col">
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Item Picture (Pilih File / Paste Ctrl+V)
                            </label>

                            <input type="hidden"
                                   id="existingPicture_{{ $idx }}"
                                   name="items[{{ $idx }}][existing_picture]"
                                   value="{{ $item['existing_picture'] ?? '' }}">

                            <input type="file"
                                   id="itemPictureInput_{{ $idx }}"
                                   name="items[{{ $idx }}][picture]"
                                   accept="image/jpeg,image/png,image/webp"
                                   onchange="window.__handleItemFileChange && window.__handleItemFileChange({{ $idx }}, this)"
                                   class="hidden">

                            <div id="pasteZone_{{ $idx }}"
                                 tabindex="0"
                                 onfocus="window.__setActivePasteZone && window.__setActivePasteZone({{ $idx }})"
                                 onclick="window.__setActivePasteZone && window.__setActivePasteZone({{ $idx }})"
                                 ondragover="event.preventDefault()"
                                 ondrop="window.__handleDropImage && window.__handleDropImage(event, {{ $idx }})"
                                 class="picture-paste-zone flex-1 min-h-[175px] rounded-xl border-2 border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/70 dark:bg-gray-900/40 p-3 flex flex-col items-center justify-center text-center cursor-pointer hover:border-primary-400 dark:hover:border-primary-500 transition-all outline-none">

                                <div id="itemPastePlaceholder_{{ $idx }}" class="{{ $hasInitialImg ? 'hidden' : '' }} space-y-2">
                                    <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-gray-200/80 dark:bg-gray-700 text-gray-500 dark:text-gray-300">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                    </div>
                                    <div class="text-xs text-gray-600 dark:text-gray-300 font-medium">
                                        Klik di sini &amp; tekan <span class="font-bold text-primary-600 dark:text-primary-400">Ctrl + V</span>
                                    </div>
                                    <p class="text-[11px] text-gray-400 dark:text-gray-500">atau pilih dari penyimpanan</p>
                                    <button type="button"
                                            onclick="event.stopPropagation(); window.__setActivePasteZone && window.__setActivePasteZone({{ $idx }}); document.getElementById('itemPictureInput_{{ $idx }}').click();"
                                            class="inline-flex items-center gap-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-2.5 py-1 text-[11px] font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 shadow-sm">
                                        Pilih Gambar
                                    </button>
                                </div>

                                <div id="itemPreviewWrap_{{ $idx }}" class="{{ $hasInitialImg ? '' : 'hidden' }} w-full space-y-2">
                                    <div class="relative mx-auto h-28 w-full overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center">
                                        <img id="itemPreviewImg_{{ $idx }}"
                                             src="{{ $item['picture_url'] ?? '' }}"
                                             alt="Preview"
                                             class="max-h-full max-w-full object-contain">
                                    </div>
                                    <div id="itemFileName_{{ $idx }}" class="truncate text-[11px] font-medium text-gray-600 dark:text-gray-300">
                                        {{ !empty($item['existing_picture']) ? basename($item['existing_picture']) : 'Image attached' }}
                                    </div>
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button"
                                                onclick="event.stopPropagation(); window.__setActivePasteZone && window.__setActivePasteZone({{ $idx }}); document.getElementById('itemPictureInput_{{ $idx }}').click();"
                                                class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50">
                                            Ganti
                                        </button>
                                        <button type="button"
                                                onclick="event.stopPropagation(); window.__clearItemPicture && window.__clearItemPicture({{ $idx }});"
                                                class="rounded border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 px-2 py-0.5 text-[11px] font-medium text-red-600 dark:text-red-400 hover:bg-red-100">
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Tombol Add Item berada di bawah daftar baris item agar tidak perlu scroll ke atas --}}
        <div class="px-5 py-3.5 bg-gray-50/80 dark:bg-gray-900/40 border-y border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
            <span class="text-xs text-gray-500 dark:text-gray-400">
                Ingin menambahkan barang lain?
            </span>
            <button type="button"
                    onclick="addItemRow(null, true)"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors shadow-sm">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                Add Item
            </button>
        </div>

        <div class="p-5 space-y-5">
            {{-- Alert Note --}}
            <div class="flex items-start gap-3 p-3.5 rounded-lg border border-amber-200 dark:border-amber-900/50 bg-amber-50 dark:bg-amber-900/20">
                <svg class="w-4 h-4 text-amber-600 dark:text-amber-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <div class="text-xs text-amber-800 dark:text-amber-300 leading-relaxed">
                    <span class="font-bold">PENTING:</span> Jika ingin order kembali (seperti sarung tangan, spidol, sapu, pengki), Anda <span class="font-semibold underline">HARUS MENYERAHKAN BEKAS</span> yang tidak terpakai.<br>
                    <span class="italic text-amber-700 dark:text-amber-400">(NOTE: IF YOU REPEAT ORDER FOR GLOVES, MARKERS, BROOM, DUSTPAN, YOU MUST RETURN THE UNUSED ITEM)</span>
                </div>
            </div>

            <div>
                <label for="general_note" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                    General Note
                </label>
                <input type="text"
                       id="general_note"
                       name="general_note"
                       value="{{ old('general_note', $isEdit ? ($consumableRequest->general_note ?? '') : '') }}"
                       placeholder="e.g. Request to Elsa"
                       class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
            </div>
        </div>
    </section>

    {{-- SECTION 3: Signatures & Department --}}
    <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Signatures & Department</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                Pick from the master list, type manually, or leave blank if not required.
            </p>
        </div>

        <div class="p-5 space-y-5">
            {{-- Department --}}
            <div class="max-w-md">
                <label for="department" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                    Department <span class="text-red-500">*</span>
                </label>

                @if(!$isAdminRole)
                    <input type="text"
                           id="department"
                           name="department"
                           value="{{ $defaultDepartment }}"
                           readonly
                           class="w-full h-9 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-sm px-3 cursor-not-allowed">
                @else
                    <select id="department"
                            name="department"
                            required
                            class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                        <option value="">— Select Department —</option>
                        @foreach(($departments ?? []) as $dept)
                            @php
                                $deptName = is_object($dept) ? ($dept->name ?? '') : (string) $dept;
                            @endphp
                            @if($deptName !== '')
                                <option value="{{ $deptName }}" {{ $defaultDepartment === $deptName ? 'selected' : '' }}>
                                    {{ $deptName }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                {{-- Request By --}}
                <div class="space-y-2">
                    <label for="request_by" class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                        Request By <span class="text-red-500">*</span>
                    </label>

                    @if(!$isAdminRole)
                        <input type="text"
                               id="request_by"
                               name="request_by"
                               value="{{ $defaultRequestBy }}"
                               readonly
                               class="w-full h-9 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-sm px-3 cursor-not-allowed">
                    @else
                        <select id="request_by_select"
                                onchange="syncSignerInput(this, 'request_by')"
                                class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                            <option value="">— Select from Master Signers —</option>
                            @foreach($signerList as $signer)
                                @php
                                    $signerName = $signer->name ?? '';
                                    $signerTitle = $signer->position ?? $signer->title ?? $signer->role ?? '';
                                    $label = $signerName . ($signerTitle ? ' — ' . $signerTitle : '');
                                @endphp
                                @if($signerName !== '')
                                    <option value="{{ $signerName }}"
                                            {{ $defaultRequestBy === $signerName ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endif
                            @endforeach
                        </select>

                        <input type="text"
                               id="request_by"
                               name="request_by"
                               value="{{ $defaultRequestBy }}"
                               placeholder="Type name manually..."
                               required
                               class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                    @endif
                </div>

                {{-- Approved By --}}
                <div class="space-y-2">
                    <label for="approved_by" class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                        Approved By
                    </label>

                    <select id="approved_by_select"
                            onchange="syncSignerInput(this, 'approved_by')"
                            class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                        <option value="">— Select from Master Signers —</option>
                        @foreach($signerList as $signer)
                            @php
                                $signerName = $signer->name ?? '';
                                $signerTitle = $signer->position ?? $signer->title ?? $signer->role ?? '';
                                $label = $signerName . ($signerTitle ? ' — ' . $signerTitle : '');
                            @endphp
                            @if($signerName !== '')
                                <option value="{{ $signerName }}"
                                        {{ $defaultApprovedBy === $signerName ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endif
                        @endforeach
                    </select>

                    <input type="text"
                           id="approved_by"
                           name="approved_by"
                           value="{{ $defaultApprovedBy }}"
                           placeholder="Type name manually (optional)"
                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                </div>

                {{-- Verified By --}}
                <div class="space-y-2">
                    <label for="verified_by" class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                        Verified By
                    </label>

                    <select id="verified_by_select"
                            onchange="syncSignerInput(this, 'verified_by')"
                            class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                        <option value="">— Select from Master Signers —</option>
                        @foreach($signerList as $signer)
                            @php
                                $signerName = $signer->name ?? '';
                                $signerTitle = $signer->position ?? $signer->title ?? $signer->role ?? '';
                                $label = $signerName . ($signerTitle ? ' — ' . $signerTitle : '');
                            @endphp
                            @if($signerName !== '')
                                <option value="{{ $signerName }}"
                                        {{ $defaultVerifiedBy === $signerName ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endif
                        @endforeach
                    </select>

                    <input type="text"
                           id="verified_by"
                           name="verified_by"
                           value="{{ $defaultVerifiedBy }}"
                           placeholder="Type name manually (optional)"
                           class="w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-colors">
                </div>
            </div>
        </div>
    </section>
</form>

<img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
     alt=""
     class="hidden"
     onload="(function(){
         if (window.__consumableFormHandlersReady) return;
         window.__consumableFormHandlersReady = true;

         window.__activePasteRowIndex = 0;

         function esc(str) {
             return String(str ?? '')
                 .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                 .replace(/>/g, '&gt;').replace(/&quot;/g, '&quot;');
         }

         window.syncSignerInput = function (sel, id) {
             const el = document.getElementById(id);
             if (el && sel.value) el.value = sel.value;
         };

         window.__updateItemNumbers = function () {
             const c = document.getElementById('itemsContainer');
             if (!c) return;
             const rows = c.querySelectorAll('.consumable-item-row');
             rows.forEach((r, i) => {
                 const t = r.querySelector('.item-row-number');
                 if (t) t.textContent = 'Item #' + (i + 1);
                 const b = r.querySelector('.remove-item-btn');
                 if (b) b.classList.toggle('hidden', rows.length <= 1);
             });
             const badge = document.getElementById('itemCounterBadge');
             if (badge) badge.textContent = rows.length + ' Item' + (rows.length > 1 ? 's' : '');
         };

         window.__setActivePasteZone = function (idx) {
             window.__activePasteRowIndex = idx;
             document.querySelectorAll('.picture-paste-zone').forEach(z => {
                 z.classList.remove('ring-2', 'ring-primary-500', 'border-primary-500', 'bg-primary-50/30', 'dark:bg-primary-900/10');
             });
             const target = document.getElementById('pasteZone_' + idx);
             if (target) target.classList.add('ring-2', 'ring-primary-500', 'border-primary-500', 'bg-primary-50/30', 'dark:bg-primary-900/10');
         };

         window.__applyImageFileToRow = function (idx, file) {
             if (!file || !file.type || !file.type.startsWith('image/')) return;
             const input = document.getElementById('itemPictureInput_' + idx);
             const wrap  = document.getElementById('itemPreviewWrap_' + idx);
             const img   = document.getElementById('itemPreviewImg_' + idx);
             const ph    = document.getElementById('itemPastePlaceholder_' + idx);
             const fn    = document.getElementById('itemFileName_' + idx);
             if (!input) return;

             const ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
             const safeName = (file.name && file.name !== 'image.png') ? file.name : ('item_' + (idx + 1) + '_' + Date.now() + '.' + ext);
             const normFile = new File([file], safeName, { type: file.type, lastModified: Date.now() });

             const dt = new DataTransfer();
             dt.items.add(normFile);
             input.files = dt.files;

             const reader = new FileReader();
             reader.onload = function (e) {
                 if (img) img.src = e.target.result;
                 if (fn) fn.textContent = safeName;
                 if (wrap) wrap.classList.remove('hidden');
                 if (ph) ph.classList.add('hidden');
             };
             reader.readAsDataURL(normFile);
         };

         window.__handleItemFileChange = function (idx, el) {
             if (el.files && el.files[0]) window.__applyImageFileToRow(idx, el.files[0]);
         };

         window.__handleDropImage = function (e, idx) {
             e.preventDefault();
             window.__setActivePasteZone(idx);
             if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                 window.__applyImageFileToRow(idx, e.dataTransfer.files[0]);
             }
         };

         window.__clearItemPicture = function (idx) {
             const input = document.getElementById('itemPictureInput_' + idx);
             const ex    = document.getElementById('existingPicture_' + idx);
             const wrap  = document.getElementById('itemPreviewWrap_' + idx);
             const img   = document.getElementById('itemPreviewImg_' + idx);
             const ph    = document.getElementById('itemPastePlaceholder_' + idx);
             if (input) input.value = '';
             if (ex) ex.value = '';
             if (img) img.src = '';
             if (wrap) wrap.classList.add('hidden');
             if (ph) ph.classList.remove('hidden');
         };

         window.__removeItemRow = function (btn) {
             const row = btn.closest('.consumable-item-row');
             if (row) row.remove();
             window.__updateItemNumbers();
         };

         window.addItemRow = function (data, scrollToNew) {
             const c = document.getElementById('itemsContainer');
             if (!c) return;
             const idx = parseInt(c.dataset.nextIdx || '1', 10);
             c.dataset.nextIdx = String(idx + 1);

             const units = Array.isArray(window.__UNIT_OPTIONS) && window.__UNIT_OPTIONS.length
                 ? window.__UNIT_OPTIONS
                 : ['Pcs', 'Unit', 'Set', 'Box', 'Rim', 'Pack', 'Botol', 'Roll', 'Kg', 'Liter'];
             const unitOptsHtml = units.map(u => `<option value='${esc(u)}' ${u === 'Pcs' ? 'selected' : ''}>${esc(u)}</option>`).join('');

             const row = document.createElement('div');
             row.className = 'consumable-item-row rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 sm:p-5 shadow-sm space-y-4 transition-all';
             row.dataset.rowIdx = idx;
             row.onclick = () => window.__setActivePasteZone(idx);

             row.innerHTML = `
                 <div class='flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-3'>
                     <div class='flex items-center gap-2'>
                         <span class='inline-flex h-6 w-6 items-center justify-center rounded-md bg-primary-50 dark:bg-primary-900/30 text-xs font-bold text-primary-600 dark:text-primary-400'>#</span>
                         <h3 class='item-row-number text-sm font-semibold text-gray-900 dark:text-white'>Item #${idx + 1}</h3>
                     </div>
                     <button type='button' onclick='window.__removeItemRow(this)' class='remove-item-btn inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30 transition-colors'>
                         <svg class='h-3.5 w-3.5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='2'><path stroke-linecap='round' stroke-linejoin='round' d='M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16' /></svg>
                         Remove
                     </button>
                 </div>
                 <div class='grid grid-cols-1 lg:grid-cols-12 gap-4'>
                     <div class='lg:col-span-8 space-y-3'>
                         <div class='grid grid-cols-1 sm:grid-cols-12 gap-3'>
                             <div class='sm:col-span-7'>
                                 <label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Item Name <span class='text-red-500'>*</span></label>
                                 <input type='text' name='items[${idx}][item_name]' required placeholder='e.g. Impact Wrench / Sarung Tangan' class='w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500'>
                             </div>
                             <div class='sm:col-span-2'>
                                 <label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Qty <span class='text-red-500'>*</span></label>
                                 <input type='number' name='items[${idx}][quantity]' value='1' min='1' step='any' required class='w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500'>
                             </div>
                             <div class='sm:col-span-3'>
                                 <label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Unit <span class='text-red-500'>*</span></label>
                                 <select name='items[${idx}][unit]' required class='w-full h-9 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500'>${unitOptsHtml}</select>
                             </div>
                         </div>
                         <div class='grid grid-cols-2 sm:grid-cols-4 gap-3'>
                             <div><label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Brand</label><input type='text' name='items[${idx}][brand]' placeholder='e.g. Makita' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                             <div><label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Type</label><input type='text' name='items[${idx}][type]' placeholder='e.g. Cordless' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                             <div><label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Model</label><input type='text' name='items[${idx}][model]' placeholder='e.g. DTW300' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                             <div><label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Capacity</label><input type='text' name='items[${idx}][capacity]' placeholder='e.g. 18V / 330Nm' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                         </div>
                         <div><label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Specifications / Note</label><input type='text' name='items[${idx}][specs]' placeholder='Additional specification details...' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                         <div class='grid grid-cols-1 sm:grid-cols-3 gap-2.5'>
                             <div><label class='block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1'>Purpose 1</label><input type='text' name='items[${idx}][purpose_1]' placeholder='Primary usage...' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                             <div><label class='block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1'>Purpose 2</label><input type='text' name='items[${idx}][purpose_2]' placeholder='Optional...' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                             <div><label class='block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1'>Purpose 3</label><input type='text' name='items[${idx}][purpose_3]' placeholder='Optional...' class='w-full h-8 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-xs px-2.5'></div>
                         </div>
                     </div>
                     <div class='lg:col-span-4 flex flex-col'>
                         <label class='block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1'>Item Picture (Pilih File / Paste Ctrl+V)</label>
                         <input type='hidden' id='existingPicture_${idx}' name='items[${idx}][existing_picture]' value=''>
                         <input type='file' id='itemPictureInput_${idx}' name='items[${idx}][picture]' accept='image/jpeg,image/png,image/webp' onchange='window.__handleItemFileChange(${idx}, this)' class='hidden'>
                         <div id='pasteZone_${idx}' tabindex='0' onfocus='window.__setActivePasteZone(${idx})' onclick='window.__setActivePasteZone(${idx})' ondragover='event.preventDefault()' ondrop='window.__handleDropImage(event, ${idx})' class='picture-paste-zone flex-1 min-h-[175px] rounded-xl border-2 border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/70 dark:bg-gray-900/40 p-3 flex flex-col items-center justify-center text-center cursor-pointer hover:border-primary-400 transition-all outline-none'>
                             <div id='itemPastePlaceholder_${idx}' class='space-y-2'>
                                 <div class='mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-gray-200/80 dark:bg-gray-700 text-gray-500 dark:text-gray-300'><svg class='h-5 w-5' fill='none' viewBox='0 0 24 24' stroke='currentColor' stroke-width='1.8'><path stroke-linecap='round' stroke-linejoin='round' d='M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z' /></svg></div>
                                 <div class='text-xs text-gray-600 dark:text-gray-300 font-medium'>Klik di sini &amp; tekan <span class='font-bold text-primary-600 dark:text-primary-400'>Ctrl + V</span></div>
                                 <p class='text-[11px] text-gray-400 dark:text-gray-500'>atau pilih dari penyimpanan</p>
                                 <button type='button' onclick='event.stopPropagation(); window.__setActivePasteZone(${idx}); document.getElementById(&quot;itemPictureInput_${idx}&quot;).click();' class='inline-flex items-center gap-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-2.5 py-1 text-[11px] font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 shadow-sm'>Pilih Gambar</button>
                             </div>
                             <div id='itemPreviewWrap_${idx}' class='hidden w-full space-y-2'>
                                 <div class='relative mx-auto h-28 w-full overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center'><img id='itemPreviewImg_${idx}' src='' alt='Preview' class='max-h-full max-w-full object-contain'></div>
                                 <div id='itemFileName_${idx}' class='truncate text-[11px] font-medium text-gray-600 dark:text-gray-300'>Image attached</div>
                                 <div class='flex items-center justify-center gap-2'>
                                     <button type='button' onclick='event.stopPropagation(); window.__setActivePasteZone(${idx}); document.getElementById(&quot;itemPictureInput_${idx}&quot;).click();' class='rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50'>Ganti</button>
                                     <button type='button' onclick='event.stopPropagation(); window.__clearItemPicture(${idx});' class='rounded border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/30 px-2 py-0.5 text-[11px] font-medium text-red-600 dark:text-red-400 hover:bg-red-100'>Hapus</button>
                                 </div>
                             </div>
                         </div>
                     </div>
                 </div>`;

             c.appendChild(row);
             window.__updateItemNumbers();
             window.__setActivePasteZone(idx);

             if (scrollToNew) {
                 row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                 const firstInput = row.querySelector('input[type=text]');
                 if (firstInput) firstInput.focus();
             }
         };

         document.addEventListener('paste', function (event) {
             const c = document.getElementById('itemsContainer');
             if (!c) return;
             const cd = event.clipboardData || window.clipboardData;
             if (!cd) return;

             let imgFile = null;
             if (cd.items) {
                 for (let i = 0; i < cd.items.length; i++) {
                     if (cd.items[i].kind === 'file' && cd.items[i].type.startsWith('image/')) {
                         imgFile = cd.items[i].getAsFile();
                         break;
                     }
                 }
             }
             if (!imgFile && cd.files) {
                 for (let i = 0; i < cd.files.length; i++) {
                     if (cd.files[i].type.startsWith('image/')) {
                         imgFile = cd.files[i];
                         break;
                     }
                 }
             }
             if (!imgFile) return;

             event.preventDefault();
             let targetIdx = window.__activePasteRowIndex ?? 0;
             if (!document.getElementById('itemPictureInput_' + targetIdx)) {
                 const firstRow = c.querySelector('.consumable-item-row');
                 if (firstRow) targetIdx = parseInt(firstRow.dataset.rowIdx || '0', 10);
             }
             window.__setActivePasteZone(targetIdx);
             window.__applyImageFileToRow(targetIdx, imgFile);
         });
     })()">