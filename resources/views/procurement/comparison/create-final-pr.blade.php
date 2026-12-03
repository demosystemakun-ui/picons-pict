@extends('layouts.app')

@section('title', 'Create Final PR')
@section('page-title', 'Create Final Purchase Request')

@section('content')
@php
    $winner = $procurement->winnerVendor;
    $winnerStar = (float) ($winner->rating_star ?? $winner->saw_rating ?? 0);
    $winnerSold = (int) ($winner->sold_count ?? 0);
    $winnerRev  = (int) ($winner->review_count ?? 0);
    $isAdmin = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']) ?? false;

    if (isset($displayWinnerItems) && $displayWinnerItems instanceof \Illuminate\Support\Collection) {
        $itemsToShow = $displayWinnerItems;
    } elseif ($winner && $winner->items && $winner->items->count() > 0) {
        $itemsToShow = $winner->items;
    } elseif (method_exists($procurement, 'items') && $procurement->items && $procurement->items->count() > 0) {
        $prItems = $procurement->items;
        $totalPrQty = max((float) $prItems->sum(fn ($i) => (float) ($i->quantity ?? $i->qty ?? 1)), 1.0);
        $vendorSubtotal = (float) ($winner->subtotal ?? $winner->total_price ?? 0);

        $itemsToShow = $prItems->map(function ($prItem) use ($totalPrQty, $vendorSubtotal) {
            $name = (string) ($prItem->item_name ?? $prItem->product_name ?? $prItem->name ?? 'Item');
            $qty  = max((float) ($prItem->quantity ?? $prItem->qty ?? 1), 1.0);
            $shareSubtotal = $vendorSubtotal > 0
                ? round(($qty / $totalPrQty) * $vendorSubtotal, 2)
                : ((float) ($prItem->unit_price ?? $prItem->price ?? 0) * $qty);
            $unitPrice = $qty > 0 ? round($shareSubtotal / $qty, 2) : 0;

            return (object) [
                'product_name' => $name,
                'variant'      => $prItem->variant ?? ($prItem->item_requirement_note ?? null),
                'quantity'     => $qty,
                'unit_price'   => $unitPrice,
                'subtotal'     => $shareSubtotal,
            ];
        });
    } elseif ($winner && (float) ($winner->subtotal ?? $winner->total_price ?? 0) > 0) {
        $amount = (float) ($winner->subtotal ?? $winner->total_price);
        $itemsToShow = collect([(object) [
            'product_name' => $procurement->description ?: ('Pembelian ' . $winner->vendor_name),
            'variant'      => $winner->marketplace ?: 'Toko / Manual',
            'quantity'     => 1,
            'unit_price'   => $amount,
            'subtotal'     => $amount,
        ]]);
    } else {
        $itemsToShow = collect();
    }

    $signerCandidates = collect();
    if (class_exists(\App\Models\User::class)) {
        try {
            $signerCandidates = \App\Models\User::query()
                ->select('id', 'name', 'email')
                ->whereNotNull('name')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'name' => trim((string) $u->name),
                    'role' => 'Staff / Approver',
                ]);
        } catch (\Throwable $e) {
            $signerCandidates = collect();
        }
    }

    $signerOptions = $signerCandidates->pluck('name')->filter()->unique()->values()->all();
@endphp

