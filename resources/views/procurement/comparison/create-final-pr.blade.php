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

    // 1. Ambil Master Signature langsung dari Signer
    $rawMaster = $masterSignatures ?? $signers ?? $signatures ?? null;
    if (is_null($rawMaster)) {
        foreach ([
            \App\Models\Signer::class,
            \App\Models\MasterSignature::class,
            \App\Models\Signature::class,
            \App\Models\ProcurementSignature::class,
        ] as $sigModel) {
            if (class_exists($sigModel)) {
                $instance = new $sigModel;
                $table = $instance->getTable();
                if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                    continue;
                }
                $q = $sigModel::query();
                try {
                    if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'is_active')) {
                        $q->where('is_active', true);
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'sort_order')) {
                        $q->orderBy('sort_order');
                    }
                } catch (\Throwable $e) {}
                $rawMaster = $q->orderBy('name')->get();
                break;
            }
        }
    }

    $mapPositionToField = function (string $pos): ?string {
        $p = strtolower(trim($pos));
        return match (true) {
            str_contains($p, 'operational') || str_contains($p, 'ops') => 'ops_mgr_name',
            str_contains($p, 'fem')                                    => 'fem_mgr_name',
            str_contains($p, 'coo')                                    => 'coo_name',
            str_contains($p, 'accounting')                             => 'accounting_mgr_name',
            str_contains($p, 'cfo')                                    => 'cfo_name',
            str_contains($p, 'ceo')                                    => 'ceo_name',
            default                                                    => null,
        };
    };

    $mapPositionSlot = function (string $pos): array {
        $p = strtolower(trim($pos));
        return match (true) {
            str_contains($p, 'operational') || str_contains($p, 'ops') => ['group' => 'top', 'order' => 1, 'label' => 'Ops. MGR'],
            str_contains($p, 'fem')                                    => ['group' => 'top', 'order' => 2, 'label' => 'FEM. MGR'],
            str_contains($p, 'coo')                                    => ['group' => 'top', 'order' => 3, 'label' => 'COO'],
            str_contains($p, 'accounting')                             => ['group' => 'bottom', 'order' => 1, 'label' => 'Accounting MGR'],
            str_contains($p, 'cfo')                                    => ['group' => 'bottom', 'order' => 2, 'label' => 'CFO'],
            str_contains($p, 'ceo')                                    => ['group' => 'bottom', 'order' => 3, 'label' => 'CEO'],
            default                                                    => ['group' => 'other', 'order' => 99, 'label' => $pos ?: 'Signer'],
        };
    };

    $masterSignatureList = collect($rawMaster ?? [])->map(function ($row, $idx) use ($mapPositionToField, $mapPositionSlot) {
        if (is_object($row)) {
            $id       = $row->id ?? ($idx + 1);
            $name     = trim((string) ($row->name ?? $row->nama ?? $row->signer_name ?? ''));
            $position = trim((string) ($row->position ?? $row->jabatan ?? $row->role ?? $row->title ?? ''));
            $formPos  = trim((string) ($row->form_position ?? $row->posisi_form ?? $row->section ?? ''));
            $active   = $row->is_active ?? $row->aktif ?? true;
        } elseif (is_array($row)) {
            $id       = $row['id'] ?? ($idx + 1);
            $name     = trim((string) ($row['name'] ?? $row['nama'] ?? $row['signer_name'] ?? ''));
            $position = trim((string) ($row['position'] ?? $row['jabatan'] ?? $row['role'] ?? $row['title'] ?? ''));
            $formPos  = trim((string) ($row['form_position'] ?? $row['posisi_form'] ?? $row['section'] ?? ''));
            $active   = $row['is_active'] ?? $row['aktif'] ?? true;
        } else {
            $id       = $idx + 1;
            $name     = trim((string) $row);
            $position = '';
            $formPos  = '';
            $active   = true;
        }

        if (!$active || ($name === '' && $position === '')) {
            return null;
        }

        $slot = $mapPositionSlot($position);
        $key = 'sig_' . $id;
        return [
            'id'         => $id,
            'key'        => $key,
            'name'       => $name,
            'position'   => $position,
            'slot_label' => $slot['label'],
            'slot_group' => $slot['group'],
            'slot_order' => $slot['order'],
            'form_pos'   => $formPos,
            'name_field' => $mapPositionToField($position),
        ];
    })->filter()->sortBy([
        ['slot_group', 'asc'],
        ['slot_order', 'asc'],
        ['name', 'asc'],
    ])->values();

    $oldEnabledKeys = old('enabled_signers');
    if (is_array($oldEnabledKeys)) {
        $enabledSignerKeys = $oldEnabledKeys;
    } else {
        $enabledSignerKeys = $masterSignatureList->filter(function ($item) use ($existingFinal, $procurement) {
            $field = $item['name_field'];
            if (!$field) return false;
            $savedName = trim((string) ($existingFinal?->{$field} ?? $procurement->{$field} ?? ''));
            return $savedName !== '' && strcasecmp($savedName, $item['name']) === 0;
        })->pluck('key')->values()->all();
    }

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
    $resolvedAttachments = $attachmentsList->map(function ($att) {
        $rawPath = (string) ($att->file_path ?? $att->path ?? '');
        $url = $att->image_url ?? $att->url ?? null;

        if (!$url && $rawPath !== '') {
            if (\Illuminate\Support\Str::startsWith($rawPath, ['http://', 'https://'])) {
                $url = $rawPath;
            } else {
                $diskName = $att->disk ?? 'r2';
                try {
                    if (\Illuminate\Support\Facades\Storage::disk($diskName)->exists($rawPath)) {
                        $url = \Illuminate\Support\Facades\Storage::disk($diskName)->url($rawPath);
                    }
                } catch (\Throwable $e) {}

                if (!$url) {
                    $url = asset('storage/' . ltrim($rawPath, '/'));
                }
            }
        }

        return [
            'id'    => $att->id ?? null,
            'type'  => strtoupper((string) ($att->attachment_type ?? $att->type ?? 'lampiran')),
            'label' => (string) ($att->original_name ?? $att->file_name ?? basename($rawPath ?: 'Lampiran')),
            'url'   => $url,
        ];
    })->values();

    $initialPrItems = ($procurement->items && $procurement->items->count() > 0)
        ? $procurement->items
        : collect([(object) [
            'item_name' => $procurement->item_name ?? $procurement->description,
            'quantity'  => $procurement->quantity ?? 1,
            'unit'      => $procurement->unit ?? 'Pcs',
        ]]);

    $initialNoUpper = strtoupper(trim((string) $defaultFinalNumber));
    $initialIsDraft = $initialNoUpper === '' || str_starts_with($initialNoUpper, 'DRAFT-');
