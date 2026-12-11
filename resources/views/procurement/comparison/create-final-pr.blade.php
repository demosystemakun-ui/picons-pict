{{-- resources/views/procurement/comparisons/final-pr/create.blade.php --}}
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

    // Scan screenshot hanya relevan kalau vendor pemenang BELUM dipilih
    $hasWinner = !is_null($winner);
    $showScanSection = $isAdmin && !$hasWinner;

    if (isset($displayWinnerItems) && $displayWinnerItems instanceof \Illuminate\Support\Collection) {
        $itemsToShow = $displayWinnerItems;
    } elseif ($winner && $winner->items && $winner->items->count() > 0) {
        $itemsToShow = $winner->items;
    } elseif ($winner && (float) ($winner->subtotal ?? $winner->total_price ?? 0) > 0) {
        $amount = (float) ($winner->subtotal ?? $winner->total_price);
        $itemsToShow = collect([(object) [
            'product_name' => $winner->vendor_name ?: ($procurement->description ?: 'Pembelian Manual'),
            'variant'      => $winner->marketplace ?: 'Input Manual / Toko',
            'quantity'     => 1,
            'unit_price'   => $amount,
            'subtotal'     => $amount,
        ]]);
    } else {
        $itemsToShow = collect();
    }

    $existingFinal = $procurement->finalComparison;

    // Normalisasi Master Data Signature (mendukung $masterSignatures / $signers / $signerOptions)
    $rawMasterSigners = collect($masterSignatures ?? $signers ?? $signerOptions ?? []);
    $masterSignatureItems = $rawMasterSigners->map(function ($item, $idx) {
        if (is_array($item)) {
            $name = trim((string) ($item['name'] ?? $item['signer_name'] ?? ''));
            $pos  = trim((string) ($item['position'] ?? $item['role'] ?? $item['title'] ?? ''));
            $key  = trim((string) ($item['key'] ?? $item['slug'] ?? \Illuminate\Support\Str::slug($pos ?: $name ?: 'signer-' . $idx, '_')));
        } elseif (is_object($item)) {
            $name = trim((string) ($item->name ?? $item->signer_name ?? ''));
            $pos  = trim((string) ($item->position ?? $item->role ?? $item->title ?? ''));
            $key  = trim((string) ($item->key ?? $item->slug ?? \Illuminate\Support\Str::slug($pos ?: $name ?: 'signer-' . $idx, '_')));
        } else {
            $name = trim((string) $item);
            $pos  = '';
            $key  = \Illuminate\Support\Str::slug($name ?: 'signer-' . $idx, '_');
        }

        if ($name === '' && $pos === '') {
            return null;
        }

        return [
            'key'      => $key !== '' ? $key : ('signer_' . $idx),
            'label'    => $pos !== '' ? $pos : $name,
            'name'     => $name,
            'position' => $pos,
        ];
    })->filter()->values();

    $resolvedSignerOptions = $masterSignatureItems
        ->pluck('name')
        ->filter(fn ($n) => $n !== '')
        ->unique()
        ->values()
        ->all();

    $rawPrNo = trim((string) $procurement->no);
    $fallbackSuffix = preg_match('/^[0-9]+\/PR\/(.+)$/', $rawPrNo, $mPr)
        ? $mPr[1]
        : ($rawPrNo ?: 'OPS/PICT');

    $existingFinalNo = $existingFinal?->final_number ?? null;
    $defaultFinalNumber = old('final_number')
        ?? ($existingFinalNo ?: ($suggestedFinalNumber ?? ('01/PR/' . $fallbackSuffix)));

    $defaultPrefix = preg_match('/^(\d{1,2})/', (string) $defaultFinalNumber, $mPref)
        ? str_pad($mPref[1], 2, '0', STR_PAD_LEFT)
        : '01';

    $suffixPart = preg_match('/^[0-9]+\/PR\/(.+)$/', (string) $defaultFinalNumber, $mSuf)
        ? $mSuf[1]
        : $fallbackSuffix;

    $attachmentsList = $procurement->attachments ?? collect();
    $initialPrItems = ($procurement->items && $procurement->items->count() > 0)
        ? $procurement->items
        : collect([(object) [
            'item_name' => $procurement->item_name ?? $procurement->description,
            'quantity'  => $procurement->quantity ?? 1,
            'unit'      => $procurement->unit ?? 'Pcs',
        ]]);

    $signerDefs = [
        ['key' => 'ops_mgr',        'name_field' => 'ops_mgr_name',        'label' => 'Ops. Manager',       'short' => 'Ops. Mgr',       'placeholder' => 'Cari / pilih Ops. Manager...'],
        ['key' => 'fem_mgr',        'name_field' => 'fem_mgr_name',        'label' => 'FEM. Manager',       'short' => 'FEM. Mgr',       'placeholder' => 'Cari / pilih FEM. Manager...'],
        ['key' => 'coo',            'name_field' => 'coo_name',            'label' => 'COO',                'short' => 'COO',            'placeholder' => 'Cari / pilih COO...'],
        ['key' => 'accounting_mgr', 'name_field' => 'accounting_mgr_name', 'label' => 'Accounting Manager', 'short' => 'Accounting Mgr', 'placeholder' => 'Cari / pilih Accounting Manager...'],
        ['key' => 'cfo',            'name_field' => 'cfo_name',            'label' => 'CFO',                'short' => 'CFO',            'placeholder' => 'Cari / pilih CFO...'],
        ['key' => 'ceo',            'name_field' => 'ceo_name',            'label' => 'CEO',                'short' => 'CEO',            'placeholder' => 'Cari / pilih CEO...'],
    ];

    // Gabungkan Master Signature yang belum ada di 6 peran standar
    $knownKeys = collect($signerDefs)->pluck('key')->all();
    $extraMasterDefs = $masterSignatureItems
        ->filter(fn ($m) => !in_array($m['key'], $knownKeys, true))
        ->map(fn ($m) => [
            'key'          => $m['key'],
            'name_field'   => null,
            'label'        => $m['label'],
            'short'        => $m['label'],
            'placeholder'  => 'Cari / pilih ' . $m['label'] . '...',
            'default_name' => $m['name'],
        ])
        ->values()
        ->all();

    $allSignerDefs = array_merge($signerDefs, $extraMasterDefs);

    $oldEnabledKeys = old('enabled_signers');
    $defaultEnabledKeys = collect($signerDefs)->filter(function ($def) use ($existingFinal, $procurement) {
        $nameVal = $existingFinal?->{$def['name_field']} ?? ($procurement->{$def['name_field']} ?? '');
        return trim((string) $nameVal) !== '';
    })->pluck('key')->values()->all();

    if (empty($defaultEnabledKeys)) {
        $defaultEnabledKeys = ['ops_mgr', 'fem_mgr', 'coo'];
    }

    $enabledSignerKeys = is_array($oldEnabledKeys) ? $oldEnabledKeys : $defaultEnabledKeys;