<div class="max-w-5xl mx-auto space-y-6 pb-12">

    {{-- ═══ HEADER ═══ --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900">Create Final PR</h1>
            <p class="mt-1 text-sm text-gray-500">
                PR Awal: <span class="font-mono font-medium text-gray-700">{{ $procurement->no }}</span>
                — {{ $procurement->description }}
            </p>
        </div>
        <a href="{{ route('procurement.comparisons.index', $procurement) }}"
           class="inline-flex items-center gap-1.5 self-start rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 transition">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Back to Comparison
        </a>
    </div>

    {{-- ═══ ALERTS ═══ --}}
    @if(session('error'))
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-5 py-4">
            <p class="text-sm font-medium text-rose-800">{{ session('error') }}</p>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-5 py-4">
            <p class="text-sm font-bold text-rose-800 mb-1">Ada kesalahan pengisian form:</p>
            <ul class="text-sm text-rose-700 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>• {{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ═══ SCAN VENDOR SCREENSHOTS WITH AI (HANYA ADMIN & SUPER ADMIN) ═══ --}}
    @if($isAdmin)
        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 bg-gradient-to-r from-emerald-50/70 to-teal-50/40 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Scan Vendor Screenshots with AI</h2>
                        <p class="text-xs text-gray-500">Upload atau paste (Ctrl + V) screenshot nota/checkout &amp; halaman barang sebagai lampiran dan bahan evaluasi SAW</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">
                    AI Gemini Vision + Multi-Criteria SAW
                </span>
            </header>

            <div class="p-6 space-y-5">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                    <div id="aiDropzone"
                         onclick="document.getElementById('aiScreenshotInput').click()"
                         class="lg:col-span-8 cursor-pointer rounded-xl border-2 border-dashed border-teal-300/80 bg-teal-50/20 hover:bg-teal-50/50 transition p-8 flex flex-col items-center justify-center text-center">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600 mb-3">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <p class="text-sm font-semibold text-gray-800">Click to select or paste screenshots with Ctrl + V (nota &amp; barang)</p>
                        <p class="text-xs text-gray-500 mt-1">JPG, JPEG, PNG, WEBP (max 5 MB/file) — multiple files &amp; Ctrl + V allowed</p>
                        <p id="aiSelectedFilesLabel" class="text-xs font-medium text-teal-700 mt-2 hidden"></p>
                        <input type="file" id="aiScreenshotInput" name="screenshots[]" accept=".jpg,.jpeg,.png,.webp" multiple class="hidden">
                    </div>

                    <div class="lg:col-span-4 rounded-xl border border-gray-200 bg-gray-50/50 p-4 flex flex-col justify-between">
                        <div>
                            <label for="screenshotType" class="block text-xs font-semibold text-gray-800 mb-2">Jenis Lampiran Screenshot</label>
                            <select id="screenshotType" class="w-full rounded-lg border-gray-300 bg-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                                <option value="auto">Auto Detect (Nota / Barang)</option>
                                <option value="invoice">Nota / Checkout</option>
                                <option value="product">Halaman Barang</option>
                            </select>
                        </div>
                        <p class="text-xs text-gray-500 mt-3 leading-relaxed">
                            Seleksi SAW per produk berlaku untuk gabungan 1 kali proses scan. Jika ada scan berikutnya dengan produk sejenis, scan baru diproses sebagai batch tersendiri.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <button type="button" onclick="triggerAiScan('{{ route('procurement.comparisons.scan', $procurement) }}')"
                            class="w-full rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition">
                        Scan Shopee (Merge)
                    </button>
                    <button type="button" onclick="triggerAiScan('{{ route('procurement.comparisons.scan.monotaro', $procurement) }}')"
                            class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition">
                        Scan Monotaro
                    </button>
                    <button type="button" onclick="triggerAiScan('{{ route('procurement.comparisons.scan.others', $procurement) }}')"
                            class="w-full rounded-lg bg-rose-500 hover:bg-rose-600 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition">
                        Scan Other Marketplaces
                    </button>
                </div>
            </div>
        </section>
    @endif

    {{-- ═══ INFO PR & WINNER ═══ --}}
    <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <header class="px-6 py-4 border-b border-gray-100 bg-gradient-to-r from-indigo-50 to-purple-50/50 flex items-center gap-3">
            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Procurement Request Info</h2>
                <p class="text-xs text-gray-500">Data dari PR Awal &amp; vendor pemenang (SAW multi-kriteria)</p>
            </div>
        </header>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
            <dl class="space-y-2.5">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">PR Number</dt>
                    <dd class="font-semibold text-gray-900 font-mono">{{ $procurement->no }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Description</dt>
                    <dd class="text-gray-700 text-right">{{ $procurement->description }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Department</dt>
                    <dd class="text-gray-700">{{ $procurement->department->name ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Request Date</dt>
                    <dd class="text-gray-700">{{ $procurement->created_at?->format('d/m/Y') ?? '-' }}</dd>
                </div>
            </dl>
            <dl class="space-y-2.5">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Winner Vendor</dt>
                    <dd class="font-semibold text-emerald-600">
                        {{ $winner->vendor_name }}
                        <span class="ml-1 text-xs font-medium text-amber-600">· ★ {{ number_format($winnerStar, 1) }}</span>
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Marketplace / Toko</dt>
                    <dd class="text-gray-700">{{ $winner->marketplace ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Total Price</dt>
                    <dd class="font-bold text-emerald-600">Rp {{ number_format($winner->total_price, 0, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Est. Delivery</dt>
                    <dd class="text-gray-700">{{ $winner->estimated_delivery ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Terjual &amp; Penilaian</dt>
                    <dd class="text-gray-700 font-medium">
                        {{ number_format($winnerSold, 0, ',', '.') }} terjual · {{ number_format($winnerRev, 0, ',', '.') }} penilaian
                    </dd>
                </div>
            </dl>
        </div>
    </section>

    {{-- ═══ FORM FINAL PR ═══ --}}
    <form id="finalPrForm" action="{{ route('procurement.comparisons.final-pr.store', $procurement) }}" method="POST" class="space-y-6">
        @csrf

        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 bg-gradient-to-r from-teal-50 to-emerald-50/50 flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-100 text-teal-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Final PR Data</h2>
                    <p class="text-xs text-gray-500">Lengkapi data untuk generate Final PR PDF</p>
                </div>
            </header>

            <div class="p-6 space-y-4">

                {{-- BARIS 1: DATE & BUDGET TYPE --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Date <span class="text-rose-500">*</span>
                        </label>
                        <input type="date" name="request_date"
                               value="{{ old('request_date', date('Y-m-d')) }}"
                               class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('request_date') border-rose-400 @enderror"
                               required>
                        @error('request_date')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Budget Type <span class="text-rose-500">*</span>
                        </label>
                        <select name="budget_type"
                                class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('budget_type') border-rose-400 @enderror"
                                required>
                            <option value="">-- Select --</option>
                            <option value="Budgeted"     {{ old('budget_type') === 'Budgeted' ? 'selected' : '' }}>Budgeted</option>
                            <option value="Non Budgeted" {{ old('budget_type') === 'Non Budgeted' ? 'selected' : '' }}>Non Budgeted</option>
                        </select>
                        @error('budget_type')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 2: REQUEST BY & DIVISION --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Request By <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="request_by"
                               value="{{ old('request_by', $procurement->request_by) }}"
                               placeholder="e.g. drjandak"
                               class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('request_by') border-rose-400 @enderror"
                               required>
                        @error('request_by')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Division <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="division"
                               value="{{ old('division', $procurement->division) }}"
                               placeholder="e.g. HRGA"
                               class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('division') border-rose-400 @enderror"
                               required>
                        @error('division')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 3: PREPARED BY & FINAL DESCRIPTION --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Prepared By <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="prepared_by"
                               value="{{ old('prepared_by', $procurement->prepared_by) }}"
                               placeholder="e.g. adadadad"
                               class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('prepared_by') border-rose-400 @enderror"
                               required>
                        @error('prepared_by')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                            Final Description <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="final_description"
                               value="{{ old('final_description', $procurement->description) }}"
                               maxlength="255"
                               class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('final_description') border-rose-400 @enderror"
                               required>
                        @error('final_description')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 4: FINAL PR NUMBER --}}
                @php
                    $defaultFinalNumber = old('final_number')
                        ?? ($suggestedFinalNumber ?? ('01/PR/' . preg_replace('/^[0-9]+\/PR\//', '', $procurement->no)));
                    $defaultPrefix = substr($defaultFinalNumber, 0, 2);
                    $suffixPart = preg_replace('/^[0-9]+\/PR\//', '', $defaultFinalNumber);
                @endphp
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Final PR Number
                        @if($isAdmin)
                            <span class="text-rose-500">*</span>
                        @endif
                    </label>

                    @if($isAdmin)
                        <div class="flex items-center w-full rounded-lg border border-gray-300 bg-white focus-within:border-teal-500 focus-within:ring-1 focus-within:ring-teal-500 overflow-hidden @error('final_number') border-rose-400 @enderror">
                            <input type="text" id="final_number_prefix"
                                   value="{{ $defaultPrefix }}"
                                   maxlength="2"
                                   class="w-16 text-center border-none text-sm px-2 py-2 font-mono focus:ring-0 focus:outline-none"
                                   oninput="updateFinalNumber()">

                            <span class="text-sm font-mono text-gray-500 bg-gray-50 px-3 py-2 border-l border-gray-200 w-full" id="final_number_suffix">/PR/{{ $suffixPart }}</span>
                        </div>

                        <input type="hidden" name="final_number" id="final_number_full" value="{{ $defaultFinalNumber }}">

                        <p class="mt-1.5 text-xs text-gray-500">Isi 2 digit nomor urut di depan. Format bulan Romawi dan tahun otomatis mengikuti saran sistem.</p>
                        @error('final_number')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    @else
                        <div class="flex items-center w-full rounded-lg border border-amber-200 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                            <svg class="w-4 h-4 text-amber-500 mr-2 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span class="text-sm text-amber-700 dark:text-amber-300">Nomor Final PR akan diisi oleh Admin saat proses review.</span>
                        </div>
                    @endif
                </div>

                {{-- REASON CHOOSE VENDOR (OPSIONAL) --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Reason Choose Vendor (Optional)
                    </label>
                    <textarea name="reason_choose_vendor" rows="3" maxlength="2000"
                              placeholder="Biarkan kosong jika ingin sistem membuat alasan otomatis."
                              class="w-full rounded-lg border-gray-300 text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('reason_choose_vendor') border-rose-400 @enderror">{{ old('reason_choose_vendor') }}</textarea>
                    <p class="mt-1 text-[11px] text-gray-500">Sistem akan otomatis membuat alasan pemilihan vendor jika kolom ini dikosongkan.</p>
                    @error('reason_choose_vendor')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                {{-- APPROVER NAMES (SEARCHABLE SELECT) --}}
                <div class="pt-2 border-t border-gray-100">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h3 class="text-xs font-semibold text-gray-700 uppercase tracking-wide">Approver Names (Searchable Select)</h3>
                        <span class="text-[11px] text-gray-400">Ketik untuk mencari atau pilih signer</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        @foreach([
                            ['name' => 'accounting_mgr_name', 'label' => 'Accounting Manager', 'placeholder' => 'Cari / pilih Accounting Manager...'],
                            ['name' => 'cfo_name', 'label' => 'CFO', 'placeholder' => 'Cari / pilih CFO...'],
                            ['name' => 'ceo_name', 'label' => 'CEO', 'placeholder' => 'Cari / pilih CEO...'],
                        ] as $signerField)
                            @php
                                $fieldName = $signerField['name'];
                                $oldVal = old($fieldName, '');
                                $dropdownId = 'signerDropdown_' . $fieldName;
                                $inputId = 'signerInput_' . $fieldName;
                            @endphp
                            <div class="relative signer-search-wrapper" data-field="{{ $fieldName }}">
                                <label for="{{ $inputId }}" class="block text-xs font-medium text-gray-600 mb-1.5">{{ $signerField['label'] }}</label>
                                <div class="relative flex items-center">
                                    <input type="text"
                                           id="{{ $inputId }}"
                                           name="{{ $fieldName }}"
                                           value="{{ $oldVal }}"
                                           autocomplete="off"
                                           placeholder="{{ $signerField['placeholder'] }}"
                                           class="w-full rounded-lg border border-gray-300 bg-white text-sm pl-3 pr-14 py-2 focus:border-teal-500 focus:ring-1 focus:ring-teal-500"
                                           onfocus="openSignerDropdown('{{ $fieldName }}')"
                                           oninput="filterSignerDropdown('{{ $fieldName }}')">

                                    <button type="button"
                                            id="signerClear_{{ $fieldName }}"
                                            onclick="clearSignerInput('{{ $fieldName }}')"
                                            class="{{ $oldVal !== '' ? '' : 'hidden' }} absolute right-8 text-gray-400 hover:text-gray-600 px-1 text-xs font-bold"
                                            title="Clear">
                                        ×
                                    </button>

                                    <button type="button"
                                            onclick="toggleSignerDropdown('{{ $fieldName }}')"
                                            class="absolute right-2.5 text-gray-400 hover:text-gray-600"
                                            title="Toggle options">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>

                                <div id="{{ $dropdownId }}"
                                     class="hidden absolute z-30 mt-1 w-full max-h-52 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg py-1 text-sm">
                                    @forelse($signerOptions as $optName)
                                        <button type="button"
                                                data-signer-option="{{ strtolower($optName) }}"
                                                onclick="selectSignerOption('{{ $fieldName }}', @js($optName))"
                                                class="w-full text-left px-3 py-2 text-xs text-gray-700 hover:bg-teal-50 hover:text-teal-700 transition flex items-center justify-between">
                                            <span class="font-medium">{{ $optName }}</span>
                                            <span class="text-[10px] text-gray-400">Signer</span>
                                        </button>
                                    @empty
                                        <div class="px-3 py-2 text-xs text-gray-400">
                                            Ketik nama signer secara langsung pada kolom di atas.
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- ═══ WINNER ITEMS (READ-ONLY) ═══ --}}
        <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                <h2 class="text-sm font-semibold text-gray-900">Winner Items</h2>
                <p class="text-xs text-gray-500">{{ $itemsToShow->count() }} item(s) — otomatis dari vendor pemenang / PR</p>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 bg-gray-50/80">
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 w-12">No</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500">Product</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 text-center">Qty</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 text-right">Unit Price</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($itemsToShow as $i => $item)
                            @php
                                $qtyVal = (float) ($item->quantity ?? $item->qty ?? 1);
                                $unitPriceVal = (float) ($item->unit_price ?? $item->price ?? 0);
                                $subtotalVal = (float) ($item->subtotal ?? ($qtyVal * $unitPriceVal));
                            @endphp
                            <tr>
                                <td class="px-5 py-3 text-gray-500">{{ $i + 1 }}</td>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-gray-900">{{ $item->product_name ?? $item->item_name ?? '-' }}</div>
                                    @if(!empty($item->variant))
                                        <div class="text-xs text-gray-500">{{ $item->variant }}</div>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-center">{{ $qtyVal }}</td>
                                <td class="px-5 py-3 text-right">Rp {{ number_format($unitPriceVal, 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-right font-medium">Rp {{ number_format($subtotalVal, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500">No items</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50/80">
                        <tr class="border-t border-gray-200">
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 uppercase">Subtotal</th>
                            <th class="px-5 py-2 text-right text-sm font-medium">Rp {{ number_format($winner->subtotal, 0, ',', '.') }}</th>
                        </tr>
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 uppercase">Shipping</th>
                            <th class="px-5 py-2 text-right text-sm font-medium">Rp {{ number_format($winner->shipping_cost, 0, ',', '.') }}</th>
                        </tr>
                        @if($winner->discount_voucher > 0)
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 uppercase">Discount</th>
                            <th class="px-5 py-2 text-right text-sm font-medium text-rose-600">- Rp {{ number_format($winner->discount_voucher, 0, ',', '.') }}</th>
                        </tr>
                        @endif
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 uppercase">Tax (PPN)</th>
                            <th class="px-5 py-2 text-right text-sm font-medium">Rp {{ number_format($winner->tax_ppn, 0, ',', '.') }}</th>
                        </tr>
                        <tr class="border-t-2 border-gray-300">
                            <th colspan="4" class="px-5 py-3 text-right text-xs font-bold text-gray-900 uppercase">Total</th>
                            <th class="px-5 py-3 text-right text-base font-bold text-emerald-600">Rp {{ number_format($winner->total_price, 0, ',', '.') }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        {{-- ═══ ACTION ═══ --}}
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
            <a href="{{ route('procurement.comparisons.index', $procurement) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                Cancel
            </a>
            <button type="button"
                    onclick="openSaveFinalPrModal()"
                    class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-teal-600 to-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:from-teal-700 hover:to-emerald-700 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
                </svg>
                Save Data
            </button>
        </div>
    </form>
</div>

{{-- SAVE FINAL PR CONFIRMATION MODAL --}}
<div id="saveFinalPrModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeSaveFinalPrModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-emerald-100 text-emerald-600">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-gray-900">Save Final PR Data</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Are you sure you want to save this Final PR data? PDF will be generated after approval.</p>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeSaveFinalPrModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition">Cancel</button>
                <button type="button" onclick="submitFinalPrForm()" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition">Save Data</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openSignerDropdown(fieldName) {
        document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => {
            if (el.id !== `signerDropdown_${fieldName}`) {
                el.classList.add('hidden');
            }
        });
        const dd = document.getElementById(`signerDropdown_${fieldName}`);
        if (dd) {
            dd.classList.remove('hidden');
            filterSignerDropdown(fieldName);
        }
    }

    function toggleSignerDropdown(fieldName) {
        const dd = document.getElementById(`signerDropdown_${fieldName}`);
        if (!dd) return;
        const willOpen = dd.classList.contains('hidden');
        document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        if (willOpen) {
            dd.classList.remove('hidden');
            filterSignerDropdown(fieldName);
            document.getElementById(`signerInput_${fieldName}`)?.focus();
        }
    }

    function filterSignerDropdown(fieldName) {
        const input = document.getElementById(`signerInput_${fieldName}`);
        const dd = document.getElementById(`signerDropdown_${fieldName}`);
        const clearBtn = document.getElementById(`signerClear_${fieldName}`);
        if (!input || !dd) return;

        const q = (input.value || '').trim().toLowerCase();
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', q.length === 0);
        }

        dd.querySelectorAll('[data-signer-option]').forEach(btn => {
            const label = btn.getAttribute('data-signer-option') || '';
            btn.classList.toggle('hidden', q.length > 0 && !label.includes(q));
        });
    }

    function selectSignerOption(fieldName, value) {
        const input = document.getElementById(`signerInput_${fieldName}`);
        const dd = document.getElementById(`signerDropdown_${fieldName}`);
        const clearBtn = document.getElementById(`signerClear_${fieldName}`);
        if (input) {
            input.value = value;
        }
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !value);
        }
        if (dd) {
            dd.classList.add('hidden');
        }
    }

    function clearSignerInput(fieldName) {
        const input = document.getElementById(`signerInput_${fieldName}`);
        const clearBtn = document.getElementById(`signerClear_${fieldName}`);
        if (input) {
            input.value = '';
            input.focus();
        }
        if (clearBtn) {
            clearBtn.classList.add('hidden');
        }
        filterSignerDropdown(fieldName);
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.signer-search-wrapper')) {
            document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        }
    });

    function updateFinalNumber() {
        const prefixInput = document.getElementById('final_number_prefix');
        const hiddenInput = document.getElementById('final_number_full');
        const suffixEl    = document.getElementById('final_number_suffix');

        if (!prefixInput || !hiddenInput || !suffixEl) return;

        let prefix = prefixInput.value.replace(/\D/g, '');
        if (prefix.length > 2) prefix = prefix.slice(0, 2);
        prefixInput.value = prefix;

        const suffixText = suffixEl.innerText.trim();
        hiddenInput.value = prefix + suffixText;
    }

    function openSaveFinalPrModal() {
        const form = document.getElementById('finalPrForm');
        if (form && !form.reportValidity()) return;
        document.getElementById('saveFinalPrModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeSaveFinalPrModal() {
        document.getElementById('saveFinalPrModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    function submitFinalPrForm() {
        const form = document.getElementById('finalPrForm');
        if (form) form.submit();
    }

    @if($isAdmin)
    (function () {
        const fileInput = document.getElementById('aiScreenshotInput');
        const labelEl = document.getElementById('aiSelectedFilesLabel');
        let aiFiles = [];

        function renderAiFileLabel() {
            if (!labelEl) return;
            if (!aiFiles.length) {
                labelEl.classList.add('hidden');
                labelEl.textContent = '';
                return;
            }
            labelEl.classList.remove('hidden');
            labelEl.textContent = `${aiFiles.length} screenshot dipilih: ${aiFiles.map(f => f.name).join(', ')}`;
        }

        function syncInputFiles(newFiles) {
            const dt = new DataTransfer();
            [...aiFiles, ...newFiles].forEach(file => {
                if (file && file.type.startsWith('image/')) {
                    dt.items.add(file);
                }
            });
            aiFiles = Array.from(dt.files);
            if (fileInput) fileInput.files = dt.files;
            renderAiFileLabel();
        }

        fileInput?.addEventListener('change', (e) => {
            aiFiles = Array.from(e.target.files || []);
            renderAiFileLabel();
        });

        document.addEventListener('paste', (e) => {
            const items = Array.from(e.clipboardData?.items || []);
            const pasted = items
                .filter(item => item.type.startsWith('image/'))
                .map((item, idx) => {
                    const blob = item.getAsFile();
                    const ext = (item.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                    return blob ? new File([blob], `clipboard-${Date.now()}-${idx + 1}.${ext}`, { type: item.type }) : null;
                })
                .filter(Boolean);

            if (pasted.length) {
                syncInputFiles(pasted);
            }
        });

        window.triggerAiScan = function (endpointUrl) {
            const filesToSend = fileInput?.files?.length ? Array.from(fileInput.files) : aiFiles;
            if (!filesToSend.length) {
                fileInput?.click();
                return;
            }

            const formData = new FormData();
            filesToSend.forEach(file => formData.append('screenshots[]', file));
            const typeVal = document.getElementById('screenshotType')?.value;
            if (typeVal) formData.append('screenshot_type', typeVal);

            fetch(endpointUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: formData
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Scan failed');
                return data;
            })
            .then(() => {
                window.location.reload();
            })
            .catch(err => {
                alert(err.message || 'Terjadi kesalahan saat scan screenshot.');
            });
        };
    })();
    @endif

    document.addEventListener('DOMContentLoaded', () => {
        updateFinalNumber();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeSaveFinalPrModal();
            document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        }
    });
</script>
@endpush