@endphp

<style>
    .draft-watermark-layer {
        position: absolute;
        inset: 0;
        pointer-events: none;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        z-index: 10;
    }
    .draft-watermark-text {
        font-size: 5.5rem;
        font-weight: 900;
        letter-spacing: 0.25em;
        color: rgba(225, 29, 72, 0.10);
        transform: rotate(-26deg);
        user-select: none;
        white-space: nowrap;
    }

    @media print {
        body * {
            visibility: hidden !important;
        }
        #printLetterPackage,
        #printLetterPackage * {
            visibility: visible !important;
        }
        #printLetterPackage {
            position: fixed !important;
            inset: 0 !important;
            width: 100% !important;
            max-width: none !important;
            margin: 0 !important;
            padding: 12mm !important;
            background: #ffffff !important;
            color: #111827 !important;
            overflow: visible !important;
            z-index: 99999 !important;
        }
        .no-print {
            display: none !important;
        }
        .print-page-break {
            page-break-before: always;
            break-before: page;
        }
        .print-sheet {
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
        }
    }
</style>

<div class="max-w-5xl mx-auto space-y-6 pb-12 no-print">

    {{-- ═══ HEADER ═══ --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Create Final PR</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                PR Awal: <span class="font-mono font-medium text-gray-700 dark:text-gray-300">{{ $procurement->no }}</span>
                — {{ $procurement->description }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 self-start">
            <button type="button"
                    onclick="openPrintPreviewModal()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-300 dark:border-indigo-700 bg-indigo-50 dark:bg-indigo-900/30 px-3.5 py-2 text-xs font-semibold text-indigo-700 dark:text-indigo-300 shadow-sm hover:bg-indigo-100 dark:hover:bg-indigo-900/50 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span id="headerPrintBtnLabel">{{ $initialIsDraft ? 'Print Preview Draft' : 'Print Preview Surat' }}</span>
            </button>

            <a href="{{ route('procurement.comparisons.index', $procurement) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Back to Comparison
            </a>
        </div>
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

    {{-- ═══ SCAN VENDOR SCREENSHOTS WITH AI ═══ --}}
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
        <div id="standardSignerHiddenInputs"></div>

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
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"
                               required>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Division <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="division"
                               value="{{ old('division', $existingFinal?->division ?? $procurement->division) }}"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"
                               required>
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
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"
                               required>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                            Final Description <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="final_description"
                               value="{{ old('final_description', $existingFinal?->final_description ?? $procurement->description) }}"
                               maxlength="255"
                               class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500"
                               required>
                    </div>
                </div>

                {{-- BARIS 4: FINAL PR NUMBER --}}
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
                            Final PR Number @if($isAdmin)<span class="text-rose-500">*</span>@endif
                        </label>
                        <span id="draftStatusBadge"
                              class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $initialIsDraft ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' }}">
                            {{ $initialIsDraft ? 'DRAFT (Watermark Aktif)' : 'FINAL (Siap Cetak)' }}
                        </span>
                    </div>

                    @if($isAdmin)
                        <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                            <div class="flex items-center sm:w-56 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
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
                                   placeholder="Kosongkan/DRAFT-... untuk draft, atau isi nomor resmi mis. 04/PR/OPS/PICT-XII-2026"
                                   class="flex-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 font-mono focus:border-teal-500 focus:ring-1 focus:ring-teal-500"
                                   oninput="syncPrefixFromFinalNumber()"
                                   required>
                        </div>
                    @else
                        <div class="flex items-center w-full rounded-lg border border-amber-200 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-900/20 px-3 py-2">
                            <span class="text-sm text-amber-700 dark:text-amber-300">Nomor Final PR akan diisi oleh Admin saat proses review.</span>
                        </div>
                    @endif
                </div>

                {{-- REASON CHOOSE VENDOR --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                        Reason Choose Vendor (Optional)
                    </label>
                    <textarea name="reason_choose_vendor" rows="3" maxlength="2000"
                              placeholder="Biarkan kosong jika ingin sistem membuat alasan otomatis."
                              class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">{{ old('reason_choose_vendor', $existingFinal?->reason_choose_vendor ?? '') }}</textarea>
                </div>

                {{-- DROPDOWN MASTER DATA SIGNATURE --}}
                <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">
                                Penandatangan (Master Data Signature)
                            </h3>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                Urutan otomatis: Atas (Ops. MGR → FEM. MGR → COO) · Bawah (Accounting MGR → CFO → CEO).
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
                                           placeholder="Cari nama atau jabatan..."
                                           oninput="filterMasterSignerPicker()"
                                           class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-3 py-1.5 text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    <div class="flex items-center justify-between text-[11px]">
                                        <button type="button" onclick="setAllSigners(true)" class="text-teal-600 dark:text-teal-400 font-semibold hover:underline">Pilih Semua</button>
                                        <button type="button" onclick="setAllSigners(false)" class="text-gray-500 hover:text-rose-600 font-medium hover:underline">Kosongkan</button>
                                    </div>
                                </div>

                                <div class="max-h-64 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700/70">
                                    @forelse($masterSignatureList as $sig)
                                        @php $isChecked = in_array($sig['key'], $enabledSignerKeys, true); @endphp
                                        <label data-master-signer-item="{{ strtolower($sig['name'] . ' ' . $sig['position'] . ' ' . $sig['form_pos']) }}"
                                               class="flex items-center justify-between gap-2.5 px-3 py-2.5 text-xs cursor-pointer hover:bg-teal-50/70 dark:hover:bg-teal-900/20 transition">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <input type="checkbox"
                                                       name="enabled_signers[]"
                                                       value="{{ $sig['key'] }}"
                                                       data-signer-toggle="{{ $sig['key'] }}"
                                                       {{ $isChecked ? 'checked' : '' }}
                                                       onchange="syncSelectedSigners()"
                                                       class="rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                                                <div class="min-w-0">
                                                    <div class="font-semibold text-gray-800 dark:text-gray-100 truncate">{{ $sig['name'] }}</div>
                                                    @if($sig['position'] !== '')
                                                        <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ $sig['position'] }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                            <span class="shrink-0 rounded bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 text-[10px] font-medium text-gray-600 dark:text-gray-300">
                                                {{ $sig['slot_group'] === 'top' ? 'Atas #' . $sig['slot_order'] : ($sig['slot_group'] === 'bottom' ? 'Bawah #' . $sig['slot_order'] : ($sig['form_pos'] ?: 'Lainnya')) }}
                                            </span>
                                        </label>
                                    @empty
                                        <div class="px-3 py-4 text-xs text-center text-gray-400">
                                            Belum ada data aktif di Master Data Signature.
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="selectedSignersChips" class="flex flex-wrap gap-2"></div>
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
                Cancel
            </a>

            <div class="flex flex-wrap items-center justify-end gap-2.5">
                <button type="button"
                        onclick="openPrintPreviewModal()"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-300 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    <span id="footerPrintBtnLabel">{{ $initialIsDraft ? 'Print Preview Draft' : 'Print Preview Surat' }}</span>
                </button>

                @if($isAdmin)
                    <button type="button"
                            onclick="openFinalPrDecisionModal('revision')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-800 hover:bg-amber-100 transition">
                        Revisi
                    </button>

                    <button type="button"
                            onclick="openFinalPrDecisionModal('rejected')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-100 transition">
                        Reject
                    </button>
                @endif

                <button type="button"
                        onclick="openSaveFinalPrModal()"
                        class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-teal-600 to-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:from-teal-700 hover:to-emerald-700 transition">
                    Save Draft
                </button>
            </div>
        </div>
    </form>
</div>

{{-- MODAL PRINT PREVIEW DRAFT / FINAL + LAMPIRAN --}}
<div id="printPreviewModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/65 backdrop-blur-sm no-print" onclick="closePrintPreviewModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-3 sm:p-6">
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-5xl w-full max-h-[92vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3 bg-gray-50 dark:bg-gray-900/50 no-print">
                <div class="flex items-center gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">Print Preview Paket Surat &amp; Lampiran</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Halaman 1 (PR 1) · Halaman 2 (Final PR) · Halaman 3+ (Lampiran)</p>
                    </div>
                    <span id="previewModeBadge" class="rounded-full px-2.5 py-0.5 text-xs font-bold"></span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closePrintPreviewModal()"
                            class="px-3.5 py-2 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50">
                        Tutup
                    </button>
                    <button type="button" onclick="window.print()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Cetak Sekarang
                    </button>
                </div>
            </div>

            <div id="printLetterPackage" class="p-6 overflow-y-auto space-y-6 bg-gray-100/70 dark:bg-gray-950/50 text-gray-900">
                {{-- HALAMAN 1: PR 1 --}}
                <div class="print-sheet relative bg-white rounded-xl border border-gray-300 p-6 shadow-sm overflow-hidden">
                    <div class="print-draft-watermark draft-watermark-layer hidden">
                        <span class="draft-watermark-text">DRAFT</span>
                    </div>
                    <div class="relative z-20 space-y-4">
                        <div class="flex items-start justify-between border-b border-gray-300 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Halaman 1 · PR 1 (Initial Purchase Request)</p>
                                <h4 class="text-lg font-bold font-mono mt-0.5">{{ $procurement->no }}</h4>
                            </div>
                            <span class="print-draft-pill rounded-full bg-rose-100 text-rose-700 px-3 py-1 text-xs font-bold hidden">DRAFT</span>
                        </div>
                        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div><dt class="text-gray-500">Divisi</dt><dd class="font-semibold">{{ $procurement->division ?: '-' }}</dd></div>
                            <div><dt class="text-gray-500">Tanggal</dt><dd class="font-semibold">{{ $procurement->created_at?->format('d/m/Y') ?? '-' }}</dd></div>
                            <div><dt class="text-gray-500">Request By</dt><dd class="font-semibold">{{ $procurement->request_by ?: '-' }}</dd></div>
                            <div class="sm:col-span-3"><dt class="text-gray-500">Deskripsi</dt><dd class="font-semibold">{{ $procurement->description ?: '-' }}</dd></div>
                        </dl>
                        <table class="w-full text-left text-xs border border-gray-300">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="px-3 py-2 border-b border-gray-300 w-12">No</th>
                                    <th class="px-3 py-2 border-b border-gray-300">Barang Awal</th>
                                    <th class="px-3 py-2 border-b border-gray-300 text-center">Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($initialPrItems as $idx => $pi)
                                    <tr>
                                        <td class="px-3 py-2 border-b border-gray-200">{{ $idx + 1 }}</td>
                                        <td class="px-3 py-2 border-b border-gray-200 font-medium">{{ $pi->item_name ?? '-' }}</td>
                                        <td class="px-3 py-2 border-b border-gray-200 text-center">{{ $pi->quantity ?? 1 }} {{ $pi->unit ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- HALAMAN 2: FINAL PR (FORMAT DECISION + 3 ATAS & 3 BAWAH) --}}
                <div class="print-sheet print-page-break relative bg-white rounded-xl border border-gray-300 p-6 shadow-sm overflow-hidden">
                    <div class="print-draft-watermark draft-watermark-layer hidden">
                        <span class="draft-watermark-text">DRAFT</span>
                    </div>
                    <div class="relative z-20 space-y-4">
                        <div class="flex items-start justify-between border-b border-gray-300 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-teal-700">Halaman 2 · Final Purchase Request</p>
                                <h4 id="printFinalNumber" class="text-lg font-bold font-mono mt-0.5">-</h4>
                            </div>
                            <span class="print-draft-pill rounded-full bg-rose-100 text-rose-700 px-3 py-1 text-xs font-bold hidden">DRAFT</span>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div><dt class="text-gray-500">Tanggal</dt><dd id="printDate" class="font-semibold">-</dd></div>
                            <div><dt class="text-gray-500">Budget Type</dt><dd id="printBudgetType" class="font-semibold">-</dd></div>
                            <div><dt class="text-gray-500">Divisi</dt><dd id="printDivision" class="font-semibold">-</dd></div>
                            <div><dt class="text-gray-500">Request By</dt><dd id="printRequestBy" class="font-semibold">-</dd></div>
                            <div><dt class="text-gray-500">Prepared By</dt><dd id="printPreparedBy" class="font-semibold">-</dd></div>
                            <div><dt class="text-gray-500">Deskripsi Final</dt><dd id="printDescription" class="font-semibold">-</dd></div>
                        </dl>

                        {{-- BLOK DECISION BY OPERATION GROUP + 3 PENANDATANGAN ATAS (Ops. MGR, FEM. MGR, COO) --}}
                        <div class="grid grid-cols-12 gap-3 items-stretch text-xs">
                            <div class="col-span-12 sm:col-span-9 border border-gray-900 flex flex-col">
                                <div class="border-b border-gray-900 text-center font-bold py-1 bg-gray-50">
                                    Decision by Operation group
                                </div>
                                <div class="grid grid-cols-2 border-b border-gray-900 text-center font-semibold">
                                    <div class="border-r border-gray-900 py-1">Vendor/Supplier name</div>
                                    <div class="py-1">Total Price</div>
                                </div>
                                <div class="grid grid-cols-2 border-b border-gray-900 min-h-[84px]">
                                    <div class="border-r border-gray-900 p-3 flex items-center justify-center text-center font-semibold">
                                        {{ $winner?->vendor_name ?? '-' }}
                                    </div>
                                    <div class="p-3 flex flex-col items-center justify-center text-center">
                                        <span class="font-bold">Total : {{ number_format((float) ($winner?->total_price ?? 0), 0, ',', '.') }}</span>
                                        <span class="text-[11px] text-gray-600">Including Tax</span>
                                    </div>
                                </div>
                                <div class="border-b border-gray-900 text-center font-semibold py-1 bg-gray-50">
                                    Reason why choose this vendor/supplier
                                </div>
                                <div id="printReason" class="p-4 flex-1 flex items-center justify-center text-center text-gray-800 min-h-[110px]">
                                    -
                                </div>
                            </div>

                            <div class="col-span-12 sm:col-span-3 border border-gray-900 flex flex-col">
                                <div class="border-b border-gray-900 text-center font-bold py-1 bg-gray-50">
                                    Approved by
                                </div>
                                <div id="printTopSignersCol" class="flex-1 flex flex-col divide-y divide-gray-900">
                                    {{-- Diisi JS sesuai urutan Ops. MGR -> FEM. MGR -> COO --}}
                                </div>
                            </div>
                        </div>

                        {{-- BLOK FINAL DECISION --}}
                        <div class="border border-gray-900 text-xs">
                            <div class="border-b border-gray-900 text-center font-bold py-1 bg-gray-50">
                                Final decision
                            </div>
                            <div class="grid grid-cols-2 border-b border-gray-900 text-center font-semibold">
                                <div class="border-r border-gray-900 py-1">Vendor/Supplier name</div>
                                <div class="py-1">Total Price</div>
                            </div>
                            <div class="grid grid-cols-2 min-h-[78px]">
                                <div class="border-r border-gray-900 p-3 flex items-center justify-center text-center font-semibold">
                                    {{ $winner?->vendor_name ?? '-' }}
                                </div>
                                <div class="p-3 flex flex-col items-center justify-center text-center">
                                    <span class="font-bold">Total : {{ number_format((float) ($winner?->total_price ?? 0), 0, ',', '.') }}</span>
                                    <span class="text-[11px] text-gray-600">Including Tax</span>
                                </div>
                            </div>
                        </div>

                        {{-- 3 PENANDATANGAN BAWAH (Accounting MGR -> CFO -> CEO) --}}
                        <div id="printBottomSignersRow" class="grid grid-cols-3 gap-6 pt-3 text-xs">
                            {{-- Diisi JS sesuai urutan Accounting MGR -> CFO -> CEO --}}
                        </div>
                    </div>
                </div>

                {{-- HALAMAN 3+: LAMPIRAN SURAT --}}
                <div class="print-sheet print-page-break relative bg-white rounded-xl border border-gray-300 p-6 shadow-sm overflow-hidden">
                    <div class="print-draft-watermark draft-watermark-layer hidden">
                        <span class="draft-watermark-text">DRAFT</span>
                    </div>
                    <div class="relative z-20 space-y-4">
                        <div class="flex items-center justify-between border-b border-gray-300 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Halaman 3+ · Lampiran Bukti Vendor</p>
                                <h4 class="text-base font-bold mt-0.5">Total Lampiran: {{ $resolvedAttachments->count() }} file</h4>
                            </div>
                            <span class="print-draft-pill rounded-full bg-rose-100 text-rose-700 px-3 py-1 text-xs font-bold hidden">DRAFT</span>
                        </div>

                        @if($resolvedAttachments->count() > 0)
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach($resolvedAttachments as $att)
                                    <div class="rounded-lg border border-gray-300 overflow-hidden bg-gray-50">
                                        @if($att['url'])
                                            <img src="{{ $att['url'] }}" alt="{{ $att['label'] }}" class="w-full h-56 object-contain bg-white">
                                        @endif
                                        <div class="px-3 py-2 text-xs border-t border-gray-200 flex items-center justify-between gap-2">
                                            <span class="font-medium truncate">{{ $att['label'] }}</span>
                                            <span class="rounded bg-gray-200 px-2 py-0.5 text-[10px] font-bold">{{ $att['type'] }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-gray-500 italic py-8 text-center">Tidak ada lampiran tersimpan pada PR ini.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- SAVE FINAL PR DRAFT PREVIEW MODAL --}}
<div id="saveFinalPrModal" class="fixed inset-0 z-50 hidden no-print" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeSaveFinalPrModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-base font-bold text-gray-900 dark:text-white">Konfirmasi Simpan Final PR</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Nomor: <span id="confirmModalFinalNumber" class="font-mono font-bold text-gray-900 dark:text-white">-</span>
            </p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeSaveFinalPrModal()" class="px-3.5 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 dark:text-gray-200">
                    Kembali Edit
                </button>
                <button type="button" id="confirmSaveDraftBtn" onclick="submitFinalPrForm(this)" class="px-4 py-2 text-sm font-semibold rounded-lg text-white bg-emerald-600 hover:bg-emerald-700">
                    Konfirmasi &amp; Simpan Draft
                </button>
            </div>
        </div>
    </div>
</div>

{{-- REVISI / REJECT FINAL PR MODAL --}}
@if($isAdmin)
<div id="finalPrDecisionModal" class="fixed inset-0 z-50 hidden no-print" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeFinalPrDecisionModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <form id="finalPrDecisionForm"
              action="{{ route('procurement.comparisons.final-pr.decision', $procurement) }}"
              method="POST"
              class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            @csrf
            <input type="hidden" name="decision" id="finalPrDecisionType" value="revision">
            <h3 id="finalPrDecisionTitle" class="text-base font-bold text-gray-900 dark:text-white">Revisi Final PR</h3>
            <textarea id="finalPrDecisionNotes" name="review_notes" rows="3" maxlength="1000" required
                      placeholder="Tuliskan alasan revisi atau penolakan Final PR..."
                      class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"></textarea>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeFinalPrDecisionModal()" class="px-3 py-1.5 text-sm rounded-md border border-gray-300">Cancel</button>
                <button type="submit" id="finalPrDecisionSubmitBtn" class="px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-amber-600 hover:bg-amber-700">Kirim Revisi</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    const MASTER_SIGNERS = @json($masterSignatureList);

    const TOP_SLOTS = [
        { order: 1, key: 'ops',        label: 'Ops. MGR' },
        { order: 2, key: 'fem',        label: 'FEM. MGR' },
        { order: 3, key: 'coo',        label: 'COO' },
    ];

    const BOTTOM_SLOTS = [
        { order: 1, key: 'accounting', label: 'Accounting MGR' },
        { order: 2, key: 'cfo',        label: 'CFO' },
        { order: 3, key: 'ceo',        label: 'CEO' },
    ];

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function isDraftLetterNumber(val) {
        const clean = String(val ?? '').trim().toUpperCase();
        return clean === '' || clean.startsWith('DRAFT-');
    }

    function getOrderedSelectedSigners() {
        const checkedKeys = Array.from(document.querySelectorAll('[data-signer-toggle]:checked'))
            .map(cb => cb.getAttribute('data-signer-toggle'));

        return MASTER_SIGNERS
            .filter(s => checkedKeys.includes(s.key))
            .sort((a, b) => {
                const gRank = { top: 1, bottom: 2, other: 3 };
                const ga = gRank[a.slot_group] ?? 9;
                const gb = gRank[b.slot_group] ?? 9;
                if (ga !== gb) return ga - gb;
                if ((a.slot_order ?? 99) !== (b.slot_order ?? 99)) {
                    return (a.slot_order ?? 99) - (b.slot_order ?? 99);
                }
                return String(a.name || '').localeCompare(String(b.name || ''));
            });
    }

    function updateDraftPrintIndicators() {
        const noVal = document.getElementById('final_number_full')?.value || '';
        const isDraft = isDraftLetterNumber(noVal);

        const badge = document.getElementById('draftStatusBadge');
        if (badge) {
            badge.textContent = isDraft ? 'DRAFT (Watermark Aktif)' : 'FINAL (Siap Cetak)';
            badge.className = isDraft
                ? 'inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                : 'inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300';
        }

        const labelText = isDraft ? 'Print Preview Draft' : 'Print Preview Surat';
        ['headerPrintBtnLabel', 'footerPrintBtnLabel'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.textContent = labelText;
        });

        document.querySelectorAll('.print-draft-watermark, .print-draft-pill').forEach(el => {
            el.classList.toggle('hidden', !isDraft);
        });

        const modeBadge = document.getElementById('previewModeBadge');
        if (modeBadge) {
            modeBadge.textContent = isDraft ? 'MODE DRAFT + WATERMARK' : 'MODE FINAL (SIAP CETAK)';
            modeBadge.className = isDraft
                ? 'rounded-full px-2.5 py-0.5 text-xs font-bold bg-rose-100 text-rose-700'
                : 'rounded-full px-2.5 py-0.5 text-xs font-bold bg-emerald-100 text-emerald-700';
        }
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

    function syncSelectedSigners() {
        const selected = getOrderedSelectedSigners();

        const badge = document.getElementById('selectedSignerCountBadge');
        if (badge) badge.textContent = String(selected.length);

        const chipsEl = document.getElementById('selectedSignersChips');
        if (chipsEl) {
            chipsEl.innerHTML = selected.length
                ? selected.map(s => `
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-teal-200 dark:border-teal-800 bg-teal-50/70 dark:bg-teal-900/20 px-2.5 py-1 text-xs text-teal-800 dark:text-teal-200">
                        <strong class="font-semibold">${escapeHtml(s.name)}</strong>
                        ${s.position ? `<span class="text-teal-600 dark:text-teal-400">· ${escapeHtml(s.position)}</span>` : ''}
                        <button type="button" onclick="uncheckSigner('${escapeHtml(s.key)}')" class="ml-1 text-teal-500 hover:text-rose-600 font-bold">×</button>
                    </span>
                `).join('')
                : '<span class="text-xs text-gray-400 italic">Belum ada penandatangan dipilih.</span>';
        }

        const hiddenWrap = document.getElementById('standardSignerHiddenInputs');
        if (hiddenWrap) {
            hiddenWrap.innerHTML = selected
                .filter(s => s.name_field)
                .map(s => `<input type="hidden" name="${escapeHtml(s.name_field)}" value="${escapeHtml(s.name)}">`)
                .join('');
        }

        const jsonInput = document.getElementById('customSignaturesJsonInput');
        if (jsonInput) {
            jsonInput.value = JSON.stringify(selected.map(s => ({
                id: s.id,
                key: s.key,
                role: s.position || s.slot_label,
                slot_group: s.slot_group,
                slot_order: s.slot_order,
                name: s.name,
                form_position: s.form_pos,
            })));
        }
    }

    function uncheckSigner(key) {
        const cb = document.querySelector(`[data-signer-toggle="${key}"]`);
        if (cb) cb.checked = false;
        syncSelectedSigners();
    }

    function setAllSigners(checked) {
        document.querySelectorAll('[data-signer-toggle]').forEach(cb => { cb.checked = checked; });
        syncSelectedSigners();
    }

    document.addEventListener('click', (e) => {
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
        updateDraftPrintIndicators();
    }

    function syncPrefixFromFinalNumber() {
        const prefixInput = document.getElementById('final_number_prefix');
        const fullInput   = document.getElementById('final_number_full');
        if (prefixInput && fullInput) {
            const match = fullInput.value.trim().match(/^(\d{1,2})/);
            if (match) prefixInput.value = match[1].padStart(2, '0');
        }
        updateDraftPrintIndicators();
    }

    function populatePrintPreview() {
        syncSelectedSigners();
        updateDraftPrintIndicators();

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

        setText('printFinalNumber', val('final_number'));
        setText('printDate', val('request_date'));
        setText('printBudgetType', val('budget_type'));
        setText('printRequestBy', val('request_by'));
        setText('printPreparedBy', val('prepared_by'));
        setText('printDivision', val('division'));
        setText('printDescription', val('final_description'));
        setText('printReason', val('reason_choose_vendor', 'Otomatis oleh sistem'));

        const selected = getOrderedSelectedSigners();

        // 3 Atas: Ops. MGR -> FEM. MGR -> COO (selalu urutan ini)
        const topCol = document.getElementById('printTopSignersCol');
        if (topCol) {
            topCol.innerHTML = TOP_SLOTS.map(slot => {
                const found = selected.find(s => s.slot_group === 'top' && s.slot_order === slot.order);
                return `
                    <div class="flex-1 flex flex-col justify-between min-h-[76px]">
                        <div class="flex-1 flex items-end justify-center px-2 pt-4 pb-1 text-[11px] font-semibold text-gray-800 text-center">
                            ${found ? escapeHtml(found.name) : '&nbsp;'}
                        </div>
                        <div class="border-t border-gray-900 text-center font-semibold py-0.5 text-[11px]">
                            ${escapeHtml(slot.label)}
                        </div>
                    </div>
                `;
            }).join('');
        }

        // 3 Bawah: Accounting MGR -> CFO -> CEO (selalu urutan ini)
        const bottomRow = document.getElementById('printBottomSignersRow');
        if (bottomRow) {
            bottomRow.innerHTML = BOTTOM_SLOTS.map(slot => {
                const found = selected.find(s => s.slot_group === 'bottom' && s.slot_order === slot.order);
                return `
                    <div class="border border-gray-900 flex flex-col min-h-[82px]">
                        <div class="flex-1 flex items-end justify-center px-2 pt-5 pb-1 text-[11px] font-semibold text-gray-800 text-center">
                            ${found ? escapeHtml(found.name) : '&nbsp;'}
                        </div>
                        <div class="border-t border-gray-900 text-center font-semibold py-0.5 text-[11px]">
                            ${escapeHtml(slot.label)}
                        </div>
                    </div>
                `;
            }).join('');
        }
    }

    function openPrintPreviewModal() {
        populatePrintPreview();
        document.getElementById('printPreviewModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closePrintPreviewModal() {
        document.getElementById('printPreviewModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    let isSubmittingFinalPr = false;

    function openSaveFinalPrModal() {
        const form = document.getElementById('finalPrForm');
        if (form && !form.reportValidity()) return;
        isSubmittingFinalPr = false;
        const btn = document.getElementById('confirmSaveDraftBtn');
        if (btn) { btn.disabled = false; btn.textContent = 'Konfirmasi & Simpan Draft'; }
        document.getElementById('confirmModalFinalNumber').textContent = form.elements['final_number']?.value || '-';
        document.getElementById('saveFinalPrModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeSaveFinalPrModal() {
        document.getElementById('saveFinalPrModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    function submitFinalPrForm(btn) {
        const form = document.getElementById('finalPrForm');
        if (!form || isSubmittingFinalPr) return;
        syncSelectedSigners();
        if (!form.reportValidity()) { closeSaveFinalPrModal(); return; }
        isSubmittingFinalPr = true;
        if (btn) { btn.disabled = true; btn.textContent = 'Menyimpan...'; }
        form.submit();
    }

    function openFinalPrDecisionModal(type) {
        const isReject = type === 'rejected';
        document.getElementById('finalPrDecisionType').value = isReject ? 'rejected' : 'revision';
        document.getElementById('finalPrDecisionTitle').textContent = isReject ? 'Reject Final PR' : 'Revisi Final PR';
        const btn = document.getElementById('finalPrDecisionSubmitBtn');
        btn.textContent = isReject ? 'Reject Final PR' : 'Kirim Revisi';
        btn.className = isReject
            ? 'px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700'
            : 'px-3.5 py-1.5 text-sm font-medium rounded-md text-white bg-amber-600 hover:bg-amber-700';
        document.getElementById('finalPrDecisionModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeFinalPrDecisionModal() {
        document.getElementById('finalPrDecisionModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('DOMContentLoaded', () => {
        syncSelectedSigners();
        updateDraftPrintIndicators();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closePrintPreviewModal();
            closeSaveFinalPrModal();
            closeFinalPrDecisionModal();
            document.getElementById('masterSignerPickerDropdown')?.classList.add('hidden');
        }
    });
</script>
@endpush