@endphp

<div class="max-w-5xl mx-auto space-y-6 pb-12">

    {{-- ═══ HEADER ═══ --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Create Final PR</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                PR Awal: <span class="font-mono font-medium text-gray-700 dark:text-gray-300">{{ $procurement->no }}</span>
                — {{ $procurement->description }}
            </p>
        </div>
        <a href="{{ route('procurement.comparisons.index', $procurement) }}"
           class="inline-flex items-center gap-1.5 self-start rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Back to Comparison
        </a>
    </div>

    {{-- ═══ ALERTS ═══ --}}
    @if(session('error'))
        <div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800/60 px-5 py-4">
            <p class="text-sm font-medium text-rose-800 dark:text-rose-300">{{ session('error') }}</p>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800/60 px-5 py-4">
            <p class="text-sm font-bold text-rose-800 dark:text-rose-300 mb-1">Ada kesalahan pengisian form:</p>
            <ul class="text-sm text-rose-700 dark:text-rose-400 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>• {{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ═══ SCAN VENDOR SCREENSHOTS WITH AI (ADMIN & SUPER ADMIN, HANYA JIKA BELUM ADA WINNER) ═══ --}}
    @if($showScanSection)
        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gradient-to-r from-emerald-50/70 to-teal-50/40 dark:from-emerald-900/20 dark:to-teal-900/10 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Scan Vendor Screenshots with AI</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Upload atau paste (Ctrl + V) screenshot nota/checkout &amp; halaman barang sebagai lampiran dan bahan evaluasi SAW</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/30 px-3 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                    AI Gemini Vision + Multi-Criteria SAW
                </span>
            </header>

            <div class="p-6 space-y-5">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                    <div id="aiDropzone"
                         onclick="document.getElementById('aiScreenshotInput').click()"
                         class="lg:col-span-8 cursor-pointer rounded-xl border-2 border-dashed border-teal-300/80 dark:border-teal-700 bg-teal-50/20 dark:bg-teal-900/10 hover:bg-teal-50/50 dark:hover:bg-teal-900/20 transition p-8 flex flex-col items-center justify-center text-center">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400 mb-3">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Click, drag &amp; drop, or paste screenshots with Ctrl + V (nota &amp; barang)</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">JPG, JPEG, PNG, WEBP (max 5 MB/file) — multiple files &amp; Ctrl + V allowed</p>
                        <p id="aiSelectedFilesLabel" class="text-xs font-medium text-teal-700 dark:text-teal-400 mt-2 hidden"></p>
                        <input type="file" id="aiScreenshotInput" name="screenshots[]" accept=".jpg,.jpeg,.png,.webp" multiple class="hidden">
                    </div>

                    <div class="lg:col-span-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30 p-4 flex flex-col justify-between">
                        <div>
                            <label for="screenshotType" class="block text-xs font-semibold text-gray-800 dark:text-gray-200 mb-2">Jenis Lampiran Screenshot</label>
                            <select id="screenshotType" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                                <option value="auto">Auto Detect (Nota / Barang)</option>
                                <option value="invoice">Nota / Checkout</option>
                                <option value="product">Halaman Barang</option>
                            </select>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-3 leading-relaxed">
                            Seleksi SAW per produk berlaku untuk gabungan 1 kali proses scan. Jika ada scan berikutnya dengan produk sejenis, scan baru diproses sebagai batch tersendiri.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan', $procurement) }}')"
                            class="w-full rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Shopee (Merge)
                    </button>
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan.monotaro', $procurement) }}')"
                            class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Monotaro
                    </button>
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan.others', $procurement) }}')"
                            class="w-full rounded-lg bg-rose-500 hover:bg-rose-600 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Other Marketplaces
                    </button>
                </div>
            </div>
        </section>
    @endif

    {{-- ═══ INFO PR & WINNER ═══ --}}
    <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gradient-to-r from-indigo-50 to-purple-50/50 dark:from-indigo-900/20 dark:to-purple-900/10 flex items-center gap-3">
            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Procurement Request Info</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Data dari PR Awal &amp; vendor pemenang (SAW multi-kriteria)</p>
            </div>
        </header>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
            <dl class="space-y-2.5">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">PR Number</dt>
                    <dd class="font-semibold text-gray-900 dark:text-white font-mono">{{ $procurement->no }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Description</dt>
                    <dd class="text-gray-700 dark:text-gray-300 text-right">{{ $procurement->description }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Department</dt>
                    <dd class="text-gray-700 dark:text-gray-300">{{ $procurement->department->name ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Request Date</dt>
                    <dd class="text-gray-700 dark:text-gray-300">{{ $procurement->created_at?->format('d/m/Y') ?? '-' }}</dd>
                </div>
            </dl>
            <dl class="space-y-2.5">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Winner Vendor</dt>
                    <dd class="font-semibold text-emerald-600 dark:text-emerald-400">
                        {{ $winner?->vendor_name ?? '-' }}
                        <span class="ml-1 text-xs font-medium text-amber-600 dark:text-amber-400">· ★ {{ number_format($winnerStar, 1) }}</span>
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Marketplace / Toko</dt>
                    <dd class="text-gray-700 dark:text-gray-300">{{ $winner?->marketplace ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Total Price</dt>
                    <dd class="font-bold text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) ($winner?->total_price ?? 0), 0, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Est. Delivery</dt>
                    <dd class="text-gray-700 dark:text-gray-300">{{ $winner?->estimated_delivery ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Terjual &amp; Penilaian</dt>
                    <dd class="text-gray-700 dark:text-gray-300 font-medium">
                        {{ number_format($winnerSold, 0, ',', '.') }} terjual · {{ number_format($winnerRev, 0, ',', '.') }} penilaian
                    </dd>
                </div>
            </dl>
        </div>
    </section>

    {{-- ═══ FORM FINAL PR ═══ --}}
    <form id="finalPrForm" action="{{ route('procurement.comparisons.final-pr.store', $procurement) }}" method="POST" class="space-y-6">
        @csrf
        <input type="hidden" name="custom_signatures_json" id="customSignaturesJsonInput" value="[]">

        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-visible">
            <header class="px-6 py-4 rounded-t-2xl border-b border-gray-100 dark:border-gray-700 bg-gradient-to-r from-teal-50 to-emerald-50/50 dark:from-teal-900/20 dark:to-emerald-900/10 flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-100 dark:bg-teal-900/50 text-teal-600 dark:text-teal-400">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Final PR Data</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Simpan sebagai draft untuk validasi format terlebih dahulu sebelum lanjut ke tanda tangan dan PO</p>
                </div>
            </header>

            <div class="p-6 space-y-4">

                {{-- BARIS 1: DATE & BUDGET TYPE --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Date <span class="text-rose-500">*</span>
                        </label>
                        <input type="date" name="request_date"
                               value="{{ old('request_date', $existingFinal?->request_date ? \Carbon\Carbon::parse($existingFinal->request_date)->format('Y-m-d') : date('Y-m-d')) }}"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('request_date') border-rose-400 @enderror"
                               required>
                        @error('request_date')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Budget Type <span class="text-rose-500">*</span>
                        </label>
                        @php $selectedBudget = old('budget_type', $existingFinal?->budget_type ?? ''); @endphp
                        <select name="budget_type"
                                class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('budget_type') border-rose-400 @enderror"
                                required>
                            <option value="">-- Select --</option>
                            <option value="Budgeted"     {{ $selectedBudget === 'Budgeted' ? 'selected' : '' }}>Budgeted</option>
                            <option value="Non Budgeted" {{ $selectedBudget === 'Non Budgeted' ? 'selected' : '' }}>Non Budgeted</option>
                        </select>
                        @error('budget_type')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 2: REQUEST BY & DIVISION --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Request By <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="request_by"
                               value="{{ old('request_by', $existingFinal?->request_by ?? $procurement->request_by) }}"
                               placeholder="e.g. drjandak"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('request_by') border-rose-400 @enderror"
                               required>
                        @error('request_by')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Division <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="division"
                               value="{{ old('division', $existingFinal?->division ?? $procurement->division) }}"
                               placeholder="e.g. HRGA"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('division') border-rose-400 @enderror"
                               required>
                        @error('division')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 3: PREPARED BY & FINAL DESCRIPTION --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Prepared By <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="prepared_by"
                               value="{{ old('prepared_by', $existingFinal?->prepared_by ?? $procurement->prepared_by) }}"
                               placeholder="e.g. adadadad"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('prepared_by') border-rose-400 @enderror"
                               required>
                        @error('prepared_by')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Final Description <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="final_description"
                               value="{{ old('final_description', $existingFinal?->final_description ?? $procurement->description) }}"
                               maxlength="255"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('final_description') border-rose-400 @enderror"
                               required>
                        @error('final_description')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- BARIS 4: FINAL PR NUMBER (INPUT MANUAL + SARAN OTOMATIS) --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                        Final PR Number
                        @if($isAdmin)
                            <span class="text-rose-500">*</span>
                        @endif
                    </label>

                    @if($isAdmin)
                        <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                            <div class="flex items-center sm:w-56 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 focus-within:border-teal-500 focus-within:ring-1 focus-within:ring-teal-500 overflow-hidden @error('final_number') border-rose-400 @enderror">
                                <input type="text" id="final_number_prefix"
                                       value="{{ $defaultPrefix }}"
                                       maxlength="2"
                                       class="w-14 text-center border-none bg-transparent text-gray-900 dark:text-white text-sm px-2 py-2 font-mono focus:ring-0 focus:outline-none"
                                       oninput="syncFinalNumberFromPrefix()">
                                <span class="text-sm font-mono text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-800 px-2.5 py-2 border-l border-gray-200 dark:border-gray-700 truncate"
                                      id="final_number_suffix"
                                      data-suffix="/PR/{{ $suffixPart }}">/PR/{{ $suffixPart }}</span>
                            </div>

                            <input type="text"
                                   name="final_number"
                                   id="final_number_full"
                                   value="{{ $defaultFinalNumber }}"
                                   maxlength="100"
                                   placeholder="Input manual atau otomatis, mis. 04/PR/OPS/PICT-XII-2026"
                                   class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 font-mono focus:border-teal-500 focus:ring-1 focus:ring-teal-500 @error('final_number') border-rose-400 @enderror"
                                   oninput="syncPrefixFromFinalNumber()"
                                   required>
                        </div>

                        <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                            Bisa diinput manual langsung di kolom nomor Final PR atau diubah 2 digit nomor urut di depan (saran otomatis: <span class="font-mono">{{ $suggestedFinalNumber ?? $defaultFinalNumber }}</span>).
                        </p>
                        @error('final_number')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    @else
                        <div class="flex items-center w-full rounded-lg border border-amber-200 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                            <svg class="w-4 h-4 text-amber-500 mr-2 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span class="text-sm text-amber-700 dark:text-amber-300">Nomor Final PR akan diisi oleh Admin saat proses review.</span>
                        </div>
                    @endif
                </div>

                {{-- REASON CHOOSE VENDOR (OPSIONAL) --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                        Reason Choose Vendor (Optional)
                    </label>
                    <textarea name="reason_choose_vendor" rows="3" maxlength="2000"
                              placeholder="Biarkan kosong jika ingin sistem membuat alasan otomatis."
                              class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 @error('reason_choose_vendor') border-rose-400 @enderror">{{ old('reason_choose_vendor', $existingFinal?->reason_choose_vendor ?? '') }}</textarea>
                    <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">Sistem akan otomatis membuat alasan pemilihan vendor jika kolom ini dikosongkan.</p>
                    @error('reason_choose_vendor')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                {{-- DROPDOWN MULTI-CEKLIS MASTER SIGNATURE + APPROVER NAMES AKTIF --}}
                <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">
                                Penandatangan (Master Signature)
                            </h3>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                Pilih &amp; centang jabatan/signer dari dropdown master agar hemat tempat. Hanya yang dicentang yang ikut disubmit.
                            </p>
                        </div>

                        <div class="relative" id="masterSignerPickerWrapper">
                            <button type="button"
                                    onclick="toggleMasterSignerPicker()"
                                    class="inline-flex items-center gap-2 rounded-lg border border-teal-500/60 bg-teal-50 dark:bg-teal-900/30 px-3.5 py-2 text-xs font-semibold text-teal-700 dark:text-teal-300 hover:bg-teal-100 dark:hover:bg-teal-900/50 transition">
                                <span>Pilih Signer</span>
                                <span id="selectedSignerCountBadge"
                                      class="inline-flex items-center justify-center rounded-full bg-teal-600 text-white text-[10px] font-bold px-1.5 py-0.5">
                                    {{ count($enabledSignerKeys) }}
                                </span>
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div id="masterSignerPickerDropdown"
                                 class="hidden absolute right-0 z-50 mt-1.5 w-80 max-w-[90vw] rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-xl overflow-hidden">
                                <div class="p-2.5 border-b border-gray-100 dark:border-gray-700 space-y-2">
                                    <input type="text"
                                           id="masterSignerSearch"
                                           placeholder="Cari jabatan / nama di master..."
                                           oninput="filterMasterSignerPicker()"
                                           class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-3 py-1.5 text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    <div class="flex items-center justify-between text-[11px]">
                                        <button type="button" onclick="setAllSigners(true)" class="text-teal-600 dark:text-teal-400 font-semibold hover:underline">Pilih Semua</button>
                                        <button type="button" onclick="setAllSigners(false)" class="text-gray-500 hover:text-rose-600 font-medium hover:underline">Kosongkan</button>
                                    </div>
                                </div>

                                <div class="max-h-64 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700/70">
                                    @foreach($allSignerDefs as $def)
                                        @php $isEnabled = in_array($def['key'], $enabledSignerKeys, true); @endphp
                                        <label data-master-signer-item="{{ strtolower($def['label'] . ' ' . ($def['default_name'] ?? '')) }}"
                                               class="flex items-center justify-between gap-2.5 px-3 py-2 text-xs cursor-pointer hover:bg-teal-50/70 dark:hover:bg-teal-900/20 transition">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <input type="checkbox"
                                                       name="enabled_signers[]"
                                                       value="{{ $def['key'] }}"
                                                       data-signer-toggle="{{ $def['key'] }}"
                                                       {{ $isEnabled ? 'checked' : '' }}
                                                       onchange="toggleSignerSection('{{ $def['key'] }}', this.checked)"
                                                       class="rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                                                <div class="truncate">
                                                    <div class="font-semibold text-gray-800 dark:text-gray-100 truncate">{{ $def['label'] }}</div>
                                                    @if(!empty($def['default_name']))
                                                        <div class="text-[10px] text-gray-500 dark:text-gray-400 truncate">{{ $def['default_name'] }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Daftar Approver Aktif (Compact) --}}
                    <div id="activeSignersEmptyState"
                         class="{{ count($enabledSignerKeys) > 0 ? 'hidden' : '' }} rounded-xl border border-dashed border-gray-300 dark:border-gray-600 px-4 py-3 text-xs text-gray-500 dark:text-gray-400 text-center">
                        Belum ada penandatangan dipilih. Klik <strong>Pilih Signer</strong> untuk mencentang dari Master Signature.
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        @foreach($allSignerDefs as $signerField)
                            @php
                                $sigKey = $signerField['key'];
                                $fieldName = $signerField['name_field'] ?? null;
                                $oldVal = $fieldName
                                    ? old($fieldName, $existingFinal?->{$fieldName} ?? ($procurement->{$fieldName} ?? ''))
                                    : ($signerField['default_name'] ?? '');
                                $dropdownId = 'signerDropdown_' . $sigKey;
                                $inputId = 'signerInput_' . $sigKey;
                                $isEnabled = in_array($sigKey, $enabledSignerKeys, true);
                            @endphp
                            <div data-signer-card="{{ $sigKey }}"
                                 data-signer-key="{{ $sigKey }}"
                                 data-signer-label="{{ $signerField['label'] }}"
                                 class="relative signer-search-wrapper {{ $isEnabled ? '' : 'hidden' }}">
                                <div class="flex items-center justify-between gap-1 mb-1.5">
                                    <label for="{{ $inputId }}" class="block text-xs font-medium text-gray-600 dark:text-gray-300 truncate">{{ $signerField['label'] }}</label>
                                    <button type="button"
                                            onclick="uncheckSigner('{{ $sigKey }}')"
                                            class="text-[10px] text-gray-400 hover:text-rose-600 font-medium"
                                            title="Hapus dari daftar TTD">
                                        Hapus
                                    </button>
                                </div>

                                <div class="relative flex items-center">
                                    <input type="text"
                                           id="{{ $inputId }}"
                                           @if($fieldName) name="{{ $fieldName }}" @endif
                                           value="{{ $oldVal }}"
                                           autocomplete="off"
                                           placeholder="{{ $signerField['placeholder'] }}"
                                           class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm pl-3 pr-14 py-2 focus:border-teal-500 focus:ring-1 focus:ring-teal-500"
                                           onfocus="openSignerDropdown('{{ $sigKey }}')"
                                           oninput="filterSignerDropdown('{{ $sigKey }}')">

                                    <button type="button"
                                            id="signerClear_{{ $sigKey }}"
                                            onclick="clearSignerInput('{{ $sigKey }}')"
                                            class="{{ $oldVal !== '' ? '' : 'hidden' }} absolute right-8 text-gray-400 hover:text-gray-600 px-1 text-xs font-bold"
                                            title="Clear">
                                        ×
                                    </button>

                                    <button type="button"
                                            onclick="toggleSignerDropdown('{{ $sigKey }}')"
                                            class="absolute right-2.5 text-gray-400 hover:text-gray-600"
                                            title="Toggle options">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>

                                <div id="{{ $dropdownId }}"
                                     class="hidden absolute z-50 mt-1 w-full max-h-52 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg py-1 text-sm">
                                    @forelse($resolvedSignerOptions as $optName)
                                        <button type="button"
                                                data-signer-option="{{ strtolower($optName) }}"
                                                onclick="selectSignerOption('{{ $sigKey }}', @js($optName))"
                                                class="w-full text-left px-3 py-2 text-xs text-gray-700 dark:text-gray-200 hover:bg-teal-50 dark:hover:bg-teal-900/30 hover:text-teal-700 dark:hover:text-teal-300 transition flex items-center justify-between">
                                            <span class="font-medium">{{ $optName }}</span>
                                            <span class="text-[10px] text-gray-400">Master</span>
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
        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Winner Items</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $itemsToShow->count() }} item(s) — otomatis dari vendor pemenang</p>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50">
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 w-12">No</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Product</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Qty</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Unit Price</th>
                            <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse($itemsToShow as $i => $item)
                            @php
                                $qtyVal = (float) ($item->quantity ?? $item->qty ?? 1);
                                $unitPriceVal = (float) ($item->unit_price ?? $item->price ?? 0);
                                $subtotalVal = (float) ($item->subtotal ?? ($qtyVal * $unitPriceVal));
                            @endphp
                            <tr>
                                <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $i + 1 }}</td>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-gray-900 dark:text-white">{{ $item->product_name ?? $item->item_name ?? '-' }}</div>
                                    @if(!empty($item->variant))
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $item->variant }}</div>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-center text-gray-700 dark:text-gray-300">{{ $qtyVal }}</td>
                                <td class="px-5 py-3 text-right text-gray-700 dark:text-gray-300">Rp {{ number_format($unitPriceVal, 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-right font-medium text-gray-900 dark:text-white">Rp {{ number_format($subtotalVal, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">No items</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50/80 dark:bg-gray-900/50">
                        <tr class="border-t border-gray-200 dark:border-gray-700">
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase">Subtotal</th>
                            <th class="px-5 py-2 text-right text-sm font-medium text-gray-900 dark:text-white">Rp {{ number_format((float) ($winner?->subtotal ?? 0), 0, ',', '.') }}</th>
                        </tr>
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase">Shipping</th>
                            <th class="px-5 py-2 text-right text-sm font-medium text-gray-900 dark:text-white">Rp {{ number_format((float) ($winner?->shipping_cost ?? 0), 0, ',', '.') }}</th>
                        </tr>
                        @if(($winner?->discount_voucher ?? 0) > 0)
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase">Discount</th>
                            <th class="px-5 py-2 text-right text-sm font-medium text-rose-600 dark:text-rose-400">- Rp {{ number_format((float) $winner->discount_voucher, 0, ',', '.') }}</th>
                        </tr>
                        @endif
                        <tr>
                            <th colspan="4" class="px-5 py-2 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase">Tax (PPN)</th>
                            <th class="px-5 py-2 text-right text-sm font-medium text-gray-900 dark:text-white">Rp {{ number_format((float) ($winner?->tax_ppn ?? 0), 0, ',', '.') }}</th>
                        </tr>
                        <tr class="border-t-2 border-gray-300 dark:border-gray-600">
                            <th colspan="4" class="px-5 py-3 text-right text-xs font-bold text-gray-900 dark:text-white uppercase">Total</th>
                            <th class="px-5 py-3 text-right text-base font-bold text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) ($winner?->total_price ?? 0), 0, ',', '.') }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        {{-- ═══ ACTION ═══ --}}
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <a href="{{ route('procurement.comparisons.index', $procurement) }}"
               class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                Cancel
            </a>

            <div class="flex flex-wrap items-center justify-end gap-2.5">
                @if($isAdmin)
                    <button type="button"
                            onclick="openFinalPrDecisionModal('revision')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-800 hover:bg-amber-100 transition">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        Revisi
                    </button>

                    <button type="button"
                            onclick="openFinalPrDecisionModal('rejected')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-100 transition">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Reject
                    </button>
                @endif

                <button type="button"
                        onclick="openSaveFinalPrModal()"
                        class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-teal-600 to-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:from-teal-700 hover:to-emerald-700 transition">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
                    </svg>
                    Save Draft
                </button>
            </div>
        </div>
    </form>
</div>

{{-- SAVE FINAL PR DRAFT PREVIEW MODAL --}}
<div id="saveFinalPrModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeSaveFinalPrModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3 bg-gray-50 dark:bg-gray-900/50">
                <div>
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Preview Paket Dokumen Sebelum Save Draft</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Susunan cetak: Halaman 1 (PR 1) → Halaman 2 (PR 2 / Draft) → Halaman 3 (Lampiran)</p>
                </div>
                <div class="inline-flex rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-1 text-xs">
                    <button type="button" data-preview-tab="pr1" onclick="switchPreviewTab('pr1')"
                            class="preview-tab-btn px-3 py-1.5 rounded-md font-semibold bg-indigo-600 text-white transition">
                        Hal 1 · PR 1
                    </button>
                    <button type="button" data-preview-tab="pr2" onclick="switchPreviewTab('pr2')"
                            class="preview-tab-btn px-3 py-1.5 rounded-md font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                        Hal 2 · PR 2
                    </button>
                    <button type="button" data-preview-tab="lampiran" onclick="switchPreviewTab('lampiran')"
                            class="preview-tab-btn px-3 py-1.5 rounded-md font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                        Hal 3 · Lampiran ({{ $attachmentsList->count() }})
                    </button>
                </div>
            </div>

            <div class="p-6 overflow-y-auto space-y-4 text-sm">
                <div id="previewPane_pr1" class="preview-pane rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-4 bg-white dark:bg-gray-900/30">
                    <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 pb-3">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Halaman 1 — PR 1 (Initial Purchase Request)</span>
                            <h4 class="text-lg font-bold font-mono text-gray-900 dark:text-white mt-0.5">{{ $procurement->no }}</h4>
                        </div>
                        <span class="rounded-full bg-emerald-100 dark:bg-emerald-900/40 px-3 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                            Status: {{ strtoupper((string) $procurement->status) }}
                        </span>
                    </div>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div><dt class="text-gray-500">Divisi</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $procurement->division ?: '-' }}</dd></div>
                        <div><dt class="text-gray-500">Tanggal PR 1</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $procurement->created_at?->format('d/m/Y') ?? '-' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Deskripsi</dt><dd class="font-semibold text-gray-900 dark:text-white">{{ $procurement->description ?: '-' }}</dd></div>
                    </dl>
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-300">
                                <tr>
                                    <th class="px-3 py-2">No</th>
                                    <th class="px-3 py-2">Barang Awal</th>
                                    <th class="px-3 py-2 text-center">Qty</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach($initialPrItems as $idx => $pi)
                                    <tr>
                                        <td class="px-3 py-2">{{ $idx + 1 }}</td>
                                        <td class="px-3 py-2 font-medium">{{ $pi->item_name ?? '-' }}</td>
                                        <td class="px-3 py-2 text-center">{{ $pi->quantity ?? 1 }} {{ $pi->unit ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div id="previewPane_pr2" class="preview-pane hidden rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-4 bg-white dark:bg-gray-900/30">
                    <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 pb-3">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-teal-600 dark:text-teal-400">Halaman 2 — PR 2 (Final Purchase Request Draft)</span>
                            <h4 id="previewFinalNumber" class="text-lg font-bold font-mono text-gray-900 dark:text-white mt-0.5">-</h4>
                        </div>
                        <span class="rounded-full bg-amber-100 dark:bg-amber-900/40 px-3 py-1 text-xs font-semibold text-amber-800 dark:text-amber-300">
                            DRAFT (Menunggu Validasi Format)
                        </span>
                    </div>
                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div><dt class="text-gray-500">Tanggal</dt><dd id="previewDate" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div><dt class="text-gray-500">Budget Type</dt><dd id="previewBudgetType" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div><dt class="text-gray-500">Vendor Pemenang</dt><dd class="font-semibold text-emerald-700 dark:text-emerald-400">{{ $winner?->vendor_name ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500">Request By</dt><dd id="previewRequestBy" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div><dt class="text-gray-500">Prepared By</dt><dd id="previewPreparedBy" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div><dt class="text-gray-500">Divisi</dt><dd id="previewDivision" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div class="sm:col-span-3"><dt class="text-gray-500">Final Description</dt><dd id="previewDescription" class="font-semibold text-gray-900 dark:text-white">-</dd></div>
                        <div class="sm:col-span-3"><dt class="text-gray-500">Reason Choose Vendor</dt><dd id="previewReason" class="text-gray-700 dark:text-gray-300 italic">-</dd></div>
                    </dl>
                    <div id="previewSignersList" class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs bg-gray-50 dark:bg-gray-800/70 rounded-lg p-3 border border-gray-200 dark:border-gray-700"></div>
                    <div class="flex items-center justify-end gap-6 text-xs pt-2 border-t border-gray-200 dark:border-gray-700">
                        <span class="text-gray-500">Subtotal: <strong class="text-gray-900 dark:text-white">Rp {{ number_format((float) ($winner?->subtotal ?? 0), 0, ',', '.') }}</strong></span>
                        <span class="text-gray-500">PPN: <strong class="text-gray-900 dark:text-white">Rp {{ number_format((float) ($winner?->tax_ppn ?? 0), 0, ',', '.') }}</strong></span>
                        <span class="text-emerald-700 dark:text-emerald-400 font-bold text-sm">Total: Rp {{ number_format((float) ($winner?->total_price ?? 0), 0, ',', '.') }}</span>
                    </div>
                </div>

                <div id="previewPane_lampiran" class="preview-pane hidden rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-3 bg-white dark:bg-gray-900/30">
                    <div class="border-b border-gray-200 dark:border-gray-700 pb-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">Halaman 3+ — Lampiran Bukti Vendor</span>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Screenshot nota/checkout &amp; halaman produk yang terlampir pada PR ini.</p>
                    </div>
                    @if($attachmentsList->count() > 0)
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            @foreach($attachmentsList as $att)
                                @php
                                    $rawPath = (string) ($att->file_path ?? '');
                                    $attUrl = $att->image_url ?? $att->url ?? null;
                                    if (!$attUrl && $rawPath !== '') {
                                        if (\Illuminate\Support\Str::startsWith($rawPath, ['http://', 'https://'])) {
                                            $attUrl = $rawPath;
                                        } elseif (!empty($att->disk) && config("filesystems.disks.{$att->disk}.url")) {
                                            $attUrl = rtrim((string) config("filesystems.disks.{$att->disk}.url"), '/') . '/' . ltrim($rawPath, '/');
                                        } else {
                                            $attUrl = asset('storage/' . ltrim($rawPath, '/'));
                                        }
                                    }
                                @endphp
                                <div class="rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden bg-gray-50 dark:bg-gray-800">
                                    @if($attUrl)
                                        <img src="{{ $attUrl }}" alt="{{ $att->attachment_type ?? 'Lampiran' }}" class="w-full h-32 object-cover">
                                    @endif
                                    <div class="px-2.5 py-1.5 text-[11px] font-medium text-gray-700 dark:text-gray-300 truncate">
                                        {{ strtoupper((string) ($att->attachment_type ?? 'evidence')) }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-gray-500 dark:text-gray-400 italic py-6 text-center">
                            Belum ada lampiran tersimpan di PR ini. Anda tetap bisa mencetak lampiran melalui halaman <strong>Cetak Bukti Gambar</strong>.
                        </p>
                    @endif
                </div>
            </div>

            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Disimpan sebagai draft — tidak langsung membuat PO.
                </span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeSaveFinalPrModal()" class="px-3.5 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Kembali Edit
                    </button>
                    <button type="button" id="confirmSaveDraftBtn" onclick="submitFinalPrForm(this)" class="px-4 py-2 text-sm font-semibold rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition disabled:opacity-60">
                        Konfirmasi &amp; Simpan Draft
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- REVISI / REJECT FINAL PR MODAL --}}
@if($isAdmin)
<div id="finalPrDecisionModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeFinalPrDecisionModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <form id="finalPrDecisionForm"
              action="{{ route('procurement.comparisons.final-pr.decision', $procurement) }}"
              method="POST"
              class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            @csrf
            <input type="hidden" name="decision" id="finalPrDecisionType" value="revision">

            <div class="flex items-start gap-3">
                <div id="finalPrDecisionIconWrap" class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-amber-100 text-amber-600">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 id="finalPrDecisionTitle" class="text-base font-bold text-gray-900 dark:text-white">Revisi Final PR</h3>
                    <p id="finalPrDecisionDesc" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Kembalikan proses ke perbandingan vendor / revisi data Final PR.
                    </p>
                </div>
            </div>

            <div>
                <label for="finalPrDecisionNotes" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                    Catatan <span class="text-rose-500">*</span>
                </label>
                <textarea id="finalPrDecisionNotes"
                          name="review_notes"
                          rows="3"
                          maxlength="1000"
                          placeholder="Tuliskan alasan revisi atau penolakan Final PR..."
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-amber-500 focus:ring-amber-500"
                          required></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button"
                        onclick="closeFinalPrDecisionModal()"
                        class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                    Cancel
                </button>
                <button type="submit"
                        id="finalPrDecisionSubmitBtn"
                        class="px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-amber-600 hover:bg-amber-700 shadow-sm transition">
                    Kirim Revisi
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function toggleMasterSignerPicker() {
        const dd = document.getElementById('masterSignerPickerDropdown');
        if (!dd) return;
        dd.classList.toggle('hidden');
        if (!dd.classList.contains('hidden')) {
            document.getElementById('masterSignerSearch')?.focus();
        }
    }

    function filterMasterSignerPicker() {
        const q = (document.getElementById('masterSignerSearch')?.value || '').trim().toLowerCase();
        document.querySelectorAll('[data-master-signer-item]').forEach(el => {
            const hay = el.getAttribute('data-master-signer-item') || '';
            el.classList.toggle('hidden', q !== '' && !hay.includes(q));
        });
    }

    function refreshSignerCounterAndPayload() {
        const checkedBoxes = Array.from(document.querySelectorAll('[data-signer-toggle]:checked'));
        const badge = document.getElementById('selectedSignerCountBadge');
        if (badge) badge.textContent = String(checkedBoxes.length);

        const emptyEl = document.getElementById('activeSignersEmptyState');
        if (emptyEl) emptyEl.classList.toggle('hidden', checkedBoxes.length > 0);

        const payload = checkedBoxes.map(cb => {
            const key = cb.getAttribute('data-signer-toggle');
            const card = document.querySelector(`[data-signer-card="${key}"]`);
            const label = card?.getAttribute('data-signer-label') || key;
            const name = (document.getElementById(`signerInput_${key}`)?.value || '').trim();
            return { key, role: label, name };
        });

        const hiddenJson = document.getElementById('customSignaturesJsonInput');
        if (hiddenJson) hiddenJson.value = JSON.stringify(payload);
    }

    function toggleSignerSection(key, checked) {
        document.querySelectorAll(`[data-signer-card="${key}"]`).forEach(el => {
            el.classList.toggle('hidden', !checked);
        });

        if (!checked) {
            const input = document.getElementById(`signerInput_${key}`);
            const clearBtn = document.getElementById(`signerClear_${key}`);
            if (input) input.value = '';
            if (clearBtn) clearBtn.classList.add('hidden');
        }

        refreshSignerCounterAndPayload();
    }

    function uncheckSigner(key) {
        const cb = document.querySelector(`[data-signer-toggle="${key}"]`);
        if (cb) cb.checked = false;
        toggleSignerSection(key, false);
    }

    function setAllSigners(checked) {
        document.querySelectorAll('[data-signer-toggle]').forEach(cb => {
            cb.checked = checked;
            toggleSignerSection(cb.getAttribute('data-signer-toggle'), checked);
        });
    }

    function openSignerDropdown(key) {
        document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => {
            if (el.id !== `signerDropdown_${key}`) el.classList.add('hidden');
        });
        const dd = document.getElementById(`signerDropdown_${key}`);
        if (dd) {
            dd.classList.remove('hidden');
            filterSignerDropdown(key);
        }
    }

    function toggleSignerDropdown(key) {
        const dd = document.getElementById(`signerDropdown_${key}`);
        if (!dd) return;
        const willOpen = dd.classList.contains('hidden');
        document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        if (willOpen) {
            dd.classList.remove('hidden');
            filterSignerDropdown(key);
            document.getElementById(`signerInput_${key}`)?.focus();
        }
    }

    function filterSignerDropdown(key) {
        const input = document.getElementById(`signerInput_${key}`);
        const dd = document.getElementById(`signerDropdown_${key}`);
        const clearBtn = document.getElementById(`signerClear_${key}`);
        if (!input || !dd) return;

        const q = (input.value || '').trim().toLowerCase();
        if (clearBtn) clearBtn.classList.toggle('hidden', q.length === 0);

        dd.querySelectorAll('[data-signer-option]').forEach(btn => {
            const label = btn.getAttribute('data-signer-option') || '';
            btn.classList.toggle('hidden', q.length > 0 && !label.includes(q));
        });
        refreshSignerCounterAndPayload();
    }

    function selectSignerOption(key, value) {
        const input = document.getElementById(`signerInput_${key}`);
        const dd = document.getElementById(`signerDropdown_${key}`);
        const clearBtn = document.getElementById(`signerClear_${key}`);
        if (input) input.value = value;
        if (clearBtn) clearBtn.classList.toggle('hidden', !value);
        if (dd) dd.classList.add('hidden');
        refreshSignerCounterAndPayload();
    }

    function clearSignerInput(key) {
        const input = document.getElementById(`signerInput_${key}`);
        const clearBtn = document.getElementById(`signerClear_${key}`);
        if (input) {
            input.value = '';
            input.focus();
        }
        if (clearBtn) clearBtn.classList.add('hidden');
        filterSignerDropdown(key);
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.signer-search-wrapper')) {
            document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        }
        if (!e.target.closest('#masterSignerPickerWrapper')) {
            document.getElementById('masterSignerPickerDropdown')?.classList.add('hidden');
        }
    });

    function syncFinalNumberFromPrefix() {
        const prefixInput = document.getElementById('final_number_prefix');
        const fullInput   = document.getElementById('final_number_full');
        const suffixEl    = document.getElementById('final_number_suffix');

        if (!prefixInput || !fullInput || !suffixEl) return;

        const prefix = prefixInput.value.replace(/\D/g, '').slice(0, 2);
        prefixInput.value = prefix;

        const suffixText = (suffixEl.dataset.suffix || suffixEl.textContent || '').trim();
        fullInput.value = prefix ? `${prefix}${suffixText}` : suffixText;
    }

    function syncPrefixFromFinalNumber() {
        const prefixInput = document.getElementById('final_number_prefix');
        const fullInput   = document.getElementById('final_number_full');
        if (!prefixInput || !fullInput) return;

        const match = fullInput.value.trim().match(/^(\d{1,2})/);
        if (match) prefixInput.value = match[1].padStart(2, '0');
    }

    function switchPreviewTab(tab) {
        document.querySelectorAll('.preview-pane').forEach(p => p.classList.add('hidden'));
        document.getElementById(`previewPane_${tab}`)?.classList.remove('hidden');

        document.querySelectorAll('.preview-tab-btn').forEach(btn => {
            const active = btn.dataset.previewTab === tab;
            btn.className = active
                ? 'preview-tab-btn px-3 py-1.5 rounded-md font-semibold bg-indigo-600 text-white transition'
                : 'preview-tab-btn px-3 py-1.5 rounded-md font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition';
        });
    }

    function populateSaveFinalPrPreview() {
        refreshSignerCounterAndPayload();
        const form = document.getElementById('finalPrForm');
        if (!form) return;

        const val = (name, fallback = '-') => {
            const el = form.elements[name];
            const v = el ? String(el.value || '').trim() : '';
            return v || fallback;
        };

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text;
        };

        setText('previewFinalNumber', val('final_number'));
        setText('previewDate', val('request_date'));
        setText('previewBudgetType', val('budget_type'));
        setText('previewRequestBy', val('request_by'));
        setText('previewPreparedBy', val('prepared_by'));
        setText('previewDivision', val('division'));
        setText('previewDescription', val('final_description'));
        setText('previewReason', val('reason_choose_vendor', 'Otomatis oleh sistem'));

        let signers = [];
        try {
            signers = JSON.parse(document.getElementById('customSignaturesJsonInput')?.value || '[]');
        } catch (_) {}

        const listEl = document.getElementById('previewSignersList');
        if (listEl) {
            listEl.innerHTML = signers.length
                ? signers.map(s => `
                    <div class="rounded border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/50 p-2 space-y-0.5">
                        <span class="text-gray-500 block text-[11px]">${escapeHtml(s.role)}</span>
                        <span class="font-medium text-gray-900 dark:text-white block">${escapeHtml(s.name || '-')}</span>
                    </div>
                `).join('')
                : '<div class="col-span-full text-gray-400 italic text-center">Tidak ada penandatangan dipilih</div>';
        }
    }

    let isSubmittingFinalPr = false;

    function resetSaveDraftButton() {
        isSubmittingFinalPr = false;
        const btn = document.getElementById('confirmSaveDraftBtn');
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Konfirmasi & Simpan Draft';
        }
    }

    function openSaveFinalPrModal() {
        const form = document.getElementById('finalPrForm');
        if (form && !form.reportValidity()) return;
        resetSaveDraftButton();
        populateSaveFinalPrPreview();
        switchPreviewTab('pr1');
        document.getElementById('saveFinalPrModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeSaveFinalPrModal() {
        document.getElementById('saveFinalPrModal')?.classList.add('hidden');
        document.body.style.overflow = '';
        resetSaveDraftButton();
    }

    function submitFinalPrForm(btn) {
        const form = document.getElementById('finalPrForm');
        if (!form || isSubmittingFinalPr) return;
        refreshSignerCounterAndPayload();
        if (!form.reportValidity()) {
            closeSaveFinalPrModal();
            return;
        }
        isSubmittingFinalPr = true;
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';
        }
        form.submit();
    }

    function openFinalPrDecisionModal(type) {
        const modal = document.getElementById('finalPrDecisionModal');
        const typeInput = document.getElementById('finalPrDecisionType');
        const titleEl = document.getElementById('finalPrDecisionTitle');
        const descEl = document.getElementById('finalPrDecisionDesc');
        const iconWrap = document.getElementById('finalPrDecisionIconWrap');
        const submitBtn = document.getElementById('finalPrDecisionSubmitBtn');
        if (!modal || !typeInput) return;

        const isReject = type === 'rejected';
        typeInput.value = isReject ? 'rejected' : 'revision';

        if (titleEl) titleEl.textContent = isReject ? 'Reject Final PR' : 'Revisi Final PR';
        if (descEl) {
            descEl.textContent = isReject
                ? 'Tolak pengajuan Final PR ini. Catatan penolakan akan disimpan ke riwayat PR.'
                : 'Kembalikan Final PR ke tahap revisi agar data/vendor dapat diperbaiki.';
        }
        if (iconWrap) {
            iconWrap.className = isReject
                ? 'flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-rose-100 text-rose-600'
                : 'flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-amber-100 text-amber-600';
        }
        if (submitBtn) {
            submitBtn.textContent = isReject ? 'Reject Final PR' : 'Kirim Revisi';
            submitBtn.className = isReject
                ? 'px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition'
                : 'px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-amber-600 hover:bg-amber-700 shadow-sm transition';
        }

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('finalPrDecisionNotes')?.focus(), 50);
    }

    function closeFinalPrDecisionModal() {
        document.getElementById('finalPrDecisionModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('DOMContentLoaded', refreshSignerCounterAndPayload);

    @if($showScanSection)
    (function () {
        const dropzone  = document.getElementById('aiDropzone');
        const fileInput = document.getElementById('aiScreenshotInput');
        const labelEl   = document.getElementById('aiSelectedFilesLabel');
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
                if (file && file.type.startsWith('image/')) dt.items.add(file);
            });
            aiFiles = Array.from(dt.files);
            if (fileInput) fileInput.files = dt.files;
            renderAiFileLabel();
        }

        fileInput?.addEventListener('change', (e) => {
            aiFiles = Array.from(e.target.files || []);
            renderAiFileLabel();
        });

        dropzone?.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('ring-2', 'ring-teal-500'); });
        dropzone?.addEventListener('dragleave', () => dropzone.classList.remove('ring-2', 'ring-teal-500'));
        dropzone?.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.classList.remove('ring-2', 'ring-teal-500');
            const dropped = Array.from(e.dataTransfer?.files || []);
            if (dropped.length) syncInputFiles(dropped);
        });

        document.addEventListener('paste', (e) => {
            const target = e.target;
            const isTextField = target && (
                (target.tagName === 'INPUT' && !['file', 'hidden'].includes((target.type || '').toLowerCase())) ||
                target.tagName === 'TEXTAREA' ||
                target.isContentEditable
            );

            const items = Array.from(e.clipboardData?.items || []);
            const pasted = items
                .filter(item => item.kind === 'file' && item.type.startsWith('image/'))
                .map((item, idx) => {
                    const blob = item.getAsFile();
                    const ext = (item.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                    return blob ? new File([blob], `clipboard-${Date.now()}-${idx + 1}.${ext}`, { type: item.type }) : null;
                })
                .filter(Boolean);

            if (pasted.length) {
                if (!isTextField) e.preventDefault();
                syncInputFiles(pasted);
            }
        });

        window.triggerAiScan = function (btnEl, endpointUrl) {
            const filesToSend = fileInput?.files?.length ? Array.from(fileInput.files) : aiFiles;
            if (!filesToSend.length) {
                fileInput?.click();
                return;
            }

            const originalText = btnEl ? btnEl.textContent : '';
            if (btnEl) {
                btnEl.disabled = true;
                btnEl.textContent = 'Scanning...';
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
            .then(() => window.location.reload())
            .catch(err => {
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.textContent = originalText;
                }
                alert(err.message || 'Terjadi kesalahan saat scan screenshot.');
            });
        };
    })();
    @endif

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeSaveFinalPrModal();
            closeFinalPrDecisionModal();
            document.getElementById('masterSignerPickerDropdown')?.classList.add('hidden');
            document.querySelectorAll('[id^="signerDropdown_"]').forEach(el => el.classList.add('hidden'));
        }
    });
</script>
@endpush