    {{-- resources/views/procurement/comparisons/index.blade.php --}}
    @extends('layouts.app')

    @section('title', 'Vendor Comparison')
    @section('page-title', 'Vendor Price Comparison')

    @php
        $vendorsCollection = $procurement->vendors ?? collect();
        $attachmentsCollection = $procurement->attachments ?? collect();

        $hasVendors = $vendorsCollection->count() > 0;

        $statusPR1 = $procurement->status;
        $statusPR2 = $procurement->finalComparison?->status;

        $isPendingFinalReview = $statusPR2 === 'pending_review_final';
        $isPendingFinalSign   = $statusPR2 === 'pending_final_sign';
        $isFinalApproved      = in_array($statusPR2, ['final_approved', 'received', 'completed'], true);
        $isRevision           = in_array($statusPR2, ['revision'], true) || in_array($statusPR1, ['revision'], true);
        $isRejected           = in_array($statusPR2, ['rejected'], true) || in_array($statusPR1, ['rejected'], true);
        $isProcessed          = $statusPR1 === 'processed';

        $isAllFinalSignaturesApproved = (bool) $procurement->is_final_ops_approved
            && (bool) $procurement->is_final_fem_approved
            && (bool) $procurement->is_final_coo_approved
            && (bool) $procurement->is_accounting_approved
            && (bool) $procurement->is_cfo_approved
            && (bool) $procurement->is_ceo_approved;

        $canShowInputForms = in_array($statusPR1, [
            'approved', 'ready_to_print', 'ready_for_vendor',
            'revision', 'processed', 'pending_review_final', 'pending_final_sign',
        ], true) && !$isFinalApproved && !$isRejected;
        $isAdmin = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']) ?? false;

        $rawPrSuffix = preg_replace('/^[0-9]+\/PR\//', '', trim((string) $procurement->no));
        $cleanPrSuffix = preg_replace('/(?:-(?:I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)-\d{4})+$/i', '', (string) $rawPrSuffix);
        $cleanPrSuffix = trim((string) $cleanPrSuffix, " -\t\n\r\0\x0B") ?: 'OPS/PICT';
        $defaultReviewSuffix = $cleanPrSuffix . '-' . (function ($m) {
            $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
            return $map[$m] ?? 'XII';
        })((int) date('n')) . '-' . date('Y');

        $existingFinalNumber = $procurement->finalComparison?->final_number ?? '';
        $existingFinalPrefix = preg_match('/^(\d{1,2})/', (string) $existingFinalNumber, $mPrefix)
            ? str_pad($mPrefix[1], 2, '0', STR_PAD_LEFT)
            : '';

        $invoiceAttachments = $attachmentsCollection->filter(fn ($a) => ($a->attachment_type ?? 'invoice') === 'invoice');
        $productAttachments = $attachmentsCollection->filter(fn ($a) => ($a->attachment_type ?? 'invoice') === 'product');

        $parseVendorCandidateGroups = function ($vendor) {
            $rawNotes = (string) ($vendor->notes ?? '');
            $decoded = [];

            if (preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', $rawNotes, $matches)) {
                $parsed = json_decode($matches[1], true);
                if (is_array($parsed)) {
                    $decoded = $parsed;
                }
            }

            if (!empty($decoded)) {
                $byBatchAndGroup = [];
                foreach ($decoded as $row) {
                    $batchId  = $row['batch_id'] ?? 'default';
                    $groupKey = $row['group_key'] ?? md5($row['category_label'] ?? 'item');
                    $key      = $batchId . '::' . $groupKey;

                    if (!isset($byBatchAndGroup[$key])) {
                        $byBatchAndGroup[$key] = [
                            'batch_id'       => $batchId,
                            'scanned_at'     => $row['scanned_at'] ?? '-',
                            'category_label' => $row['category_label'] ?? 'Produk',
                            'recommended'    => [],
                            'rejected'       => [],
                        ];
                    }

                    $rowWithGroupKey = $row;
                    $rowWithGroupKey['group_key'] = $groupKey;

                    if (!empty($row['is_recommended'])) {
                        $byBatchAndGroup[$key]['recommended'][] = $rowWithGroupKey;
                    } else {
                        $byBatchAndGroup[$key]['rejected'][] = $rowWithGroupKey;
                    }
                }

                foreach ($byBatchAndGroup as &$grp) {
                    usort($grp['recommended'], fn ($a, $b) => ((float) ($b['saw_score'] ?? 0)) <=> ((float) ($a['saw_score'] ?? 0)));
                    usort($grp['rejected'], fn ($a, $b) => ((float) ($b['saw_score'] ?? 0)) <=> ((float) ($a['saw_score'] ?? 0)));
                }
                unset($grp);

                return array_values($byBatchAndGroup);
            }

            $fallbackRecommended = ($vendor->items ?? collect())->map(function ($item) use ($vendor) {
                return [
                    'batch_id'           => 'manual',
                    'group_key'          => 'manual',
                    'scanned_at'         => '-',
                    'category_label'     => 'Item Terpilih',
                    'product_name'       => $item->product_name,
                    'variant'            => $item->variant,
                    'quantity'           => (float) $item->quantity,
                    'unit_price'         => (float) $item->unit_price,
                    'subtotal'           => (float) $item->subtotal,
                    'shipping_cost'      => (float) ($vendor->shipping_cost ?? 0),
                    'discount_voucher'   => (float) ($vendor->discount_voucher ?? 0),
                    'estimated_delivery' => $vendor->estimated_delivery ?: '-',
                    'rating_star'        => (float) ($vendor->rating_star ?? 0),
                    'sold_count'         => (int) ($vendor->sold_count ?? 0),
                    'review_count'       => (int) ($vendor->review_count ?? 0),
                    'saw_score'          => $vendor->saw_score !== null ? (float) $vendor->saw_score : null,
                    'is_recommended'     => true,
                ];
            })->all();

            if (empty($fallbackRecommended)) {
                return [];
            }

            return [[
                'batch_id'       => 'manual',
                'scanned_at'     => '-',
                'category_label' => 'Daftar Item Vendor',
                'recommended'    => $fallbackRecommended,
                'rejected'       => [],
            ]];
        };

        /* ═══════════════════════════════════════════════════════════════
        CHECKLIST TRACKING BARANG PR AWAL VS HASIL SCAN/COMPARE VENDOR
        ═══════════════════════════════════════════════════════════════ */
        $prItemsList = ($procurement->items && $procurement->items->count() > 0)
            ? $procurement->items
            : collect([(object) [
                'id'                    => 0,
                'item_name'             => $procurement->item_name,
                'brand'                 => null,
                'type'                  => null,
                'model'                 => null,
                'capacity'              => null,
                'specs'                 => null,
                'item_requirement_note' => $procurement->item_requirement_note,
                'quantity'              => $procurement->quantity,
                'unit'                  => 'Pcs',
            ]]);

        $comparedEntries = [];
        foreach ($vendorsCollection as $v) {
            $vLabel = $v->vendor_name . ($v->marketplace ? " ({$v->marketplace})" : '');

            foreach (($v->items ?? collect()) as $vi) {
                $comparedEntries[] = [
                    'vendor' => $vLabel,
                    'text'   => mb_strtolower(trim($vi->product_name . ' ' . ($vi->variant ?? ''))),
                ];
            }

            if (preg_match('/<!--SAW_CANDIDATES:(.*?)-->/s', (string) ($v->notes ?? ''), $mCand)) {
                $candArr = json_decode($mCand[1], true);
                if (is_array($candArr)) {
                    foreach ($candArr as $cRow) {
                        $comparedEntries[] = [
                            'vendor' => $vLabel,
                            'text'   => mb_strtolower(trim(($cRow['category_label'] ?? '') . ' ' . ($cRow['product_name'] ?? '') . ' ' . ($cRow['variant'] ?? ''))),
                        ];
                    }
                }
            }
        }

        $stopWords = ['unit', 'pcs', 'set', 'box', 'rim', 'botol', 'pack', 'buah', 'untuk', 'dan', 'dengan', 'yang', 'all', 'in', 'one'];

        $prChecklist = $prItemsList->values()->map(function ($prItem, $idx) use ($comparedEntries, $stopWords) {
            $rawName = trim((string) ($prItem->item_name ?? ''));
            $cleanName = trim((string) preg_replace('/\([^)]*\)\s*$/', '', $rawName));

            $specParts = array_filter([
                $prItem->brand ? 'Brand: ' . $prItem->brand : null,
                $prItem->type ? 'Type: ' . $prItem->type : null,
                $prItem->model ? 'Model: ' . $prItem->model : null,
                $prItem->capacity ? 'Cap: ' . $prItem->capacity : null,
            ]);

            $nameTokens = array_values(array_filter(
                preg_split('/[\s\-\/\(\),\.]+/', mb_strtolower($cleanName), -1, PREG_SPLIT_NO_EMPTY),
                fn ($t) => mb_strlen($t) >= 3 && !in_array($t, $stopWords, true)
            ));

            $matchedVendors = [];
            foreach ($comparedEntries as $entry) {
                if (empty($nameTokens)) {
                    continue;
                }

                $isDirectMatch = str_contains($entry['text'], mb_strtolower($cleanName));
                $nameHitCount  = 0;
                foreach ($nameTokens as $nt) {
                    if (str_contains($entry['text'], $nt)) {
                        $nameHitCount++;
                    }
                }

                $requiredHits = count($nameTokens) >= 2 ? 2 : 1;
                if ($isDirectMatch || $nameHitCount >= $requiredHits) {
                    $matchedVendors[$entry['vendor']] = true;
                }
            }

            $uniqueKey = ($prItem->id ?? 0) > 0
                ? 'id_' . $prItem->id
                : 'idx_' . $idx . '_' . md5($rawName);

            return [
                'key'             => $uniqueKey,
                'item_name'       => $rawName,
                'spec_summary'    => implode(' • ', $specParts),
                'specs_detail'    => $prItem->specs,
                'note'            => $prItem->item_requirement_note,
                'quantity'        => $prItem->quantity,
                'unit'            => $prItem->unit ?? '',
                'auto_compared'   => count($matchedVendors) > 0,
                'matched_vendors' => array_keys($matchedVendors),
            ];
        });

        $totalPrItemsCount    = $prChecklist->count();
        $comparedPrItemsCount = $prChecklist->where('auto_compared', true)->count();
        $pendingPrItemsCount  = $totalPrItemsCount - $comparedPrItemsCount;
    @endphp

    @section('content')
    <div class="max-w-6xl mx-auto space-y-6 pb-12" x-data="{ open: {{ $hasVendors ? 'false' : 'true' }} }">

        {{-- ═══ HEADER ═══ --}}
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">Vendor Comparison</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    PR Awal: <span class="font-mono font-medium text-gray-700 dark:text-gray-300">{{ $procurement->no }}</span>
                    @if($procurement->finalComparison?->final_number)
                        | PR Final: <span class="font-mono font-medium text-indigo-600 dark:text-indigo-400">{{ $procurement->finalComparison->final_number }}</span>
                    @endif
                    — {{ $procurement->description }}
                </p>
            </div>
            <a href="{{ route('procurement.show', $procurement) }}"
            class="inline-flex items-center gap-1.5 self-start rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Back to Detail
            </a>
        </div>

        {{-- ═══ ALERTS & DECISION NOTES ═══ --}}
        @if(session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-5 py-4 dark:bg-emerald-900/20 dark:border-emerald-800/60">
                <p class="text-sm font-medium text-emerald-800 dark:text-emerald-300">{{ session('success') }}</p>
            </div>
        @endif
        @if(session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-5 py-4 dark:bg-rose-900/20 dark:border-rose-800/60">
                <p class="text-sm font-medium text-rose-800 dark:text-rose-300">{{ session('error') }}</p>
            </div>
        @endif
        @if($isRevision)
            <div class="rounded-xl bg-amber-50 border border-amber-200 px-5 py-4 dark:bg-amber-900/20 dark:border-amber-800/60">
                <p class="text-sm font-bold text-amber-800 dark:text-amber-300">Status Final PR: Perlu Revisi</p>
                @if(!empty($procurement->review_notes))
                    <p class="text-sm text-amber-700 dark:text-amber-400 mt-1">Catatan: {{ $procurement->review_notes }}</p>
                @endif
            </div>
        @elseif($isRejected)
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-5 py-4 dark:bg-rose-900/20 dark:border-rose-800/60">
                <p class="text-sm font-bold text-rose-800 dark:text-rose-300">Status Final PR: Ditolak (Rejected)</p>
                @if(!empty($procurement->review_notes))
                    <p class="text-sm text-rose-700 dark:text-rose-400 mt-1">Alasan Penolakan: {{ $procurement->review_notes }}</p>
                @endif
            </div>
        @endif
        @if($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-5 py-4 dark:bg-rose-900/20 dark:border-rose-800/60">
                <ul class="text-sm text-rose-700 dark:text-rose-400 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- ═══ CHECKLIST TARGET BARANG YANG HARUS DIBELI (PR AWAL) ═══ --}}
        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden"
                x-data="prChecklistManager({{ \Illuminate\Support\Js::from([
                    'storageKey' => 'pr_manual_checked_' . $procurement->id,
                    'items'      => $prChecklist->map(fn ($c) => [
                        'key'          => $c['key'],
                        'autoCompared' => $c['auto_compared'],
                    ])->values()->all(),
                ]) }})"
                x-init="init()">
            <div @click="showChecklist = !showChecklist"
                class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gradient-to-r from-indigo-50/80 to-blue-50/40 dark:from-indigo-900/20 dark:to-blue-900/10 flex flex-wrap items-center justify-between gap-3 cursor-pointer select-none hover:bg-indigo-50/90 dark:hover:bg-indigo-900/30 transition">
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 shrink-0">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">
                            Daftar Barang PR Awal yang Harus Dicari &amp; Di-compare
                        </h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            Otomatis tercentang saat nama barang cocok, atau centang manual jika istilah produk di vendor berbeda
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 dark:bg-emerald-900/40 px-3 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                        ✓ Sudah: <span x-text="doneCount">{{ $comparedPrItemsCount }}</span>/<span x-text="totalCount">{{ $totalPrItemsCount }}</span>
                    </span>
                    <span x-show="pendingCount > 0"
                        class="inline-flex items-center gap-1 rounded-full bg-amber-100 dark:bg-amber-900/40 px-3 py-1 text-xs font-semibold text-amber-800 dark:text-amber-300">
                        ⏳ Belum: <span x-text="pendingCount">{{ $pendingPrItemsCount }}</span>
                    </span>
                    <span x-show="pendingCount === 0" x-cloak
                        class="inline-flex items-center gap-1 rounded-full bg-teal-100 dark:bg-teal-900/40 px-3 py-1 text-xs font-semibold text-teal-800 dark:text-teal-300">
                        Lengkap Semua
                    </span>
                    <svg :class="{ 'rotate-180': showChecklist }" class="h-4 w-4 text-gray-500 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </div>

            <div x-show="showChecklist" x-transition class="p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 p-1 text-xs">
                        <button type="button" @click="filterStatus = 'all'"
                                :class="filterStatus === 'all' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-sm font-semibold' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'"
                                class="px-3 py-1 rounded-md transition">
                            Semua (<span x-text="totalCount">{{ $totalPrItemsCount }}</span>)
                        </button>
                        <button type="button" @click="filterStatus = 'pending'"
                                :class="filterStatus === 'pending' ? 'bg-amber-500 text-white shadow-sm font-semibold' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'"
                                class="px-3 py-1 rounded-md transition">
                            Belum Di-compare (<span x-text="pendingCount">{{ $pendingPrItemsCount }}</span>)
                        </button>
                        <button type="button" @click="filterStatus = 'done'"
                                :class="filterStatus === 'done' ? 'bg-emerald-600 text-white shadow-sm font-semibold' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700'"
                                class="px-3 py-1 rounded-md transition">
                            Sudah Di-compare (<span x-text="doneCount">{{ $comparedPrItemsCount }}</span>)
                        </button>
                    </div>
                    <span class="text-[11px] text-gray-400 dark:text-gray-500">
                        Centang manual di kolom kiri jika istilah nama barang berbeda dengan hasil scan
                    </span>
                </div>

                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/60 text-gray-600 dark:text-gray-300">
                                <th class="px-3 py-2.5 w-12 text-center font-semibold" title="Centang Manual">Cek</th>
                                <th class="px-3 py-2.5 w-10 text-center font-semibold">No</th>
                                <th class="px-3.5 py-2.5 font-semibold">Barang &amp; Spesifikasi Diminta</th>
                                <th class="px-3.5 py-2.5 w-20 text-center font-semibold">Qty</th>
                                <th class="px-3.5 py-2.5 w-48 text-center font-semibold">Status Compare</th>
                                <th class="px-3.5 py-2.5 font-semibold">Terdeteksi di Vendor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/80">
                            @foreach($prChecklist as $idx => $chk)
                                <tr x-show="shouldShowRow('{{ $chk['key'] }}')"
                                    :class="isItemDone('{{ $chk['key'] }}')
                                        ? 'bg-emerald-50/35 dark:bg-emerald-950/15'
                                        : 'bg-amber-50/25 dark:bg-amber-950/10'">
                                    <td class="px-3 py-2.5 text-center">
                                        <label class="inline-flex items-center justify-center cursor-pointer"
                                            title="{{ $chk['auto_compared'] ? 'Terdeteksi otomatis dari data vendor' : 'Centang manual jika sudah di-compare' }}">
                                            <input type="checkbox"
                                                :checked="isItemDone('{{ $chk['key'] }}')"
                                                @change="toggleManualCheck('{{ $chk['key'] }}', $event.target.checked)"
                                                {{ $chk['auto_compared'] ? 'disabled' : '' }}
                                                class="h-4 w-4 rounded border-gray-300 dark:border-gray-600 text-emerald-600 focus:ring-emerald-500 {{ $chk['auto_compared'] ? 'opacity-75 cursor-not-allowed' : 'cursor-pointer' }}">
                                        </label>
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-mono text-gray-500 dark:text-gray-400">
                                        {{ $idx + 1 }}
                                    </td>
                                    <td class="px-3.5 py-2.5">
                                        <div class="font-semibold text-gray-900 dark:text-white">
                                            {{ $chk['item_name'] }}
                                        </div>
                                        @if(!empty($chk['spec_summary']))
                                            <div class="text-[11px] text-indigo-700 dark:text-indigo-300 font-medium mt-0.5">
                                                {{ $chk['spec_summary'] }}
                                            </div>
                                        @endif
                                        @if(!empty($chk['specs_detail']))
                                            <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                                Spec: {{ $chk['specs_detail'] }}
                                            </div>
                                        @endif
                                        @if(!empty($chk['note']))
                                            <div class="text-[11px] text-gray-400 dark:text-gray-500 italic mt-0.5">
                                                Note: {{ $chk['note'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5 text-center font-bold text-gray-800 dark:text-gray-200">
                                        {{ rtrim(rtrim(number_format((float) $chk['quantity'], 2, '.', ''), '0'), '.') }}
                                    </td>
                                    <td class="px-3.5 py-2.5 text-center">
                                        @if($chk['auto_compared'])
                                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 dark:bg-emerald-900/50 border border-emerald-200 dark:border-emerald-800 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                                                ✓ Sudah Di-compare
                                            </span>
                                        @else
                                            <template x-if="isManualChecked('{{ $chk['key'] }}')">
                                                <button type="button"
                                                        @click="toggleManualCheck('{{ $chk['key'] }}', false)"
                                                        title="Klik untuk membatalkan centang manual"
                                                        class="inline-flex items-center gap-1 rounded-full bg-teal-100 dark:bg-teal-900/50 border border-teal-200 dark:border-teal-800 px-2.5 py-0.5 text-[11px] font-semibold text-teal-800 dark:text-teal-300 hover:bg-teal-200/70 transition">
                                                    ✓ Sudah (Manual)
                                                </button>
                                            </template>
                                            <template x-if="!isManualChecked('{{ $chk['key'] }}')">
                                                <button type="button"
                                                        @click="toggleManualCheck('{{ $chk['key'] }}', true)"
                                                        title="Klik untuk menandai sudah di-compare secara manual"
                                                        class="inline-flex items-center gap-1 rounded-full bg-amber-100 dark:bg-amber-900/50 border border-amber-200 dark:border-amber-800 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300 hover:bg-amber-200/70 transition">
                                                    ⏳ Belum Di-compare
                                                </button>
                                            </template>
                                        @endif
                                    </td>
                                    <td class="px-3.5 py-2.5 text-[11px]">
                                        @if(count($chk['matched_vendors']) > 0)
                                            <div class="flex flex-wrap gap-1">
                                                @foreach($chk['matched_vendors'] as $mv)
                                                    <span class="rounded bg-white dark:bg-gray-800 border border-emerald-200 dark:border-emerald-800 px-2 py-0.5 font-medium text-emerald-800 dark:text-emerald-300">
                                                        {{ $mv }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span x-show="isManualChecked('{{ $chk['key'] }}')" x-cloak
                                                class="inline-flex items-center gap-1 rounded bg-teal-50 dark:bg-teal-900/30 border border-teal-200 dark:border-teal-800 px-2 py-0.5 font-medium text-teal-700 dark:text-teal-300">
                                                Ditandai selesai secara manual (istilah berbeda)
                                            </span>
                                            <span x-show="!isManualChecked('{{ $chk['key'] }}')"
                                                class="text-gray-400 dark:text-gray-500 italic">
                                                Belum terdeteksi otomatis — centang manual jika sudah ada di vendor
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- ═══ AI SCAN & MANUAL INPUT SECTION ═══ --}}
        @if($canShowInputForms)
        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            @if($isAdmin)
                <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gradient-to-r from-teal-50 to-emerald-50/50 dark:from-teal-900/20 dark:to-emerald-900/10 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-100 dark:bg-teal-900/50 text-teal-600 dark:text-teal-400">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Scan Vendor Screenshots with AI</h2>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Upload atau paste (Ctrl + V) screenshot nota/checkout &amp; halaman barang sebagai lampiran dan bahan evaluasi SAW</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white dark:bg-gray-800 border border-teal-200 dark:border-teal-800 px-3 py-1 text-xs font-semibold text-teal-700 dark:text-teal-400">
                        AI Gemini Vision + Multi-Criteria SAW
                    </span>
                </header>
            @endif

            <div class="p-6 space-y-5">
                @if($isAdmin)
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
                        <div class="md:col-span-2">
                            <label for="multiScreenshotInput"
                                class="group relative flex flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed border-teal-300 dark:border-teal-700 bg-teal-50/30 dark:bg-teal-900/10 px-6 py-7 text-center transition cursor-pointer hover:border-teal-400 dark:hover:border-teal-600 hover:bg-teal-50/60 dark:hover:bg-teal-900/20">
                                <div class="flex h-11 w-11 items-center justify-center rounded-full bg-teal-100 dark:bg-teal-900/40 text-teal-600 dark:text-teal-400 group-hover:scale-105 transition-transform">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <div>
                                    <p id="fileCountInfo" class="text-sm font-semibold text-gray-900 dark:text-white">
                                        Click to select or paste screenshots with Ctrl + V (nota &amp; barang)
                                    </p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        JPG, JPEG, PNG, WEBP (max 5 MB/file) — multiple files &amp; Ctrl + V allowed
                                    </p>
                                </div>
                                <input type="file" id="multiScreenshotInput" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                            </label>
                        </div>

                        <div class="space-y-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 p-4">
                            <label for="scanAttachmentTypeSelect" class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
                                Jenis Lampiran Screenshot
                            </label>
                            <select id="scanAttachmentTypeSelect"
                                    class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-xs font-medium text-gray-800 dark:text-gray-200 focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                <option value="">Auto Detect (Nota / Barang)</option>
                                <option value="invoice">Screenshot Nota / Checkout</option>
                                <option value="product">Screenshot Barang / Produk</option>
                            </select>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-relaxed">
                                Seleksi SAW per produk berlaku untuk gabungan 1 kali proses scan. Jika ada scan berikutnya dengan produk sejenis, scan baru diproses sebagai batch tersendiri.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <form action="{{ route('procurement.comparisons.scan.others', $procurement) }}" method="POST" enctype="multipart/form-data" onsubmit="return transferFiles(this, 'scanShopeeBtn')">
                            @csrf
                            <input type="hidden" name="scan_mode" value="shopee">
                            <input type="hidden" name="default_type" class="hidden-default-type" value="">
                            <input type="file" name="screenshots[]" multiple class="hidden-file-input hidden" data-target="shopee">
                            <button type="submit" id="scanShopeeBtn" data-default-label="Scan Shopee (Merge)" class="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-gradient-to-r from-orange-500 to-amber-500 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:from-orange-600 hover:to-amber-600 transition">
                                Scan Shopee (Merge)
                            </button>
                        </form>

                        <form action="{{ route('procurement.comparisons.scan.monotaro', $procurement) }}" method="POST" enctype="multipart/form-data" onsubmit="return transferFiles(this, 'scanMonotaroBtn')">
                            @csrf
                            <input type="hidden" name="default_type" class="hidden-default-type" value="">
                            <input type="file" name="screenshots[]" multiple class="hidden-file-input hidden" data-target="monotaro">
                            <button type="submit" id="scanMonotaroBtn" data-default-label="Scan Monotaro" class="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:from-blue-700 hover:to-indigo-700 transition">
                                Scan Monotaro
                            </button>
                        </form>

                        <form action="{{ route('procurement.comparisons.scan.others', $procurement) }}" method="POST" enctype="multipart/form-data" onsubmit="return transferFiles(this, 'scanOthersBtn')">
                            @csrf
                            <input type="hidden" name="scan_mode" value="others">
                            <input type="hidden" name="default_type" class="hidden-default-type" value="">
                            <input type="file" name="screenshots[]" multiple class="hidden-file-input hidden" data-target="others">
                            <button type="submit" id="scanOthersBtn" data-default-label="Scan Other Marketplaces" class="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-gradient-to-r from-rose-500 to-pink-600 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:from-rose-600 hover:to-pink-700 transition">
                                Scan Other Marketplaces
                            </button>
                        </form>
                    </div>
                @endif

                {{-- Form Koreksi & Input Manual Vendor + Lampiran Nota & Barang --}}
                <form action="{{ route('procurement.comparisons.store', $procurement) }}" method="POST" enctype="multipart/form-data" class="{{ $isAdmin ? 'pt-4 border-t border-gray-100 dark:border-gray-700' : '' }} space-y-4">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Manual Input, Criteria &amp; Attachment Form</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Lengkapi parameter harga, ongkir, diskon, estimasi pengiriman, rating bintang, terjual, penilaian, dan lampiran gambar.</p>
                        </div>
                        <button type="button" onclick="addVendorRow()" class="inline-flex items-center gap-1.5 rounded-lg border border-teal-600 px-3 py-1.5 text-xs font-semibold text-teal-700 dark:text-teal-400 hover:bg-teal-50 dark:hover:bg-teal-900/20 transition">
                            + Add Vendor Row
                        </button>
                    </div>

                    <div id="vendorRowsContainer" class="space-y-3">
                        @php
                            $initialVendors = $vendorsCollection->count() > 0
                                ? $vendorsCollection->map(fn ($v) => [
                                    'vendor_name'        => $v->vendor_name,
                                    'marketplace'        => $v->marketplace,
                                    'subtotal'           => (float) $v->subtotal,
                                    'shipping_cost'      => (float) $v->shipping_cost,
                                    'discount_voucher'   => (float) $v->discount_voucher,
                                    'tax_ppn'            => (float) $v->tax_ppn,
                                    'estimated_delivery' => $v->estimated_delivery,
                                    'rating_star'        => (float) ($v->rating_star ?? 0),
                                    'sold_count'         => (int) ($v->sold_count ?? 0),
                                    'review_count'       => (int) ($v->review_count ?? 0),
                                ])->toArray()
                                : [[
                                    'vendor_name'        => '',
                                    'marketplace'        => '',
                                    'subtotal'           => 0,
                                    'shipping_cost'      => 0,
                                    'discount_voucher'   => 0,
                                    'tax_ppn'            => 0,
                                    'estimated_delivery' => '',
                                    'rating_star'        => 0,
                                    'sold_count'         => 0,
                                    'review_count'       => 0,
                                ]];
                        @endphp

                        @foreach($initialVendors as $idx => $row)
                            <div class="vendor-row p-4 border border-gray-200 dark:border-gray-700 rounded-xl bg-gray-50 dark:bg-gray-900/30 space-y-3">
                                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                    <div class="md:col-span-3">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Vendor Name <span class="text-rose-500">*</span></label>
                                        <input type="text" name="vendors[{{ $idx }}][vendor_name]" value="{{ $row['vendor_name'] }}" required placeholder="e.g. Shopee / Monotaro"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Marketplace</label>
                                        <input type="text" name="vendors[{{ $idx }}][marketplace]" value="{{ $row['marketplace'] }}" placeholder="Shopee"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Subtotal (Rp)</label>
                                        <input type="number" name="vendors[{{ $idx }}][subtotal]" value="{{ $row['subtotal'] }}" min="0" step="any"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Ongkir</label>
                                        <input type="number" name="vendors[{{ $idx }}][shipping_cost]" value="{{ $row['shipping_cost'] }}" min="0" step="any"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Diskon</label>
                                        <input type="number" name="vendors[{{ $idx }}][discount_voucher]" value="{{ $row['discount_voucher'] }}" min="0" step="any"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">PPN</label>
                                        <input type="number" name="vendors[{{ $idx }}][tax_ppn]" value="{{ $row['tax_ppn'] }}" min="0" step="any"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Est. Kirim</label>
                                        <input type="text" name="vendors[{{ $idx }}][estimated_delivery]" value="{{ $row['estimated_delivery'] }}" placeholder="2-3 hari"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div class="md:col-span-1 flex items-center justify-end">
                                        @if($idx > 0)
                                            <button type="button" onclick="this.closest('.vendor-row').remove()" class="p-2 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-md transition" title="Remove Row">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-gray-200/70 dark:border-gray-700/70">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Rating Bintang (0.0 - 5.0)</label>
                                        <input type="number" name="vendors[{{ $idx }}][rating_star]" value="{{ $row['rating_star'] }}" min="0" max="5" step="0.1" placeholder="5.0"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jumlah Terjual (mis. 4000 atau 4RB+)</label>
                                        <input type="text" name="vendors[{{ $idx }}][sold_count]" value="{{ $row['sold_count'] }}" placeholder="4RB+"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jumlah Penilaian (mis. 1900 atau 1,9RB)</label>
                                        <input type="text" name="vendors[{{ $idx }}][review_count]" value="{{ $row['review_count'] }}" placeholder="1,9RB"
                                            class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/20 p-3.5">
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                                Lampiran Screenshot Nota / Checkout (Opsional)
                            </label>
                            <input type="file" name="invoice_screenshots[]" accept="image/jpeg,image/png,image/webp" multiple
                                class="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100">
                        </div>

                        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/20 p-3.5">
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                                Lampiran Screenshot Barang / Produk (Opsional)
                            </label>
                            <input type="file" name="product_screenshots[]" accept="image/jpeg,image/png,image/webp" multiple
                                class="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-teal-700 transition">
                            Save &amp; Calculate SAW
                        </button>
                    </div>
                </form>
            </div>
        </section>
        @endif

        {{-- ═══ TABLE VENDOR ═══ --}}
        <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Comparison Recap</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $vendorsCollection->count() }} vendors — SAW Weights: Price (0.25), Delivery (0.15), Star Rating (0.15), Sold Count (0.15), Shipping (0.10), Discount (0.10), Reviews (0.10)
                    </p>
                </div>

                <a href="{{ route('procurement.comparisons.print-evidence', $procurement) }}" target="_blank"
                class="inline-flex items-center gap-1.5 rounded-lg border border-amber-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-semibold text-amber-700 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Cetak Bukti Gambar ({{ $attachmentsCollection->count() }})
                </a>
            </header>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50">
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Vendor / Store</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Subtotal</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Shipping</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Discount</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Tax</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Total</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Delivery &amp; Rating</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Sold / Reviews</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Status</th>
                            <th class="px-4 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse($vendorsCollection as $vendor)
                            @php
                                $isSelected = (bool) $vendor->is_winner;
                                $starVal = (float) ($vendor->rating_star ?? $vendor->saw_rating ?? 0);
                                $soldVal = (int) ($vendor->sold_count ?? 0);
                                $revVal  = (int) ($vendor->review_count ?? 0);
                                $candidateGroups = $parseVendorCandidateGroups($vendor);
                                $totalRecommendedCount = collect($candidateGroups)->sum(fn ($g) => count($g['recommended']));
                                $totalRejectedCount    = collect($candidateGroups)->sum(fn ($g) => count($g['rejected']));
                            @endphp
                            <tr class="{{ $isSelected ? 'bg-teal-50/50 dark:bg-teal-900/20' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                                <td class="px-4 py-4 font-semibold text-gray-900 dark:text-white">
                                    {{ $vendor->vendor_name }}
                                    @if($vendor->marketplace)
                                        <span class="block text-xs font-normal text-gray-400">{{ $vendor->marketplace }}</span>
                                    @endif
                                    @if(!is_null($vendor->saw_score))
                                        <span class="inline-block mt-1 text-[11px] font-mono text-indigo-600 dark:text-indigo-400">SAW: {{ number_format((float) $vendor->saw_score, 4) }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-right text-gray-600 dark:text-gray-300">Rp {{ number_format((float) $vendor->subtotal, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-gray-600 dark:text-gray-300">Rp {{ number_format((float) $vendor->shipping_cost, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-rose-600 dark:text-rose-400">- Rp {{ number_format((float) $vendor->discount_voucher, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-gray-600 dark:text-gray-300">Rp {{ number_format((float) $vendor->tax_ppn, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right font-bold text-teal-600 dark:text-teal-400">Rp {{ number_format((float) $vendor->total_price, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-center text-xs text-gray-600 dark:text-gray-300">
                                    <div>{{ $vendor->estimated_delivery ?: '-' }}</div>
                                    <div class="font-semibold text-amber-600 dark:text-amber-400">★ {{ number_format($starVal, 1) }}</div>
                                </td>
                                <td class="px-4 py-4 text-center text-xs text-gray-700 dark:text-gray-300">
                                    <div>Terjual: <span class="font-semibold">{{ number_format($soldVal, 0, ',', '.') }}</span></div>
                                    <div class="text-gray-500 dark:text-gray-400">Penilaian: {{ number_format($revVal, 0, ',', '.') }}</div>
                                </td>
                                <td class="px-4 py-4 text-center">
                                    @if($isSelected)
                                        <span class="rounded-full bg-emerald-100 dark:bg-emerald-900/40 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">SAW Recommended</span>
                                    @elseif($canShowInputForms)
                                        <form action="{{ route('procurement.comparisons.select', [$procurement, $vendor]) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="rounded-md px-2.5 py-1 text-xs font-semibold text-teal-600 hover:bg-teal-50 dark:text-teal-400 dark:hover:bg-teal-900/30">Select</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-right">
                                    @if($canShowInputForms)
                                        <button type="button"
                                                data-delete-url="{{ route('procurement.comparisons.destroy', [$procurement, $vendor]) }}"
                                                data-vendor-name="{{ $vendor->vendor_name }}"
                                                onclick="openDeleteVendorModal(this.dataset)"
                                                class="text-rose-600 dark:text-rose-400 hover:underline font-medium">
                                            Delete
                                        </button>
                                    @else
                                        <span class="text-xs text-gray-400 dark:text-gray-500">Locked</span>
                                    @endif
                                </td>
                            </tr>

                            @if(count($candidateGroups) > 0)
                                <tr class="bg-gray-50/70 dark:bg-gray-900/30">
                                    <td colspan="10" class="p-4 space-y-3">
                                        <div class="flex items-center gap-2 mb-2">
                                            <span class="text-[11px] font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                                                Rincian Hasil Scan Per Kategori
                                            </span>
                                            <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                                ({{ $totalRecommendedCount }} Rekomendasi, {{ $totalRejectedCount }} Eliminasi)
                                            </span>
                                        </div>

                                        @foreach($candidateGroups as $grp)
                                            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden shadow-sm" x-data="{ open: false }">
                                                <button type="button" @click="open = !open" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900/60 flex flex-wrap items-center justify-between gap-2 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors cursor-pointer group">
                                                    <div class="flex items-center gap-3">
                                                        <div class="flex h-6 w-6 items-center justify-center rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-sm group-hover:border-teal-500 transition-colors">
                                                            <svg :class="{'rotate-180 text-teal-600': open, 'text-gray-400': !open}" class="h-3.5 w-3.5 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                                            </svg>
                                                        </div>
                                                        <div class="text-left">
                                                            <span class="text-sm font-bold text-gray-800 dark:text-gray-100">{{ $grp['category_label'] }}</span>
                                                            @if(!empty($grp['scanned_at']) && $grp['scanned_at'] !== '-')
                                                                <span class="ml-2 text-[11px] text-gray-400">• Scan: {{ $grp['scanned_at'] }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center gap-2 text-[11px]">
                                                        <span class="rounded-full bg-emerald-100 dark:bg-emerald-900/40 px-2.5 py-0.5 font-semibold text-emerald-700 dark:text-emerald-300">
                                                            Lolos: {{ count($grp['recommended']) }}
                                                        </span>
                                                        @if(count($grp['rejected']) > 0)
                                                            <span class="rounded-full bg-rose-100 dark:bg-rose-900/40 px-2.5 py-0.5 font-semibold text-rose-700 dark:text-rose-300">
                                                                Tidak Lolos: {{ count($grp['rejected']) }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                </button>

                                                <div x-show="open"
                                                    x-transition:enter="transition ease-out duration-200"
                                                    x-transition:enter-start="opacity-0 -translate-y-1"
                                                    x-transition:enter-end="opacity-100 translate-y-0"
                                                    class="p-3 space-y-3 border-t border-gray-200 dark:border-gray-700">
                                                    @foreach($grp['recommended'] as $recIdx => $recItem)
                                                        <div class="rounded-lg border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/50 dark:bg-emerald-950/20 p-3">
                                                            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                                                <div class="space-y-1">
                                                                    <div class="flex flex-wrap items-center gap-2">
                                                                        <span class="inline-flex items-center rounded-md bg-emerald-600 px-2 py-0.5 text-[11px] font-bold text-white">
                                                                            #{{ $recIdx + 1 }} Direkomendasikan SAW
                                                                        </span>
                                                                        @if(isset($recItem['saw_score']) && $recItem['saw_score'] !== null)
                                                                            <span class="font-mono text-[11px] font-semibold text-emerald-800 dark:text-emerald-300 bg-emerald-100/80 dark:bg-emerald-900/50 px-2 py-0.5 rounded">
                                                                                Skor SAW: {{ number_format((float) $recItem['saw_score'], 4) }}
                                                                            </span>
                                                                        @endif
                                                                    </div>
                                                                    <div class="text-xs font-semibold text-gray-900 dark:text-white">
                                                                        {{ $recItem['product_name'] }}
                                                                        @if(!empty($recItem['variant']))
                                                                            <span class="font-normal text-gray-500 dark:text-gray-400">({{ $recItem['variant'] }})</span>
                                                                        @endif
                                                                    </div>
                                                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-gray-600 dark:text-gray-300">
                                                                        <span>Est. Kirim: <strong class="text-gray-800 dark:text-gray-100">{{ $recItem['estimated_delivery'] ?: '-' }}</strong></span>
                                                                        <span>Rating: <strong class="text-amber-600 dark:text-amber-400">★ {{ number_format((float) ($recItem['rating_star'] ?? 0), 1) }}</strong></span>
                                                                        <span>Terjual: <strong class="text-gray-800 dark:text-gray-100">{{ number_format((int) ($recItem['sold_count'] ?? 0), 0, ',', '.') }}</strong></span>
                                                                        <span>Penilaian: <strong class="text-gray-800 dark:text-gray-100">{{ number_format((int) ($recItem['review_count'] ?? 0), 0, ',', '.') }}</strong></span>
                                                                    </div>
                                                                </div>

                                                                <div class="flex items-center justify-between lg:justify-end gap-5 text-xs shrink-0 border-t lg:border-t-0 pt-2 lg:pt-0 border-emerald-200/60 dark:border-emerald-800/50">
                                                                    <div class="text-left lg:text-right">
                                                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">Qty × Harga Satuan</div>
                                                                        <div class="font-medium text-gray-800 dark:text-gray-200">
                                                                            {{ $recItem['quantity'] }} × Rp {{ number_format((float) $recItem['unit_price'], 0, ',', '.') }}
                                                                        </div>
                                                                    </div>
                                                                    <div class="text-right">
                                                                        <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium">Subtotal Masuk</div>
                                                                        <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300">
                                                                            Rp {{ number_format((float) $recItem['subtotal'], 0, ',', '.') }}
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach

                                                    @if(count($grp['rejected']) > 0)
                                                        <div class="rounded-lg border border-rose-200 dark:border-rose-800/70 bg-rose-50/75 dark:bg-rose-950/25 p-3 space-y-2.5">
                                                            <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-300">
                                                                <span>Blok Produk Tidak Lolos SAW ({{ count($grp['rejected']) }} opsi dieliminasi)</span>
                                                                <span class="font-normal normal-case text-rose-600 dark:text-rose-400">Tidak masuk perhitungan subtotal</span>
                                                            </div>

                                                            <div class="space-y-2">
                                                                @foreach($grp['rejected'] as $rejItem)
                                                                    <div class="rounded-md border border-rose-200/90 dark:border-rose-800/60 bg-white/80 dark:bg-gray-900/50 p-2.5 opacity-95">
                                                                        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5">
                                                                            <div class="space-y-1">
                                                                                <div class="flex flex-wrap items-center gap-2">
                                                                                    <span class="inline-flex items-center rounded bg-rose-100 dark:bg-rose-900/60 px-2 py-0.5 text-[11px] font-bold text-rose-700 dark:text-rose-300">
                                                                                        Tidak Lolos SAW
                                                                                    </span>
                                                                                    @if(isset($rejItem['saw_score']) && $rejItem['saw_score'] !== null)
                                                                                        <span class="font-mono text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                                                                                            Skor SAW: {{ number_format((float) $rejItem['saw_score'], 4) }}
                                                                                        </span>
                                                                                    @endif
                                                                                </div>
                                                                                <div class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                                                                                    {{ $rejItem['product_name'] }}
                                                                                    @if(!empty($rejItem['variant']))
                                                                                        <span class="font-normal text-gray-500 dark:text-gray-400">({{ $rejItem['variant'] }})</span>
                                                                                    @endif
                                                                                </div>
                                                                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-gray-500 dark:text-gray-400">
                                                                                    <span>Est. Kirim: <strong>{{ $rejItem['estimated_delivery'] ?: '-' }}</strong></span>
                                                                                    <span>Rating: <strong class="text-amber-600/90 dark:text-amber-400/90">★ {{ number_format((float) ($rejItem['rating_star'] ?? 0), 1) }}</strong></span>
                                                                                    <span>Terjual: <strong>{{ number_format((int) ($rejItem['sold_count'] ?? 0), 0, ',', '.') }}</strong></span>
                                                                                    <span>Penilaian: <strong>{{ number_format((int) ($rejItem['review_count'] ?? 0), 0, ',', '.') }}</strong></span>
                                                                                </div>
                                                                            </div>

                                                                            <div class="flex flex-wrap items-center justify-between lg:justify-end gap-4 text-xs shrink-0 border-t lg:border-t-0 pt-2 lg:pt-0 border-rose-200/60 dark:border-rose-800/40">
                                                                                <div class="text-left lg:text-right">
                                                                                    <div class="text-[11px] text-gray-400">Qty × Harga Satuan</div>
                                                                                    <div class="font-medium text-gray-600 dark:text-gray-300">
                                                                                        {{ $rejItem['quantity'] }} × Rp {{ number_format((float) $rejItem['unit_price'], 0, ',', '.') }}
                                                                                    </div>
                                                                                </div>
                                                                                <div class="text-right">
                                                                                    <div class="text-[11px] text-rose-600 dark:text-rose-400 font-medium">Diblokir (Tidak Masuk)</div>
                                                                                    <div class="text-xs font-semibold line-through text-rose-600 dark:text-rose-400">
                                                                                        Rp {{ number_format((float) $rejItem['subtotal'], 0, ',', '.') }}
                                                                                    </div>
                                                                                </div>

                                                                                @if($canShowInputForms)
                                                                                    <form action="{{ route('procurement.comparisons.override-saw', [$procurement, $vendor]) }}" method="POST"
                                                                                        onsubmit="return confirm('Loloskan item ini ke daftar barang resmi vendor & hitung ulang total?')">
                                                                                        @csrf
                                                                                        @method('PATCH')
                                                                                        <input type="hidden" name="batch_id" value="{{ $rejItem['batch_id'] ?? $grp['batch_id'] ?? 'default' }}">
                                                                                        <input type="hidden" name="group_key" value="{{ $rejItem['group_key'] ?? '' }}">
                                                                                        <input type="hidden" name="product_name" value="{{ $rejItem['product_name'] ?? '' }}">
                                                                                        <input type="hidden" name="unit_price" value="{{ $rejItem['unit_price'] ?? 0 }}">
                                                                                        <button type="submit"
                                                                                                class="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white shadow-sm hover:bg-emerald-700 transition">
                                                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                                                            </svg>
                                                                                            Loloskan ke Daftar Barang
                                                                                        </button>
                                                                                    </form>
                                                                                @endif
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </td>
                                </tr>
                            @elseif($vendor->items && $vendor->items->count() > 0)
                                <tr class="bg-gray-50/70 dark:bg-gray-900/30">
                                    <td colspan="10" class="p-4">
                                        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden shadow-sm" x-data="{ open: false }">
                                            <button type="button" @click="open = !open" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900/60 flex flex-wrap items-center justify-between gap-2 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors cursor-pointer group">
                                                <div class="flex items-center gap-3">
                                                    <div class="flex h-6 w-6 items-center justify-center rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-sm group-hover:border-teal-500 transition-colors">
                                                        <svg :class="{'rotate-180 text-teal-600': open, 'text-gray-400': !open}" class="h-3.5 w-3.5 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                                        </svg>
                                                    </div>
                                                    <div class="text-left">
                                                        <span class="text-sm font-bold text-gray-800 dark:text-gray-100">Daftar Barang</span>
                                                        <span class="ml-2 text-[11px] text-gray-500 dark:text-gray-400 font-medium">({{ $vendor->items->count() }} item)</span>
                                                    </div>
                                                </div>
                                            </button>

                                            <div x-show="open" x-transition class="p-3 border-t border-gray-200 dark:border-gray-700">
                                                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                                                    <table class="w-full text-left text-xs">
                                                        <thead>
                                                            <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400">
                                                                <th class="px-3 py-2 font-semibold">Nama Barang</th>
                                                                <th class="px-3 py-2 font-semibold">Varian</th>
                                                                <th class="px-3 py-2 font-semibold text-center">Qty</th>
                                                                <th class="px-3 py-2 font-semibold text-right">Harga Satuan</th>
                                                                <th class="px-3 py-2 font-semibold text-right">Subtotal</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                                            @foreach($vendor->items as $item)
                                                                <tr>
                                                                    <td class="px-3 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $item->product_name }}</td>
                                                                    <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $item->variant ?: '-' }}</td>
                                                                    <td class="px-3 py-2 text-center text-gray-700 dark:text-gray-300">{{ $item->quantity }}</td>
                                                                    <td class="px-3 py-2 text-right text-gray-700 dark:text-gray-300">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                                                                    <td class="px-3 py-2 text-right font-semibold text-gray-900 dark:text-white">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr><td colspan="10" class="px-6 py-16 text-center text-gray-500 dark:text-gray-400">No comparison data yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($attachmentsCollection->count() > 0)
                <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/20">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-semibold text-gray-800 dark:text-gray-200">Lampiran Tersimpan:</span>
                            <span class="inline-flex items-center rounded-md bg-teal-50 dark:bg-teal-900/30 border border-teal-200 dark:border-teal-800 px-2.5 py-1 font-medium text-teal-700 dark:text-teal-300">
                                Nota / Checkout: {{ $invoiceAttachments->count() }}
                            </span>
                            <span class="inline-flex items-center rounded-md bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 px-2.5 py-1 font-medium text-indigo-700 dark:text-indigo-300">
                                Barang / Produk: {{ $productAttachments->count() }}
                            </span>
                        </div>
                        <a href="{{ route('procurement.comparisons.print-evidence', $procurement) }}" target="_blank" class="font-semibold text-amber-700 dark:text-amber-400 hover:underline">
                            Buka Halaman Cetak Lampiran →
                        </a>
                    </div>
                </div>
            @endif

            @if($hasVendors)
                <footer class="px-6 py-5 border-t border-gray-100 dark:border-gray-700 bg-gradient-to-r from-teal-50/50 to-emerald-50/50 dark:from-teal-900/10 dark:to-emerald-900/10 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
                    <div>
                        <div class="text-sm font-semibold text-gray-900 dark:text-white">
                            @if($isFinalApproved)
                                Final PR Validated
                            @elseif($isPendingFinalSign)
                                Waiting for Final Signature
                            @elseif($isPendingFinalReview)
                                Waiting for Format Review
                            @elseif($isRevision)
                                Final PR Needs Revision
                            @elseif($isRejected)
                                Final PR Rejected
                            @elseif($procurement->winnerVendor)
                                Vendor Selected — Ready for Final PR
                            @else
                                Vendors Added — Ready for Final PR
                            @endif
                        </div>
                        <div class="text-xs text-gray-600 dark:text-gray-400">
                            @if($isFinalApproved)
                                You can now proceed to the PO/Cash Advance/Reimbursement process.
                            @elseif($isPendingFinalSign)
                                Please print the PDF, get the Manager's wet signature, then click Validate.
                            @elseif($isPendingFinalReview)
                                Input atau sesuaikan nomor Final PR lalu review format, kemudian klik Approve Format.
                            @elseif($isRevision)
                                Perbaiki data vendor atau Final PR sesuai catatan revisi, lalu lanjutkan ke Final PR.
                            @elseif($isRejected)
                                Dokumen Final PR telah ditolak.
                            @else
                                Please continue to create the Final PR Form.
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5 w-full lg:w-auto justify-end">
                        @if($isAdmin && !$isAllFinalSignaturesApproved && ($isPendingFinalSign || $isFinalApproved))
                            <button type="button"
                                    data-confirm-url="{{ route('procurement.approve-all-final-signatures', $procurement) }}"
                                    data-modal-title="Approve Final (6 TTD)"
                                    data-modal-message="Setujui dan isi ke-6 tanda tangan Final PR (Ops. MGR, FEM. MGR, COO, Accounting MGR, CFO, dan CEO) sekarang?"
                                    data-modal-btn="Approve 6 TTD"
                                    data-modal-theme="emerald"
                                    onclick="openComparisonConfirmModal(this.dataset)"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 shadow-sm transition">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                Approve Final (6 TTD)
                            </button>
                        @endif

                        @if($isPendingFinalReview)
                            @if($isAdmin)
                                <form id="reviewFinalNumberForm" action="{{ route('procurement.comparisons.update-final-number', $procurement) }}" method="POST" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <div class="flex items-center rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden focus-within:ring-2 focus-within:ring-teal-500">
                                        <input type="text"
                                            id="reviewNoPrefixInput"
                                            name="no_prefix"
                                            value="{{ old('no_prefix', $existingFinalPrefix) }}"
                                            maxlength="2"
                                            required
                                            placeholder="01"
                                            oninput="this.value = this.value.replace(/\D/g, '').slice(0, 2)"
                                            class="w-14 text-center border-none bg-transparent text-sm px-2 py-2 font-mono font-semibold text-gray-900 dark:text-white focus:ring-0 focus:outline-none">
                                        <span class="text-xs sm:text-sm font-mono text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-800 px-3 py-2 border-l border-gray-200 dark:border-gray-700">
                                            /PR/{{ $defaultReviewSuffix }}
                                        </span>
                                    </div>
                                    <input type="hidden" name="no_suffix" value="{{ $defaultReviewSuffix }}">
                                    <button type="submit" class="rounded-lg bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-700 shadow-sm whitespace-nowrap transition">
                                        Simpan Nomor
                                    </button>
                                </form>

                                <a href="{{ route('procurement.print.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                    Print Draft
                                </a>
                                <a href="{{ route('procurement.pdf.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-teal-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-teal-700 dark:text-teal-400 hover:bg-teal-50 dark:hover:bg-teal-900/30 transition">
                                    PDF Draft
                                </a>

                                <button type="button"
                                        data-confirm-url="{{ route('procurement.approve-final-format', $procurement) }}"
                                        data-modal-title="Approve Final PR Format"
                                        data-modal-message="Are you sure the Final PR format and number are correct?"
                                        data-modal-btn="Approve Format"
                                        data-modal-theme="emerald"
                                        onclick="handleApproveFormatClick(this.dataset)"
                                        class="rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700 shadow-sm transition">
                                    Approve Format
                                </button>
                            @else
                                <div class="flex items-center gap-2 text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20 px-3 py-2 rounded-lg text-xs font-medium border border-amber-200 dark:border-amber-800/50">
                                    Waiting for Admin to input number &amp; review format.
                                </div>
                            @endif
                        @elseif($isPendingFinalSign)
                            <a href="{{ route('procurement.print.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                </svg>
                                Print PR Final
                            </a>
                            <a href="{{ route('procurement.pdf.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-teal-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-teal-700 dark:text-teal-400 hover:bg-teal-50 dark:hover:bg-teal-900/30 transition">
                                PDF PR Final
                            </a>

                            @if($isAdmin)
                                <button type="button"
                                        data-confirm-url="{{ route('procurement.validate-final-signature', $procurement) }}"
                                        data-modal-title="Validate Final Signature"
                                        data-modal-message="Is the Manager signature affixed and are you sure you want to validate?"
                                        data-modal-btn="Validate Signature"
                                        data-modal-theme="indigo"
                                        onclick="openComparisonConfirmModal(this.dataset)"
                                        class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 shadow-sm">
                                    Validate Final Signature
                                </button>
                            @endif
                        @elseif($isFinalApproved)
                            @if($isAdmin)
                                @if($procurement->procurement_method === 'po')
                                    <a href="{{ route('procurement.purchases.create', $procurement) }}" class="rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 shadow-sm">
                                        Create PO
                                    </a>
                                @elseif($procurement->procurement_method === 'cash_advance')
                                    <a href="{{ route('cash-advances.create', ['procurement_request_id' => $procurement->id]) }}" class="rounded-lg bg-purple-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-purple-700 shadow-sm">
                                        Create Cash Advance
                                    </a>
                                @elseif($procurement->procurement_method === 'reimbursement')
                                    <a href="{{ route('reimbursement.create', ['procurement_request_id' => $procurement->id]) }}" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 shadow-sm">
                                        Create Reimbursement
                                    </a>
                                @endif
                            @else
                                <div class="flex items-center gap-2 text-teal-700 dark:text-teal-300 bg-teal-50 dark:bg-teal-900/20 px-3 py-2 rounded-lg text-xs font-medium border border-teal-200 dark:border-teal-800/50">
                                    Final PR Validated. Waiting for Admin to create PO.
                                </div>
                            @endif

                            <a href="{{ route('procurement.print.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                </svg>
                                Print Final PR
                            </a>

                            <a href="{{ route('procurement.pdf.final', $procurement) }}" target="_blank" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-teal-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-semibold text-teal-700 dark:text-teal-400 hover:bg-teal-50 dark:hover:bg-teal-900/30 transition">
                                View Final PR PDF
                            </a>
                        @elseif(!$isRejected)
                            <a href="{{ route('procurement.comparisons.final-pr.create', $procurement) }}"
                            class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-indigo-600 to-purple-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:from-indigo-700 hover:to-purple-700 transition">
                                Save &amp; Continue to Final PR
                            </a>
                        @endif
                    </div>
                </footer>
            @endif
        </section>
    </div>

    {{-- CONFIRMATION MODAL --}}
    <div id="comparisonConfirmModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeComparisonConfirmModal()"></div>
        <div class="relative z-10 flex items-center justify-center min-h-full p-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
                <form id="comparisonConfirmForm" action="" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="flex items-start gap-3 mb-4">
                        <div id="comparisonConfirmIconWrap" class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h3 id="comparisonConfirmTitle" class="text-base font-bold text-gray-900 dark:text-white">Confirm Action</h3>
                            <p id="comparisonConfirmMessage" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" onclick="closeComparisonConfirmModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                        <button type="submit" id="comparisonConfirmBtn" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- DELETE VENDOR MODAL --}}
    <div id="deleteVendorModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeDeleteVendorModal()"></div>
        <div class="relative z-10 flex items-center justify-center min-h-full p-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
                <form id="deleteVendorForm" action="" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="flex items-start gap-3 mb-4">
                        <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-red-100 dark:bg-red-900/40 text-red-600 dark:text-red-400">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-bold text-gray-900 dark:text-white">Delete Vendor</h3>
                            <p id="deleteVendorMessage" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Are you sure you want to delete this vendor?</p>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" onclick="closeDeleteVendorModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                        <button type="submit" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition">Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endsection

    @push('scripts')
    <script>
        function prChecklistManager(config) {
            return {
                storageKey: config.storageKey,
                items: config.items || [],
                manualMap: {},
                showChecklist: true,
                filterStatus: 'all',

                init() {
                    try {
                        const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
                        if (saved && typeof saved === 'object') {
                            this.manualMap = saved;
                        }
                    } catch (e) {
                        this.manualMap = {};
                    }
                    this.showChecklist = this.pendingCount > 0;
                },

                saveManualMap() {
                    try {
                        localStorage.setItem(this.storageKey, JSON.stringify(this.manualMap));
                    } catch (e) {}
                },

                isManualChecked(key) {
                    return Boolean(this.manualMap[key]);
                },

                isItemDone(key) {
                    const found = this.items.find(i => i.key === key);
                    if (!found) return false;
                    return Boolean(found.autoCompared) || Boolean(this.manualMap[key]);
                },

                toggleManualCheck(key, checked) {
                    const found = this.items.find(i => i.key === key);
                    if (!found || found.autoCompared) return;

                    if (checked) {
                        this.manualMap = { ...this.manualMap, [key]: true };
                    } else {
                        const copy = { ...this.manualMap };
                        delete copy[key];
                        this.manualMap = copy;
                    }
                    this.saveManualMap();
                },

                shouldShowRow(key) {
                    const done = this.isItemDone(key);
                    if (this.filterStatus === 'done') return done;
                    if (this.filterStatus === 'pending') return !done;
                    return true;
                },

                get totalCount() {
                    return this.items.length;
                },

                get doneCount() {
                    return this.items.filter(i => Boolean(i.autoCompared) || Boolean(this.manualMap[i.key])).length;
                },

                get pendingCount() {
                    return Math.max(0, this.totalCount - this.doneCount);
                }
            };
        }

        let vendorIndex = {{ count($initialVendors ?? []) }};
        let savedFinalPrefixState = @json($existingFinalPrefix);

        async function handleApproveFormatClick(dataset) {
            const prefixInput = document.getElementById('reviewNoPrefixInput');
            const updateForm  = document.getElementById('reviewFinalNumberForm');

            if (prefixInput && updateForm) {
                const cleanPrefix = (prefixInput.value || '').replace(/\D/g, '').slice(0, 2);
                if (!cleanPrefix) {
                    alert('Silakan isi nomor urut Final PR terlebih dahulu sebelum Approve Format.');
                    prefixInput.focus();
                    return;
                }

                const padded = cleanPrefix.padStart(2, '0');
                if (padded !== savedFinalPrefixState) {
                    const formData = new FormData(updateForm);
                    formData.set('no_prefix', padded);

                    try {
                        const resp = await fetch(updateForm.action, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json, text/html'
                            },
                            body: formData
                        });

                        if (!resp.ok) {
                            let errMsg = 'Gagal menyimpan nomor Final PR. Periksa kembali nomor urut.';
                            try {
                                const data = await resp.json();
                                if (data?.message) errMsg = data.message;
                            } catch (_) {}
                            alert(errMsg);
                            prefixInput.focus();
                            return;
                        }

                        prefixInput.value = padded;
                        savedFinalPrefixState = padded;
                    } catch (e) {
                        alert('Terjadi gangguan jaringan saat menyimpan nomor Final PR.');
                        return;
                    }
                }
            }

            openComparisonConfirmModal(dataset);
        }

        function openComparisonConfirmModal(dataset) {
            const modal = document.getElementById('comparisonConfirmModal');
            const form = document.getElementById('comparisonConfirmForm');
            const title = document.getElementById('comparisonConfirmTitle');
            const msg = document.getElementById('comparisonConfirmMessage');
            const btn = document.getElementById('comparisonConfirmBtn');
            const iconWrap = document.getElementById('comparisonConfirmIconWrap');

            form.action = dataset.confirmUrl;
            title.innerText = dataset.modalTitle || 'Confirm Action';
            msg.innerText = dataset.modalMessage || 'Are you sure you want to proceed?';
            btn.innerText = dataset.modalBtn || 'Confirm';

            if (dataset.modalTheme === 'indigo') {
                iconWrap.className = 'flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-indigo-100 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400';
                btn.className = 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition';
            } else {
                iconWrap.className = 'flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400';
                btn.className = 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition';
            }

            modal?.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeComparisonConfirmModal() {
            document.getElementById('comparisonConfirmModal')?.classList.add('hidden');
            document.body.style.overflow = '';
        }

        function openDeleteVendorModal(dataset) {
            const modal = document.getElementById('deleteVendorModal');
            const form = document.getElementById('deleteVendorForm');
            const msg = document.getElementById('deleteVendorMessage');

            form.action = dataset.deleteUrl;
            msg.innerText = dataset.vendorName
                ? `Are you sure you want to delete vendor "${dataset.vendorName}"?`
                : 'Are you sure you want to delete this vendor?';

            modal?.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeDeleteVendorModal() {
            document.getElementById('deleteVendorModal')?.classList.add('hidden');
            document.body.style.overflow = '';
        }

        @if($isAdmin)
        let sharedFileBuffer = new DataTransfer();

        function refreshFileInputAndLabel() {
            const input = document.getElementById('multiScreenshotInput');
            const label = document.getElementById('fileCountInfo');
            if (!input) return;

            input.files = sharedFileBuffer.files;
            const count = sharedFileBuffer.files.length;

            if (label) {
                if (count > 0) {
                    label.innerText = `${count} file(s) selected / pasted (ready to scan)`;
                    label.classList.add('text-teal-600');
                } else {
                    label.innerText = 'Click to select or paste screenshots with Ctrl + V (nota & barang)';
                    label.classList.remove('text-teal-600');
                }
            }
        }

        function appendFilesToBuffer(fileList) {
            if (!fileList || fileList.length === 0) return 0;

            let added = 0;
            for (let i = 0; i < fileList.length; i++) {
                const file = fileList[i];
                if (!file) continue;

                const isImageMime = file.type && file.type.startsWith('image/');
                const isImageExt  = /\.(jpe?g|png|webp)$/i.test(file.name || '');

                if (!isImageMime && !isImageExt) continue;

                const ext = (file.name && file.name.includes('.'))
                    ? file.name.split('.').pop().toLowerCase()
                    : ((file.type || '').split('/')[1] || 'png');

                const safeName = file.name && file.name !== 'image.png'
                    ? file.name
                    : `pasted_${Date.now()}_${sharedFileBuffer.files.length + 1}.${ext}`;

                const normalizedFile = new File([file], safeName, {
                    type: file.type || `image/${ext === 'jpg' ? 'jpeg' : ext}`,
                    lastModified: Date.now()
                });

                sharedFileBuffer.items.add(normalizedFile);
                added++;
            }

            if (added > 0) {
                refreshFileInputAndLabel();
            }

            return added;
        }

        document.addEventListener('DOMContentLoaded', () => {
            const input = document.getElementById('multiScreenshotInput');
            if (input) {
                input.addEventListener('change', function () {
                    sharedFileBuffer = new DataTransfer();
                    appendFilesToBuffer(input.files);
                });
            }

            document.addEventListener('paste', function (event) {
                const target = event.target;
                const isTextField = target && (
                    (target.tagName === 'INPUT' && !['file', 'hidden'].includes((target.type || '').toLowerCase())) ||
                    target.tagName === 'TEXTAREA' ||
                    target.isContentEditable
                );

                const clipboardData = event.clipboardData || window.clipboardData;
                if (!clipboardData) return;

                const pastedFiles = [];

                if (clipboardData.items && clipboardData.items.length > 0) {
                    for (let i = 0; i < clipboardData.items.length; i++) {
                        const item = clipboardData.items[i];
                        if (item.kind === 'file' && item.type && item.type.startsWith('image/')) {
                            const file = item.getAsFile();
                            if (file) pastedFiles.push(file);
                        }
                    }
                }

                if (pastedFiles.length === 0 && clipboardData.files && clipboardData.files.length > 0) {
                    for (let i = 0; i < clipboardData.files.length; i++) {
                        const file = clipboardData.files[i];
                        if (file && file.type && file.type.startsWith('image/')) {
                            pastedFiles.push(file);
                        }
                    }
                }

                if (pastedFiles.length > 0) {
                    if (!isTextField) {
                        event.preventDefault();
                    }
                    appendFilesToBuffer(pastedFiles);
                }
            });
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                ['scanShopeeBtn', 'scanMonotaroBtn', 'scanOthersBtn'].forEach(id => {
                    const btn = document.getElementById(id);
                    if (btn) {
                        btn.disabled = false;
                        if (btn.dataset.defaultLabel) {
                            btn.innerText = btn.dataset.defaultLabel;
                        }
                    }
                });
            }
        });

        function transferFiles(form, buttonId) {
            if (sharedFileBuffer.files.length === 0) {
                alert('Please select or paste screenshots first before scanning.');
                return false;
            }
            const hiddenInput = form.querySelector('.hidden-file-input');
            if (hiddenInput) {
                hiddenInput.files = sharedFileBuffer.files;
            }
            const typeSelect = document.getElementById('scanAttachmentTypeSelect');
            const hiddenType = form.querySelector('.hidden-default-type');
            if (typeSelect && hiddenType) {
                hiddenType.value = typeSelect.value;
            }
            const btn = document.getElementById(buttonId);
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = `Processing...`;
            }
            return true;
        }
        @endif

        function addVendorRow() {
            const container = document.getElementById('vendorRowsContainer');
            if (!container) return;

            const newRow = document.createElement('div');
            newRow.className = 'vendor-row p-4 border border-gray-200 dark:border-gray-700 rounded-xl bg-gray-50 dark:bg-gray-900/30 space-y-3';

            newRow.innerHTML = `
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Vendor Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="vendors[${vendorIndex}][vendor_name]" required placeholder="e.g. Shopee / Monotaro" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Marketplace</label>
                        <input type="text" name="vendors[${vendorIndex}][marketplace]" placeholder="Shopee" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Subtotal (Rp)</label>
                        <input type="number" name="vendors[${vendorIndex}][subtotal]" value="0" min="0" step="any" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-1">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Ongkir</label>
                        <input type="number" name="vendors[${vendorIndex}][shipping_cost]" value="0" min="0" step="any" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-1">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Diskon</label>
                        <input type="number" name="vendors[${vendorIndex}][discount_voucher]" value="0" min="0" step="any" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-1">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">PPN</label>
                        <input type="number" name="vendors[${vendorIndex}][tax_ppn]" value="0" min="0" step="any" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-1">
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Est. Kirim</label>
                        <input type="text" name="vendors[${vendorIndex}][estimated_delivery]" placeholder="2-3 hari" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-2 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div class="md:col-span-1 flex items-center justify-end">
                        <button type="button" onclick="this.closest('.vendor-row').remove()" class="p-2 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-md transition" title="Remove Row">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-gray-200/70 dark:border-gray-700/70">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Rating Bintang (0.0 - 5.0)</label>
                        <input type="number" name="vendors[${vendorIndex}][rating_star]" value="0" min="0" max="5" step="0.1" placeholder="5.0" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jumlah Terjual (mis. 4000 atau 4RB+)</label>
                        <input type="text" name="vendors[${vendorIndex}][sold_count]" value="0" placeholder="4RB+" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Jumlah Penilaian (mis. 1900 atau 1,9RB)</label>
                        <input type="text" name="vendors[${vendorIndex}][review_count]" value="0" placeholder="1,9RB" class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-sm text-gray-900 dark:text-white focus:border-teal-500 focus:ring-1 focus:ring-teal-500">
                    </div>
                </div>
            `;
            container.appendChild(newRow);
            vendorIndex++;
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeComparisonConfirmModal();
                closeDeleteVendorModal();
            }
        });
    </script>
    @endpush