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

    // Kategori Unit Lengkap (Umum, ATK, Cairan/Kebersihan, Berat/Panjang, Master DB)
    $unitCategories = [
        'Satuan & Kemasan Umum' => [
            'Pcs', 'Unit', 'Set', 'Pair', 'Pack', 'Pak', 'Box', 'Dus', 'Carton', 'Lusin', 'Gross', 'Lot',
        ],
        'Kertas & ATK' => [
            'Rim', 'Sheet', 'Lembar', 'Book', 'Buku', 'Pad', 'Roll', 'Tube',
        ],
        'Cairan & Kebersihan' => [
            'Bottle', 'Botol', 'Can', 'Kaleng', 'Gallon', 'Galon', 'Jerigen', 'Drum', 'Liter', 'Ml', 'Sachet', 'Pouch',
        ],
        'Berat & Ukuran Panjang' => [
            'Kg', 'Gram', 'Ons', 'Ton', 'Meter', 'Cm', 'Inch', 'Feet', 'Bag', 'Karung', 'Sack',
        ],
    ];

    $dbUnits = \App\Models\Unit::orderBy('name')->get();
    if ($dbUnits->isNotEmpty()) {
        $existingFlat = collect($unitCategories)->flatten()->map(fn ($v) => strtolower($v))->all();
        $extraDbUnits = $dbUnits->map(fn ($u) => $u->code ?: $u->name)
            ->filter(fn ($val) => !empty($val) && !in_array(strtolower($val), $existingFlat, true))
            ->unique()
            ->values()
            ->all();

        if (!empty($extraDbUnits)) {
            $unitCategories['Lainnya (Master Unit)'] = $extraDbUnits;
        }
    }

    $initialItems = old('items');
    if (!is_array($initialItems)) {
        $initialItems = $isEdit
            ? ($consumableRequest->items ?? collect())->map(function ($item) {
                $picPath = (string) ($item->picture ?? '');
                $picUrl = '';
                if ($picPath !== '') {
                    if (preg_match('/^https?:\/\//i', $picPath)) {
                        $picUrl = $picPath;
                    } else {
                        try {
                            $picUrl = \Illuminate\Support\Facades\Storage::disk('r2')->url($picPath);
                        } catch (\Throwable $e) {
                            $picUrl = asset('storage/' . ltrim($picPath, '/'));
                        }
                    }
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
                    'unit'             => !empty($item->unit) ? $item->unit : 'Pcs',
                    'existing_picture' => $picPath,
                    'picture_url'      => $picUrl,
                ];
            })->values()->all()
            : [];
    }

    $defaultApprovedBy = old('approved_by', $isEdit ? ($consumableRequest->approved_by ?? '') : '');
    $defaultVerifiedBy = old('verified_by', $isEdit ? ($consumableRequest->verified_by ?? '') : '');
@endphp


<script>
    window.__UNIT_OPTIONS = @json($units ?? []);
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
        <div class="p-5 border-b border-gray-100 dark:border-gray-700">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Item List</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                Item details, purpose, and picture (klik kotak gambar lalu tekan <kbd class="px-1.5 py-0.5 text-[10px] font-mono bg-gray-100 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded">Ctrl + V</kbd> atau upload file)
            </p>
        </div>

        {{-- Container untuk baris-baris item yang di-generate JS --}}
        <div class="p-5 space-y-4 bg-gray-50/50 dark:bg-gray-900/20" id="itemsContainer"></div>

        {{-- Tombol Add Item di bawah daftar item agar tidak perlu scroll ke atas --}}
        <div class="px-5 py-3.5 bg-gray-50/80 dark:bg-gray-900/40 border-y border-gray-100 dark:border-gray-700 flex items-center justify-between gap-3">
            <span class="text-xs text-gray-500 dark:text-gray-400">Ingin menambahkan barang lain?</span>
            <button type="button"
                    onclick="addItemRow(null, true)"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3.5 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors shadow-sm">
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