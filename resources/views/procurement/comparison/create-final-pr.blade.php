{{-- resources/views/procurement/comparisons/final-pr/create.blade.php --}}
@extends('layouts.app')

@section('title', 'Create Final PR')
@section('page-title', 'Create Final Purchase Request')

@section('content')
@php
    if (! function_exists('pr_form_nl2p')) {
        function pr_form_nl2p(?string $str): string {
            $cleaned = preg_replace("/[\r\n]{3,}/", "\n\n", trim($str ?? ''));
            return nl2br(e($cleaned));
        }
    }

    if (! function_exists('pr_form_checkbox')) {
        function pr_form_checkbox(bool $checked): string {
            return $checked ? '&#9745;' : '&#9744;';
        }
    }

    if (! function_exists('pr_form_detail_text')) {
        function pr_form_detail_text(?array $it): string {
            if (!$it) return '';

            $name = trim((string) ($it['item'] ?? $it['item_name'] ?? ''));
            $d    = [];

            if (!empty($it['brand']) && trim($it['brand']) !== '-')       $d[] = 'Brand: ' . trim($it['brand']);
            if (!empty($it['type']) && trim($it['type']) !== '-')         $d[] = 'Type: ' . trim($it['type']);
            if (!empty($it['model']) && trim($it['model']) !== '-')       $d[] = 'Model: ' . trim($it['model']);
            if (!empty($it['capacity']) && trim($it['capacity']) !== '-') $d[] = 'Capacity: ' . trim($it['capacity']);

            if (!empty($it['specs'])) {
                foreach (preg_split('/\r\n|\r|\n/', (string) $it['specs']) as $line) {
                    $line = trim($line);
                    if ($line !== '' && $line !== '-') {
                        $d[] = $line;
                    }
                }
            }

            if (!empty($it['requirement']) && trim($it['requirement']) !== '-') {
                $d[] = 'Reason: ' . trim((string) $it['requirement']);
            }

            return $name . (count($d) ? ' (' . implode(', ', $d) . ')' : '');
        }
    }

    $winner  = $procurement->winnerVendor;
    $isAdmin = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']) ?? false;

    $hasWinner       = !is_null($winner);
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

    /* ═══════════════════════════════════════════════════════════════════════
     * DETEKSI PR CONSUMABLE (diperbaiki agar PR Consolidation terdeteksi)
     * ═══════════════════════════════════════════════════════════════════════ */
    $procurement->loadMissing('items');

    $isConsumablePr = (bool) (
        ($isConsumablePr ?? false)
        || !empty($procurement->is_consumable)
        || !empty($procurement->consumable_request_id)
        || (($procurement->source ?? '') === 'consumable')
        || (isset($procurement->items) && $procurement->items->contains(fn ($it) => !empty($it->consumable_request_item_id)))
        || str_contains(strtoupper((string) ($procurement->no ?? '')), 'CONS')
        || str_contains(strtoupper((string) ($procurement->description ?? '')), 'CONSUMABLE')
        || in_array(strtolower(trim((string) ($procurement->procurement_method ?? ''))), ['consumable', 'consumables'], true)
    );

    /* ═══════════════════════════════════════════════════════════════════════
     * DAILY INVENTORY RECAP (default ikut departemen pemohon, admin bisa override)
     * ═══════════════════════════════════════════════════════════════════════ */
    $dailyTypeMap = $dailyTypeMap ?? [
        'office'   => 'Office',
        'exim'     => 'Exim',
        'domestic' => 'Domestic',
    ];

    $reqDivision = strtolower(trim((string) (
        $procurement->division
        ?: ($procurement->department->name ?? '')
    )));

    $defaultDailyType = 'office';
    if (str_contains($reqDivision, 'exim')) {
        $defaultDailyType = 'exim';
    } elseif (str_contains($reqDivision, 'domestic')) {
        $defaultDailyType = 'domestic';
    }

    $selectedDailyType = old(
        'daily_type',
        $existingFinal?->daily_type ?? $defaultDailyType
    );
    if (!in_array($selectedDailyType, array_keys($dailyTypeMap), true)) {
        $selectedDailyType = $defaultDailyType;
    }

    if (!isset($dailyRecap) || !is_array($dailyRecap)) {
        $dailyRecap = [
            'type'  => $selectedDailyType,
            'label' => $dailyTypeMap[$selectedDailyType] ?? 'Office',
            'date'  => now()->format('d F Y'),
            'items' => [],
        ];
    }
    /* ═══════════════════════════════════════════════════════════════════════ */

    // Ambil semua kandidat vendor untuk blok "Candidates of suppliers" di Halaman 2 (Final PR)
    $rawCandidateVendors = $vendors ?? $comparisonVendors ?? null;
    if (is_null($rawCandidateVendors)) {
        foreach (['vendors', 'comparisonVendors', 'comparisons'] as $relName) {
            try {
                if (isset($procurement->{$relName}) && $procurement->{$relName} instanceof \Illuminate\Support\Collection) {
                    $rawCandidateVendors = $procurement->{$relName};
                    break;
                } elseif (method_exists($procurement, $relName)) {
                    $loaded = $procurement->{$relName}()->get();
                    if ($loaded->isNotEmpty()) {
                        $rawCandidateVendors = $loaded;
                        break;
                    }
                }
            } catch (\Throwable $e) {}
        }
    }

       // Keterangan biaya per vendor (sama dengan print-final)
    $vendorHay = function ($v): string {
        $g = fn ($k) => is_array($v) ? ($v[$k] ?? '') : ($v->{$k} ?? '');
        return strtolower(trim(((string) ($g('company_name') ?: $g('vendor_name'))) . ' ' . (string) $g('marketplace')));
    };
    $isFeeMarketplace = fn ($v) => (bool) preg_match('/shopee|tokopedia/', $vendorHay($v));
    $feeNoteFor = function ($v) use ($vendorHay, $isFeeMarketplace): string {
        if ($isFeeMarketplace($v)) return 'Include Delivery & Admin Fee';
        if (str_contains($vendorHay($v), 'monotaro')) return 'Include Delivery and PPN';
        $g = fn ($k) => is_array($v) ? ($v[$k] ?? '') : ($v->{$k} ?? '');
        $note = trim((string) $g('tax_note'));
        if ($note !== '') return $note;
        return ((float) $g('tax_ppn')) > 0 ? 'Include Delivery and PPN' : 'Exclude Tax';
    };

    $candidateVendors = collect($rawCandidateVendors ?? [])->map(function ($v) use ($feeNoteFor) {
        $name = trim((string) (
            (is_array($v) ? ($v['company_name'] ?? $v['vendor_name'] ?? '') : ($v->company_name ?? $v->vendor_name ?? ''))
        ));
        $total = (float) (is_array($v) ? ($v['total_price'] ?? 0) : ($v->total_price ?? 0));
        return [
            'name'        => $name,
            'total_price' => $total,
            'tax_label'   => $feeNoteFor($v),
        ];
    })->filter(fn ($v) => $v['name'] !== '' || $v['total_price'] > 0)->values();

    if ($candidateVendors->isEmpty() && $winner) {
        $wName = trim((string) (($winner->company_name ?? '') ?: ($winner->vendor_name ?? '')));
        $candidateVendors = collect([[
            'name'        => $wName,
            'total_price' => (float) ($winner->total_price ?? 0),
            'tax_label'   => $feeNoteFor($winner),
        ]]);
    }

    $candidateVendorChunks = $candidateVendors->chunk(3);
    if ($candidateVendorChunks->isEmpty()) {
        $candidateVendorChunks = collect([collect()]);
    }

    $winnerDisplayName = $winner
        ? (trim((string) (($winner->company_name ?? '') ?: ($winner->vendor_name ?? ''))) ?: '-')
        : '-';
    $winnerTotalPrice = (float) ($winner?->total_price ?? 0);
    $winnerTaxLabel   = $winner ? $feeNoteFor($winner) : '';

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
            str_contains($p, 'ceo') || str_contains($p, 'president director') => 'ceo_name',
            default                                                    => null,
        };
    };

    $masterSignatureList = collect($rawMaster ?? [])->map(function ($row, $idx) use ($mapPositionToField) {
        if (is_object($row)) {
            $id        = $row->id ?? ($idx + 1);
            $name      = trim((string) ($row->name ?? $row->nama ?? $row->signer_name ?? ''));
            $position  = trim((string) ($row->position ?? $row->jabatan ?? $row->role ?? $row->title ?? ''));
            $formPos   = trim((string) ($row->form_position ?? $row->posisi_form ?? $row->section ?? ''));
            $sortOrder = (int) ($row->sort_order ?? $row->order ?? ($idx + 1));
            $active    = $row->is_active ?? $row->aktif ?? true;
        } elseif (is_array($row)) {
            $id        = $row['id'] ?? ($idx + 1);
            $name      = trim((string) ($row['name'] ?? $row['nama'] ?? $row['signer_name'] ?? ''));
            $position  = trim((string) ($row['position'] ?? $row['jabatan'] ?? $row['role'] ?? $row['title'] ?? ''));
            $formPos   = trim((string) ($row['form_position'] ?? $row['posisi_form'] ?? $row['section'] ?? ''));
            $sortOrder = (int) ($row['sort_order'] ?? $row['order'] ?? ($idx + 1));
            $active    = $row['is_active'] ?? $row['aktif'] ?? true;
        } else {
            $id        = $idx + 1;
            $name      = trim((string) $row);
            $position  = '';
            $formPos   = '';
            $sortOrder = $idx + 1;
            $active    = true;
        }

        if (!$active || ($name === '' && $position === '')) {
            return null;
        }

        return [
            'id'         => $id,
            'key'        => 'sig_' . $id,
            'name'       => $name,
            'position'   => $position,
            'form_pos'   => $formPos,
            'sort_order' => $sortOrder,
            'name_field' => $mapPositionToField($position),
        ];
    })->filter()->sortBy([
        ['sort_order', 'asc'],
        ['name', 'asc'],
    ])->values();

    // 2. Pulihkan signer yang dicentang
    $oldEnabledKeys = old('enabled_signers');
    if (is_array($oldEnabledKeys)) {
        $enabledSignerKeys = $oldEnabledKeys;
    } else {
        $savedCustomSigs = [];
        foreach (['custom_signatures_json', 'custom_signatures', 'signatures', 'signers'] as $sigProp) {
            $rawSig = $existingFinal?->{$sigProp} ?? null;
            if (is_string($rawSig) && trim($rawSig) !== '') {
                $decoded = json_decode($rawSig, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $savedCustomSigs = $decoded;
                    break;
                }
            } elseif ((is_array($rawSig) || $rawSig instanceof \Illuminate\Support\Collection) && count($rawSig) > 0) {
                $savedCustomSigs = collect($rawSig)->toArray();
                break;
            }
        }

        $savedKeys = collect($savedCustomSigs)->map(function ($s) {
            $s = is_array($s) ? $s : (array) $s;
            if (isset($s['enabled']) && !$s['enabled']) return '';
            return (string) ($s['key'] ?? (isset($s['id']) ? 'sig_' . $s['id'] : ''));
        })->filter()->values()->all();

        $savedPairs = collect($savedCustomSigs)->map(function ($s) {
            $s = is_array($s) ? $s : (array) $s;
            if (isset($s['enabled']) && !$s['enabled']) return '';
            $n = strtolower(trim((string) ($s['name'] ?? '')));
            $r = strtolower(trim((string) ($s['role'] ?? $s['position'] ?? '')));
            return $n !== '' ? ($n . '|' . $r) : '';
        })->filter()->values()->all();

        $savedNames = collect($savedCustomSigs)->map(function ($s) {
            $s = is_array($s) ? $s : (array) $s;
            if (isset($s['enabled']) && !$s['enabled']) return '';
            return strtolower(trim((string) ($s['name'] ?? '')));
        })->filter()->values()->all();

        if (!empty($savedKeys) || !empty($savedNames)) {
            $enabledSignerKeys = $masterSignatureList->filter(function ($item) use ($savedKeys, $savedPairs, $savedNames) {
                $pair = strtolower(trim($item['name']) . '|' . trim($item['position']));
                return in_array($item['key'], $savedKeys, true)
                    || in_array($pair, $savedPairs, true)
                    || in_array(strtolower(trim($item['name'])), $savedNames, true);
            })->pluck('key')->values()->all();
        } elseif ($existingFinal) {
            $fieldAliases = [
                'ops_mgr_name'        => ['ops_mgr_name', 'ops_manager_name'],
                'fem_mgr_name'        => ['fem_mgr_name', 'fem_manager_name'],
                'coo_name'            => ['coo_name'],
                'accounting_mgr_name' => ['accounting_mgr_name'],
                'cfo_name'            => ['cfo_name'],
                'ceo_name'            => ['ceo_name'],
            ];

            $enabledSignerKeys = $masterSignatureList->filter(function ($item) use ($existingFinal, $fieldAliases) {
                $field = $item['name_field'];
                if (!$field) return false;
                foreach ($fieldAliases[$field] ?? [$field] as $col) {
                    $savedName = trim((string) ($existingFinal->{$col} ?? ''));
                    if ($savedName !== '' && strcasecmp($savedName, $item['name']) === 0) {
                        return true;
                    }
                }
                return false;
            })->pluck('key')->values()->all();
        } else {
            $enabledSignerKeys = [];
        }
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

        $cleanLabel = str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', (string) ($att->original_name ?? $att->file_name ?? basename($rawPath ?: 'Lampiran')));

        return [
            'id'    => $att->id ?? null,
            'type'  => strtoupper((string) ($att->attachment_type ?? $att->type ?? 'lampiran')),
            'label' => $cleanLabel,
            'url'   => $url,
        ];
    })->values();

    /* ═══ DATA TEMPLATE SURAT RESMI (PR 1) ═══ */
    $orderType = [
        'new_order'    => (bool) $procurement->is_new_order,
        'repeat_order' => (bool) $procurement->is_repeat_order,
        'goods'        => (bool) $procurement->is_goods,
        'services'     => (bool) $procurement->is_services,
    ];

    $orderTypeCells = [
        ['key' => 'new_order',    'label' => 'New Order',    'width' => '19%'],
        ['key' => 'repeat_order', 'label' => 'Repeat Order', 'width' => '20%'],
        ['key' => 'goods',        'label' => 'Goods',        'width' => '17%'],
        ['key' => 'services',     'label' => 'Services',     'width' => '20%'],
    ];

    $basicInfoPr1 = [
        ['label' => 'DATE',         'value' => optional($procurement->date ?? $procurement->created_at)->format('d F Y') ?? ''],
        ['label' => 'REQUEST BY',   'value' => $procurement->request_by ?? ''],
        ['label' => 'DIVISION',     'value' => $procurement->division ?? ''],
        ['label' => 'PREPARED BY',  'value' => $procurement->prepared_by ?? ''],
        ['label' => 'DESCRIPTIONS', 'value' => $procurement->description ?? ''],
    ];

    $textSections = [
        [
            'label' => 'Background',
            'hint'  => '(Why you would like to purchase?)',
            'value' => $procurement->background ?? '',
        ],
        [
            'label' => 'Purpose',
            'hint'  => '(What is the effect to purchase it? What is if not purchase it?)',
            'value' => $procurement->purpose ?? '',
        ],
        [
            'label' => 'Required spec',
            'hint'  => '(Detail and reason of it)',
            'value' => $procurement->required_spec ?? '',
        ],
    ];

    $rawItems = [];
    if ($procurement->items && $procurement->items->isNotEmpty()) {
        foreach ($procurement->items as $item) {
            $itemName = trim((string) ($item->item_name ?? ''));
            if (!empty($item->unit)) {
                $itemName .= ' (' . trim($item->unit) . ')';
            }

            $specsText = trim((string) ($item->specs ?? ''));
            if ($specsText === '' && !empty($item->item_details)) {
                $specsText = trim((string) $item->item_details);
            }

            $rawItems[] = [
                'item'        => $itemName ?: '-',
                'item_name'   => $itemName ?: '-',
                'brand'       => $item->brand ?? '',
                'type'        => $item->type ?? '',
                'model'       => $item->model ?? '',
                'capacity'    => $item->capacity ?? '',
                'specs'       => $specsText,
                'requirement' => $item->item_requirement_note ?? $item->requirement ?? $item->reason ?? $item->requirement_note ?? '',
                'quantity'    => $item->quantity ?? 0,
            ];
        }
    } elseif (!empty($procurement->item_name)) {
        $rawItems[] = [
            'item'        => $procurement->item_name,
            'item_name'   => $procurement->item_name,
            'brand'       => $procurement->brand ?? '',
            'type'        => $procurement->type ?? '',
            'model'       => $procurement->model ?? '',
            'capacity'    => $procurement->capacity ?? '',
            'specs'       => $procurement->specs ?? '',
            'requirement' => $procurement->item_requirement_note ?? $procurement->requirement ?? '',
            'quantity'    => $procurement->quantity ?? 0,
        ];
    }

    $itemCount  = count($rawItems);
    $rowCount   = max((int) ceil($itemCount / 2), 4);
    $leftItems  = array_slice($rawItems, 0, $rowCount);
    $rightItems = array_slice($rawItems, $rowCount);

    $resolvedPr1Sigs = method_exists($procurement, 'resolvedSignatures')
        ? $procurement->resolvedSignatures()
        : ($procurement->custom_signatures ?? [
            ['role' => 'PIC',         'name' => $procurement->pic_name ?? ''],
            ['role' => 'Ops Manager', 'name' => $procurement->ops_manager_name ?? ''],
            ['role' => 'FEM Manager', 'name' => $procurement->fem_manager_name ?? ''],
            ['role' => 'COO',         'name' => $procurement->coo_name ?? ''],
        ]);

    $pr1Signatures = array_values(array_filter(is_array($resolvedPr1Sigs) ? $resolvedPr1Sigs : [], function ($sig) {
        return is_array($sig) && !empty(trim((string) ($sig['name'] ?? '')));
    }));
    $pr1SigCount = count($pr1Signatures);
    $pr1SigWidth = $pr1SigCount > 0 ? (100 / $pr1SigCount) : 100;

    $initialNoUpper = strtoupper(trim((string) $defaultFinalNumber));
    $initialIsDraft = $initialNoUpper === '' || str_starts_with($initialNoUpper, 'DRAFT-');
@endphp

<style>
    .pr-doc-sheet {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 11px;
        color: #000;
        background: #fff;
        position: relative;
        min-width: 720px;
        max-width: 794px;
    }
    .pr-watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-38deg);
        font-size: 120px;
        font-weight: 900;
        color: rgba(200, 200, 200, 0.32);
        z-index: 10;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        font-family: sans-serif;
        letter-spacing: 6px;
    }
    .pr-doc-sheet table { width: 100%; border-collapse: collapse; }
    .pr-main-table { table-layout: fixed; border: 1.5px solid #000; }
    .pr-main-table td,
    .pr-main-table th {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
        color: #000;
    }
    .pr-title-cell { text-align: center; padding: 6px 0 4px 0 !important; }
    .pr-bold-underline-title {
        font-size: 22px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 1px;
        line-height: 1.1;
    }
    .pr-no-cell { text-align: center; padding: 4px 0 !important; font-size: 11px; }
    .pr-label-col { width: 24%; font-weight: bold; font-size: 10px; }
    .pr-section-label { font-weight: normal; width: 24%; font-size: 10px; }
    .pr-section-hint { text-align: center; font-style: italic; font-size: 9px; }
    .pr-section-body {
        height: 64px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .pr-item-cell {
        vertical-align: middle !important;
        padding: 4px 6px !important;
        font-size: 10px;
        line-height: 1.3;
        height: 22px;
    }
    .pr-target-body {
        height: 44px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .pr-qty { text-align: center; vertical-align: middle !important; font-size: 10.5px; }
    .pr-chk { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; margin-right: 2px; }
    .pr-sign-table { width: 100%; margin-top: 12px; border-collapse: collapse; border: none !important; page-break-inside: avoid; }
    .pr-sign-table td { border: none !important; vertical-align: top; padding: 0; }
    .pr-sig-box { border: 1px solid #000; background-color: #fff; }
    .pr-sig-space { height: 54px; text-align: center; vertical-align: top; font-size: 9.5px; padding-top: 5px; }
    .pr-sig-label { border-top: 1px solid #000; text-align: center; font-size: 9.5px; font-weight: bold; padding: 4px 0; background-color: #fff; }

    /* ═══ HALAMAN 2: FINAL PR (FORMAT EXCEL) ═══ */
    .fpr-sheet {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 10.5px;
        color: #000;
        background: #fff;
        position: relative;
        min-width: 720px;
        max-width: 794px;
    }
    .fpr-sheet table { width: 100%; border-collapse: collapse; }
    .fpr-main-table { table-layout: fixed; border: 1.5px solid #000; }
    .fpr-main-table td {
        border: 1px solid #000;
        padding: 4px 7px;
        vertical-align: middle;
        word-wrap: break-word;
        color: #000;
    }
    .fpr-title-cell { text-align: center; padding: 6px 0 4px 0 !important; }
    .fpr-bold-underline-title {
        font-size: 19px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 2px;
        line-height: 1.15;
    }
    .fpr-no-cell { text-align: center; padding: 4px 0 !important; font-size: 11px; }
    .fpr-label-col { font-weight: bold; font-size: 10px; }
    .fpr-center { text-align: center; }
    .fpr-bold { font-weight: bold; }
    .fpr-hdr { text-align: center; font-weight: bold; font-size: 10.5px; }
    .fpr-sub { font-weight: bold; font-size: 10.5px; }
    .fpr-note { color: #c0392b !important; font-size: 9.2px; line-height: 1.4; }
    .fpr-chk { font-size: 15px; line-height: 1; }
    .fpr-cand-total { height: 42px; }

    .fpr-decision-wrap { width: 100%; margin-top: 8px; }
    .fpr-decision-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .fpr-decision-grid > tbody > tr > td { border: none; vertical-align: top; padding: 0; }
    .fpr-decision-left { width: 74%; padding-right: 10px !important; }
    .fpr-decision-right { width: 26%; }

    .fpr-box-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        border: 1.5px solid #000;
    }
    .fpr-box-table th,
    .fpr-box-table td {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
        font-size: 10px;
        color: #000;
    }
    .fpr-reason-body {
        height: 88px;
        text-align: center;
        vertical-align: middle !important;
        line-height: 1.35;
        padding: 6px 10px !important;
    }
    .fpr-approved-space {
        height: 44px;
        text-align: center;
        vertical-align: top !important;
        padding-top: 4px !important;
        font-size: 9.5px;
        line-height: 1.25;
    }
    .fpr-approved-role {
        text-align: center;
        font-size: 9.5px;
        font-weight: bold;
        padding: 2px 4px !important;
    }
    .fpr-final-wrap { width: 100%; margin-top: 8px; }

    .fpr-bottom-sigs {
        width: 100%;
        margin-top: 12px;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .fpr-bottom-sigs td.sig-slot {
        width: 33.3333%;
        border: none;
        vertical-align: top;
        padding: 0 8px;
    }
    .fpr-bottom-sigs td.sig-slot:first-child { padding-left: 0; }
    .fpr-bottom-sigs td.sig-slot:last-child { padding-right: 0; }
    .fpr-sig-card {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        border: 1.2px solid #000;
    }
    .fpr-sig-card td.sig-card-space {
        height: 50px;
        text-align: center;
        vertical-align: top;
        padding: 5px 4px 2px 4px;
        font-size: 10px;
        line-height: 1.25;
        border-bottom: 1px solid #000;
    }
    .fpr-sig-card td.sig-card-role {
        text-align: center;
        padding: 3px 4px;
        font-weight: bold;
        font-size: 10px;
    }

    @page {
        size: A4 portrait;
        margin: 8mm;
    }

    @media print {
        html, body {
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
            height: auto !important;
            overflow: visible !important;
        }

        .no-print,
        #printPreviewModal .no-print {
            display: none !important;
        }

        body > *:not(#printLetterPackage) {
            display: none !important;
        }

        #printLetterPackage {
            display: block !important;
            position: static !important;
            width: 100% !important;
            max-width: none !important;
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #ffffff !important;
            color: #000000 !important;
        }

        .print-sheet {
            display: block !important;
            width: 100% !important;
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .print-sheet + .print-sheet {
            break-before: page;
            page-break-before: always;
        }

        .pr-doc-sheet,
        .fpr-sheet {
            min-width: 0 !important;
            max-width: none !important;
            width: 100% !important;
            font-size: 9.5px !important;
        }

        .pr-section-body {
            height: 44px !important;
            padding: 4px 6px !important;
        }

        .pr-target-body {
            height: 32px !important;
            padding: 4px 6px !important;
        }

        .pr-sig-space {
            height: 38px !important;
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
    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/60 px-5 py-4">
            <p class="text-sm font-medium text-emerald-800 dark:text-emerald-300">{{ session('success') }}</p>
        </div>
    @endif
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
                        <p class="text-xs text-gray-500 dark:text-gray-400">Upload atau paste (Ctrl + V) screenshot nota/checkout &amp; halaman barang (total akhir tanpa biaya proteksi)</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/30 px-3 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                    AI Gemini Vision · Total Checkout Akhir
                </span>
            </header>

            <form id="aiScanForm" method="POST" enctype="multipart/form-data" class="p-6 space-y-5">
                @csrf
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
                            <select id="screenshotType" name="default_type" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                                <option value="">Auto Detect (Nota / Barang)</option>
                                <option value="invoice">Nota / Checkout</option>
                                <option value="product">Halaman Barang</option>
                            </select>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-3 leading-relaxed">
                            AI otomatis menghitung total pembayaran akhir (barang + ongkir + biaya layanan - diskon) tanpa memasukkan biaya proteksi/asuransi, lalu memilih total termurah sebagai pemenang.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan', $procurement) }}', 'shopee')"
                            class="w-full rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Shopee
                    </button>
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan.monotaro', $procurement) }}', 'monotaro')"
                            class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Monotaro
                    </button>
                    <button type="button" onclick="triggerAiScan(this, '{{ route('procurement.comparisons.scan.others', $procurement) }}', 'tokopedia')"
                            class="w-full rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-semibold py-2.5 px-4 shadow-sm transition disabled:opacity-60">
                        Scan Tokopedia
                    </button>
                </div>
            </form>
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
                <p class="text-xs text-gray-500 dark:text-gray-400">Data dari PR Awal &amp; vendor pemenang (perbandingan total akhir)</p>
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
                    <dt class="text-gray-500 dark:text-gray-400">Total Item</dt>
                    <dd class="text-gray-700 dark:text-gray-300 font-medium">{{ $itemsToShow->count() }} item</dd>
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

                {{-- ═══════════════════════════════════════════════════════════════════
                     DAILY INVENTORY RECAP — Admin boleh pilih sumber daily sebelum print
                     ═══════════════════════════════════════════════════════════════════ --}}
                @if($isAdmin)
                    <div class="rounded-xl border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50/50 dark:bg-indigo-900/20 p-4">
                        <label for="daily_type" class="block text-xs font-semibold text-indigo-900 dark:text-indigo-200 mb-1.5">
                            Lampirkan Daily Inventory Recap dari
                        </label>
                        <select name="daily_type" id="daily_type"
                                onchange="refreshDailyRecap(this.value)"
                                class="w-full sm:w-80 rounded-lg border-indigo-300 dark:border-indigo-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach($dailyTypeMap as $key => $label)
                                <option value="{{ $key }}" @selected($selectedDailyType === $key)>
                                    {{ $label }} @if($key === $defaultDailyType) (Default Dept: {{ $procurement->division ?? '-' }}) @endif
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-indigo-700/80 dark:text-indigo-300/80 mt-1.5">
                            Default mengikuti departemen pemohon: <strong>{{ $procurement->division ?? '-' }}</strong>.
                            Admin dapat mengganti sumber daily (Office / Exim / Domestic) sebelum print.
                        </p>
                    </div>
                @endif

                {{-- DROPDOWN MASTER DATA SIGNATURE (OPSIONAL, KOTAK DEFAULT TETAP TAMPIL) --}}
                <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">
                                Penandatangan (Opsional — Kotak Default Tetap Tampil)
                            </h3>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                {{ $isConsumablePr
                                    ? 'PR Consumable: kanan 3 (Ops. MGR, COO, HRGA), bawah 3 (Accounting MGR, CFO, CEO).'
                                    : 'PR Manual: default kanan 2 (Ops. MGR, COO), bawah 3 (Accounting MGR, CFO, CEO) — otomatis bertambah jika dipilih.' }}
                            </p>
                        </div>

                        <div class="relative" id="masterSignerPickerWrapper">
                            <button type="button"
                                    onclick="toggleMasterSignerPicker()"
                                    class="inline-flex items-center gap-2 rounded-lg border border-teal-500/60 bg-teal-50 dark:bg-teal-900/30 px-3.5 py-2 text-xs font-semibold text-teal-700 dark:text-teal-300 hover:bg-teal-100 dark:hover:bg-teal-900/50 transition">
                                <span>Pilih Nama Signer</span>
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
                                        <button type="button" onclick="setAllSigners(false)" class="text-gray-500 hover:text-rose-600 font-medium hover:underline">Kosongkan Nama</button>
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
                                            @if($sig['form_pos'] !== '')
                                                <span class="shrink-0 rounded bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 text-[10px] font-medium text-gray-600 dark:text-gray-300">
                                                    {{ $sig['form_pos'] }}
                                                </span>
                                            @endif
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
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $itemsToShow->count() }} item(s) — otomatis dari vendor pemenang (tidak termasuk biaya proteksi)</p>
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
                        <p class="text-xs text-gray-500 dark:text-gray-400">Halaman 1 (PR 1) · Halaman 2 (Final PR) · Halaman 3 (Daily Recap) · Halaman 4+ (Lampiran)</p>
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

            <div id="printLetterPackage" class="p-6 overflow-y-auto space-y-8 bg-gray-100/70 dark:bg-gray-950/50 text-black">
                {{-- HALAMAN 1: PR 1 --}}
                <div class="print-sheet overflow-x-auto rounded-xl border border-gray-300 bg-white p-6 shadow-sm">
                    <div class="pr-doc-sheet mx-auto relative">
                        <div class="print-draft-watermark pr-watermark hidden">DRAFT</div>

                        <table class="pr-main-table">
                            <tr>
                                <td colspan="5" class="pr-title-cell">
                                    <span class="pr-bold-underline-title">Procurement Request Form</span>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="5" class="pr-no-cell">
                                    <strong>No.</strong>
                                    &nbsp;&nbsp;&nbsp;&nbsp;
                                    <strong>{{ $procurement->no }}</strong>
                                </td>
                            </tr>

                            @foreach($basicInfoPr1 as $row)
                                <tr>
                                    <td class="pr-label-col">{{ $row['label'] }}</td>
                                    <td colspan="4">{{ $row['value'] }}</td>
                                </tr>
                            @endforeach

                            <tr>
                                <td class="pr-label-col">ORDER TYPE</td>
                                @foreach($orderTypeCells as $cell)
                                    <td style="width: {{ $cell['width'] }};">
                                        <span class="pr-chk">{!! pr_form_checkbox($orderType[$cell['key']] ?? false) !!}</span>
                                        {{ $cell['label'] }}
                                    </td>
                                @endforeach
                            </tr>

                            @foreach($textSections as $section)
                                <tr>
                                    <td class="pr-section-label">{{ $section['label'] }}</td>
                                    <td colspan="4" class="pr-section-hint">{{ $section['hint'] }}</td>
                                </tr>
                                <tr>
                                    @if($section['label'] === 'Required spec' && $itemCount > 1)
                                        <td colspan="5" style="padding: 0; border: 1px solid #000;">
                                            <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                                                <colgroup>
                                                    <col style="width: 5%;">
                                                    <col style="width: 45%;">
                                                    <col style="width: 5%;">
                                                    <col style="width: 45%;">
                                                </colgroup>
                                                <tr>
                                                    <th style="text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                                    <th style="text-align: left; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail &amp; Reason</th>
                                                    <th style="text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                                    <th style="text-align: left; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail &amp; Reason</th>
                                                </tr>
                                                @for($i = 0; $i < $rowCount; $i++)
                                                    @php
                                                        $left         = $leftItems[$i] ?? null;
                                                        $right        = $rightItems[$i] ?? null;
                                                        $leftDetails  = pr_form_detail_text($left);
                                                        $rightDetails = pr_form_detail_text($right);
                                                        $rowBorder    = $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '';
                                                    @endphp
                                                    <tr>
                                                        <td style="text-align: center; vertical-align: top; border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 2px; font-size: 10px;">{{ $left ? $i + 1 : '' }}</td>
                                                        <td style="border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 6px; font-size: 10px; line-height: 1.25; vertical-align: top;">{{ $leftDetails }}</td>
                                                        <td style="text-align: center; vertical-align: top; border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 2px; font-size: 10px;">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                                        <td style="{{ $rowBorder }} padding: 4px 6px; font-size: 10px; line-height: 1.25; vertical-align: top;">{{ $rightDetails }}</td>
                                                    </tr>
                                                @endfor
                                            </table>
                                        </td>
                                    @else
                                        <td colspan="5" class="pr-section-body">{!! pr_form_nl2p($section['value']) !!}</td>
                                    @endif
                                </tr>
                            @endforeach

                            <tr>
                                <td colspan="5" style="padding: 0; border: 1px solid #000;">
                                    <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                                        <colgroup>
                                            <col style="width: 5%;">
                                            <col style="width: 35%;">
                                            <col style="width: 10%;">
                                            <col style="width: 5%;">
                                            <col style="width: 35%;">
                                            <col style="width: 10%;">
                                        </colgroup>
                                        <tr>
                                            <td colspan="6" style="text-align: center; font-style: italic; font-size: 9px; border: none; border-bottom: 1px solid #000; padding: 3px 6px;">
                                                (Is it match to our requirement?)
                                            </td>
                                        </tr>
                                        <tr>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                                        </tr>
                                        @for($i = 0; $i < $rowCount; $i++)
                                            @php
                                                $left         = $leftItems[$i] ?? null;
                                                $right        = $rightItems[$i] ?? null;
                                                $isLastRow    = ($i === $rowCount - 1);
                                                $bottomBorder = $isLastRow ? 'border-bottom: none;' : 'border-bottom: 1px solid #000;';
                                                $leftText     = $left ? ($left['item'] ?? $left['item_name'] ?? '') : '';
                                                $rightText    = $right ? ($right['item'] ?? $right['item_name'] ?? '') : '';
                                            @endphp
                                            <tr>
                                                <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">{{ $left ? $i + 1 : '' }}</td>
                                                <td class="pr-item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">{{ $leftText }}</td>
                                                <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">{{ $left !== null ? (int) ($left['quantity'] ?? 0) : '' }}</td>
                                                <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                                <td class="pr-item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">{{ $rightText }}</td>
                                                <td class="pr-qty" style="border: none; padding: 4px 2px; {{ $bottomBorder }}">{{ $right !== null ? (int) ($right['quantity'] ?? 0) : '' }}</td>
                                            </tr>
                                        @endfor
                                    </table>
                                </td>
                            </tr>

                            <tr>
                                <td class="pr-section-label">Target to purchase</td>
                                <td colspan="4" class="pr-section-hint">(Consider the install schedule)</td>
                            </tr>
                            <tr>
                                <td colspan="5" class="pr-target-body">{!! pr_form_nl2p($procurement->target_purchase ?? '') !!}</td>
                            </tr>
                        </table>

                        @if($pr1SigCount > 0)
                            <table class="pr-sign-table" style="table-layout: fixed; width: 100%;">
                                <tr>
                                    @foreach ($pr1Signatures as $sign)
                                        <td style="width: {{ $pr1SigWidth }}%; padding: 0 6px;">
                                            <div class="pr-sig-box">
                                                <div class="pr-sig-space">
                                                    <div>{{ $sign['name'] }}</div>
                                                </div>
                                                <div class="pr-sig-label">{{ $sign['role'] }}</div>
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        @endif
                    </div>
                </div>

                {{-- HALAMAN 2: FINAL PR --}}
                <div class="print-sheet overflow-x-auto rounded-xl border border-gray-300 bg-white p-6 shadow-sm">
                    <div class="fpr-sheet mx-auto relative">
                        <div class="print-draft-watermark pr-watermark hidden">DRAFT</div>

                        <table class="fpr-main-table">
                            <colgroup>
                                @for($i = 0; $i < 12; $i++)
                                    <col style="width: 8.3333%;">
                                @endfor
                            </colgroup>

                            <tr>
                                <td colspan="12" class="fpr-title-cell">
                                    <span class="fpr-bold-underline-title">Procurement Request form</span>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="12" class="fpr-no-cell">
                                    <strong>No.</strong>
                                    &nbsp;&nbsp;&nbsp;&nbsp;
                                    <strong id="printFinalNumber">-</strong>
                                </td>
                            </tr>

                            <tr>
                                <td colspan="2" class="fpr-label-col">DATE</td>
                                <td colspan="4" id="printDate">-</td>
                                <td colspan="2" rowspan="3" class="fpr-center">Budget<br>Issue</td>
                                <td colspan="2" class="fpr-center">Budgeted</td>
                                <td colspan="2" class="fpr-center">Non<br>Budgeted</td>
                            </tr>
                            <tr>
                                <td colspan="2" class="fpr-label-col">REQUEST BY</td>
                                <td colspan="4" id="printRequestBy">-</td>
                                <td colspan="2" rowspan="2" class="fpr-center">
                                    <span class="fpr-chk" id="printChkBudgeted">&#9744;</span>
                                </td>
                                <td colspan="2" rowspan="2" class="fpr-center">
                                    <span class="fpr-chk" id="printChkNonBudgeted">&#9744;</span>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" class="fpr-label-col">DIVISION</td>
                                <td colspan="4" id="printDivision">-</td>
                            </tr>
                            <tr>
                                <td colspan="2" class="fpr-label-col">PREPARED BY</td>
                                <td colspan="10" id="printPreparedBy">-</td>
                            </tr>
                            <tr>
                                <td colspan="2" class="fpr-label-col">DESCRIPTIONS</td>
                                <td colspan="10" id="printDescription">-</td>
                            </tr>

                            <tr><td colspan="12" class="fpr-sub">&bull; Candidates of suppliers</td></tr>

                            @foreach($candidateVendorChunks as $chunk)
                                @php $cells = $chunk->values()->all(); @endphp
                                <tr>
                                    @for($i = 0; $i < 3; $i++)
                                        <td colspan="4" class="fpr-center">Company name</td>
                                    @endfor
                                </tr>
                                <tr>
                                    @for($i = 0; $i < 3; $i++)
                                        @php $v = $cells[$i] ?? null; @endphp
                                        <td colspan="4" class="fpr-center fpr-bold">{{ $v ? $v['name'] : '' }}</td>
                                    @endfor
                                </tr>
                                <tr>
                                    @for($i = 0; $i < 3; $i++)
                                        <td colspan="4" class="fpr-center">TOTAL price</td>
                                    @endfor
                                </tr>
                                <tr>
                                    @for($i = 0; $i < 3; $i++)
                                        @php $v = $cells[$i] ?? null; @endphp
                                        <td colspan="4" class="fpr-center fpr-cand-total">
                                            @if($v)
                                                <strong>Total : {{ number_format((float) $v['total_price'], 0, ',', '.') }}</strong><br>
                                                <strong>{{ $v['tax_label'] }}</strong>
                                            @endif
                                        </td>
                                    @endfor
                                </tr>
                            @endforeach

                            <tr>
                                <td colspan="12" class="fpr-note">
                                    &#8251; The contents of quotation should be attached (At least 3 or more)<br>
                                    &#8251; If the supplier recommend similar products instead of our request, please indicate the reason
                                </td>
                            </tr>
                        </table>

                        <div class="fpr-decision-wrap">
                            <table class="fpr-decision-grid">
                                <tr>
                                    <td id="printDecisionMainCol" class="fpr-decision-left">
                                        <table class="fpr-box-table">
                                            <tr>
                                                <th colspan="2" class="fpr-hdr">Decision by Operation group</th>
                                            </tr>
                                            <tr>
                                                <th style="width: 55%;" class="fpr-center fpr-bold">Vendor/Supplier name</th>
                                                <th style="width: 45%;" class="fpr-center fpr-bold">Total Price</th>
                                            </tr>
                                            <tr>
                                                <td style="height: 62px;" class="fpr-center fpr-bold">{{ $winnerDisplayName }}</td>
                                                <td style="height: 62px;" class="fpr-center">
                                                    @if($winner)
                                                        <strong>Total : {{ number_format($winnerTotalPrice, 0, ',', '.') }}</strong><br>
                                                        <strong>{{ $winnerTaxLabel }}</strong>
                                                    @else
                                                        -
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <th colspan="2" class="fpr-hdr">Reason why choose this vendor/supplier</th>
                                            </tr>
                                            <tr>
                                                <td colspan="2" id="printReason" class="fpr-reason-body">-</td>
                                            </tr>
                                        </table>
                                    </td>

                                    <td id="printTopSignersWrap" class="fpr-decision-right">
                                        <table class="fpr-box-table" id="printTopSignersTable">
                                            <tr>
                                                <th class="fpr-hdr">Approved by</th>
                                            </tr>
                                            <tbody id="printTopSignersCol"></tbody>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="fpr-final-wrap">
                            <table class="fpr-box-table">
                                <tr>
                                    <th colspan="2" class="fpr-hdr">Final decision</th>
                                </tr>
                                <tr>
                                    <th style="width: 55%;" class="fpr-center fpr-bold">Vendor/Supplier name</th>
                                    <th style="width: 45%;" class="fpr-center fpr-bold">Total Price</th>
                                </tr>
                                <tr>
                                    <td style="height: 56px;" class="fpr-center fpr-bold">{{ $winnerDisplayName }}</td>
                                    <td style="height: 56px;" class="fpr-center">
                                        @if($winner)
                                            <strong>Total : {{ number_format($winnerTotalPrice, 0, ',', '.') }}</strong><br>
                                            <strong>{{ $winnerTaxLabel }}</strong>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div id="printBottomSignersContainer"></div>
                    </div>
                </div>

                {{-- ═══════════════════════════════════════════════════════════════════
                     HALAMAN 3: DAILY INVENTORY RECAP (khusus Admin / PR Consumable)
                     ═══════════════════════════════════════════════════════════════════ --}}
                @if($isAdmin)
                    <div class="print-sheet overflow-x-auto rounded-xl border border-gray-300 bg-white p-6 shadow-sm" id="dailyRecapSheet">
                        <div class="relative z-20 space-y-4">
                            <div class="flex items-center justify-between border-b border-gray-300 pb-3">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Daily Inventory Recap</p>
                                    <h4 class="text-base font-bold mt-0.5" id="dailyRecapTitle">
                                        Daily — {{ $dailyTypeMap[$selectedDailyType] ?? 'Office' }}
                                    </h4>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Departemen pemohon: <strong>{{ $procurement->division ?? '-' }}</strong>
                                    </p>
                                </div>
                            </div>

                            <div id="dailyRecapBody">
                                @php $recapItems = $dailyRecap['items'] ?? []; @endphp
                                <div class="text-xs text-gray-500 mb-2">Tanggal: <strong>{{ $dailyRecap['date'] ?? '-' }}</strong></div>
                                @if(count($recapItems) > 0)
                                    <table class="w-full border-collapse text-xs" style="border:1px solid #000;">
                                        <thead>
                                            <tr style="background:#f3f4f6;">
                                                <th style="border:1px solid #000; padding:4px 6px; width:5%;">No</th>
                                                <th style="border:1px solid #000; padding:4px 6px; text-align:left;">Item</th>
                                                <th style="border:1px solid #000; padding:4px 6px; width:12%;">Qty</th>
                                                <th style="border:1px solid #000; padding:4px 6px; width:12%;">Unit</th>
                                                <th style="border:1px solid #000; padding:4px 6px; width:15%;">Stock</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($recapItems as $i => $it)
                                                <tr>
                                                    <td style="border:1px solid #000; padding:4px 6px; text-align:center;">{{ $i + 1 }}</td>
                                                    <td style="border:1px solid #000; padding:4px 6px;">{{ $it['name'] ?? '-' }}</td>
                                                    <td style="border:1px solid #000; padding:4px 6px; text-align:center;">{{ $it['qty'] ?? 0 }}</td>
                                                    <td style="border:1px solid #000; padding:4px 6px; text-align:center;">{{ $it['unit'] ?? '-' }}</td>
                                                    <td style="border:1px solid #000; padding:4px 6px; text-align:center;">{{ $it['stock'] ?? '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @else
                                    <p class="text-xs text-gray-500 italic py-8 text-center">Tidak ada data daily inventory.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                {{-- HALAMAN 4+: LAMPIRAN SURAT --}}
                <div class="print-sheet relative bg-white rounded-xl border border-gray-300 p-6 shadow-sm overflow-hidden">
                    <div class="print-draft-watermark pr-watermark hidden">DRAFT</div>
                    <div class="relative z-20 space-y-4">
                        <div class="flex items-center justify-between border-b border-gray-300 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Lampiran Bukti Vendor</p>
                                <h4 class="text-base font-bold mt-0.5">Total Lampiran: {{ $resolvedAttachments->count() }} file</h4>
                            </div>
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
    const IS_CONSUMABLE_PR = @json($isConsumablePr);
    const DAILY_TYPE_MAP = @json($dailyTypeMap);
    const DAILY_RECAP_ROUTE = @json(route('procurement.comparisons.final-pr.daily-recap', $procurement));

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatIndoDate(isoStr) {
        const clean = String(isoStr ?? '').trim();
        const m = clean.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return clean || '-';
        const months = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        const day = String(parseInt(m[3], 10)).padStart(2, '0');
        const monthName = months[parseInt(m[2], 10) - 1] || m[2];
        return `${day} ${monthName} ${m[1]}`;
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
                if ((a.sort_order ?? 999) !== (b.sort_order ?? 999)) {
                    return (a.sort_order ?? 999) - (b.sort_order ?? 999);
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

        document.querySelectorAll('.print-draft-watermark').forEach(el => {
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
                : '<span class="text-xs text-gray-400 italic">Nama signer dikosongkan (kotak default tetap tampil).</span>';
        }

        const hiddenWrap = document.getElementById('standardSignerHiddenInputs');
        if (hiddenWrap) {
            const byField = {};
            selected.forEach(s => {
                if (s.name_field && !byField[s.name_field]) {
                    byField[s.name_field] = s.name;
                }
            });

            const allFields = [
                'ops_mgr_name',
                'fem_mgr_name',
                'coo_name',
                'accounting_mgr_name',
                'cfo_name',
                'ceo_name',
            ];

            hiddenWrap.innerHTML = allFields.map(f =>
                `<input type="hidden" name="${f}" value="${escapeHtml(byField[f] || '')}">`
            ).join('');
        }

        const jsonInput = document.getElementById('customSignaturesJsonInput');
        if (jsonInput) {
            jsonInput.value = JSON.stringify(selected.map((s, idx) => ({
                id: s.id,
                key: s.key,
                role: s.position || 'Signer',
                position: s.position || 'Signer',
                name: s.name,
                sort_order: s.sort_order ?? (idx + 1),
                form_position: s.form_pos || '',
                enabled: true,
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

    /* ═══ DAILY INVENTORY RECAP (AJAX preview) ═══ */
    function renderDailyRecapBody(data) {
        const body = document.getElementById('dailyRecapBody');
        if (!body) return;

        const items = data?.items || [];
        if (!items.length) {
            body.innerHTML = `
                <div class="text-xs text-gray-500 mb-2">Tanggal: <strong>${escapeHtml(data?.date || '-')}</strong></div>
                <p class="text-xs text-gray-500 italic py-8 text-center">Tidak ada data daily inventory.</p>
            `;
            return;
        }

        body.innerHTML = `
            <div class="text-xs text-gray-500 mb-2">Tanggal: <strong>${escapeHtml(data.date || '-')}</strong></div>
            <table class="w-full border-collapse text-xs" style="border:1px solid #000;">
                <thead>
                    <tr style="background:#f3f4f6;">
                        <th style="border:1px solid #000; padding:4px 6px; width:5%;">No</th>
                        <th style="border:1px solid #000; padding:4px 6px; text-align:left;">Item</th>
                        <th style="border:1px solid #000; padding:4px 6px; width:12%;">Qty</th>
                        <th style="border:1px solid #000; padding:4px 6px; width:12%;">Unit</th>
                        <th style="border:1px solid #000; padding:4px 6px; width:15%;">Stock</th>
                    </tr>
                </thead>
                <tbody>
                    ${items.map((it, i) => `
                        <tr>
                            <td style="border:1px solid #000; padding:4px 6px; text-align:center;">${i + 1}</td>
                            <td style="border:1px solid #000; padding:4px 6px;">${escapeHtml(it.name ?? '-')}</td>
                            <td style="border:1px solid #000; padding:4px 6px; text-align:center;">${escapeHtml(it.qty ?? 0)}</td>
                            <td style="border:1px solid #000; padding:4px 6px; text-align:center;">${escapeHtml(it.unit ?? '-')}</td>
                            <td style="border:1px solid #000; padding:4px 6px; text-align:center;">${escapeHtml(it.stock ?? '-')}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        `;
    }

    async function refreshDailyRecap(type) {
        const body  = document.getElementById('dailyRecapBody');
        const title = document.getElementById('dailyRecapTitle');
        if (!body || !DAILY_RECAP_ROUTE) return;

        body.innerHTML = '<div class="text-center py-8 text-gray-400 text-xs">Memuat data daily...</div>';

        try {
            const res = await fetch(`${DAILY_RECAP_ROUTE}?type=${encodeURIComponent(type)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();

            if (title) {
                const label = data.label || DAILY_TYPE_MAP[type] || type;
                title.textContent = `Daily — ${label}`;
            }
            renderDailyRecapBody(data);
        } catch (e) {
            body.innerHTML = '<div class="text-center py-8 text-rose-500 text-xs">Gagal memuat data daily recap.</div>';
        }
    }

    /* ═══ AI SCAN UPLOAD / PASTE / SUBMIT ═══ */
    let pastedScanFiles = [];

    function updateSelectedScanLabel() {
        const input = document.getElementById('aiScreenshotInput');
        const label = document.getElementById('aiSelectedFilesLabel');
        if (!label) return;

        const inputFiles = input?.files ? Array.from(input.files) : [];
        const total = inputFiles.length > 0 ? inputFiles.length : pastedScanFiles.length;

        if (total > 0) {
            label.textContent = `${total} screenshot siap dipindai`;
            label.classList.remove('hidden');
        } else {
            label.textContent = '';
            label.classList.add('hidden');
        }
    }

    function applyFilesToScanInput(files) {
        if (!files || !files.length) return;
        const input = document.getElementById('aiScreenshotInput');
        pastedScanFiles = Array.from(files);

        if (input && typeof DataTransfer !== 'undefined') {
            try {
                const dt = new DataTransfer();
                pastedScanFiles.forEach(f => dt.items.add(f));
                input.files = dt.files;
            } catch (e) {}
        }
        updateSelectedScanLabel();
    }

    function triggerAiScan(btn, actionUrl, scanMode = 'others') {
        const form = document.getElementById('aiScanForm');
        const input = document.getElementById('aiScreenshotInput');
        if (!form) return;

        const hasFiles = (input?.files && input.files.length > 0) || pastedScanFiles.length > 0;
        if (!hasFiles) {
            alert('Silakan pilih, drag & drop, atau paste (Ctrl + V) minimal 1 screenshot terlebih dahulu.');
            input?.click();
            return;
        }

        const buttons = form.querySelectorAll('button');
        buttons.forEach(b => { b.disabled = true; });
        const originalText = btn.textContent;
        btn.textContent = 'Memindai dengan AI...';

        let modeInput = form.querySelector('input[name="scan_mode"]');
        if (!modeInput) {
            modeInput = document.createElement('input');
            modeInput.type = 'hidden';
            modeInput.name = 'scan_mode';
            form.appendChild(modeInput);
        }
        modeInput.value = scanMode;

        form.action = actionUrl;
        form.submit();

        setTimeout(() => {
            buttons.forEach(b => { b.disabled = false; });
            btn.textContent = originalText;
        }, 25000);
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
        setText('printDate', formatIndoDate(val('request_date', '')));
        setText('printRequestBy', val('request_by'));
        setText('printPreparedBy', val('prepared_by'));
        setText('printDivision', val('division'));
        setText('printDescription', val('final_description'));

        const reasonEl = document.getElementById('printReason');
        if (reasonEl) {
            const rawReason = val('reason_choose_vendor', 'Otomatis oleh sistem');
            reasonEl.innerHTML = escapeHtml(rawReason).replace(/\n/g, '<br>');
        }

        const budgetVal = val('budget_type', '');
        const chkBudget = document.getElementById('printChkBudgeted');
        const chkNonBudget = document.getElementById('printChkNonBudgeted');
        if (chkBudget) chkBudget.innerHTML = budgetVal === 'Budgeted' ? '&#9745;' : '&#9744;';
        if (chkNonBudget) chkNonBudget.innerHTML = budgetVal === 'Non Budgeted' ? '&#9745;' : '&#9744;';

        const selected = getOrderedSelectedSigners();
        const findByRole = (keywords) => selected.find(s => {
            const r = String(s.position || '').toLowerCase();
            return keywords.some(kw => r.includes(kw));
        }) || null;

        const opsSig  = findByRole(['ops', 'operational']);
        const cooSig  = findByRole(['coo']);
        const hrgaSig = findByRole(['hrga', 'hr', 'ga']);
        const accSig  = findByRole(['accounting']);
        const cfoSig  = findByRole(['cfo']);
        const ceoSig  = findByRole(['ceo', 'president']);

        const usedKeys = new Set(
            [opsSig, cooSig, hrgaSig, accSig, cfoSig, ceoSig]
                .filter(Boolean)
                .map(s => s.key)
        );

        const extraSelected = selected.filter(s => {
            const r = String(s.position || '').toLowerCase();
            if (r === 'pic' || r.includes('pic')) return false;
            return !usedKeys.has(s.key);
        });

        const topSigners = [
            { role: 'Ops. MGR', name: opsSig?.name || '' },
            { role: 'COO',      name: cooSig?.name || '' },
        ];

        if (IS_CONSUMABLE_PR || hrgaSig) {
            topSigners.push({
                role: (hrgaSig?.position || 'HRGA').trim() || 'HRGA',
                name: hrgaSig?.name || '',
            });
        } else if (extraSelected.length > 0) {
            const extraTop = extraSelected.shift();
            topSigners.push({
                role: (extraTop.position || 'Signer').trim() || 'Signer',
                name: extraTop.name || '',
            });
        }

        const bottomSigners = [
            { role: 'Accounting MGR', name: accSig?.name || '' },
            { role: 'CFO',            name: cfoSig?.name || '' },
            { role: 'CEO',            name: ceoSig?.name || '' },
        ];

        const topCol = document.getElementById('printTopSignersCol');
        if (topCol) {
            topCol.innerHTML = topSigners.map(s => `
                <tr>
                    <td class="fpr-approved-space">
                        ${s.name ? `<div>${escapeHtml(s.name)}</div>` : '&nbsp;'}
                    </td>
                </tr>
                <tr>
                    <td class="fpr-approved-role">
                        ${escapeHtml(s.role)}
                    </td>
                </tr>
            `).join('');
        }

        const bottomContainer = document.getElementById('printBottomSignersContainer');
        if (bottomContainer) {
            const cells = bottomSigners.map(s => `
                <td class="sig-slot">
                    <table class="fpr-sig-card">
                        <tr>
                            <td class="sig-card-space">
                                ${s.name ? `<div>${escapeHtml(s.name)}</div>` : '&nbsp;'}
                            </td>
                        </tr>
                        <tr>
                            <td class="sig-card-role">${escapeHtml(s.role)}</td>
                        </tr>
                    </table>
                </td>
            `).join('');
            bottomContainer.innerHTML = `<table class="fpr-bottom-sigs"><tr>${cells}</tr></table>`;
        }
    }

    function openPrintPreviewModal() {
        populatePrintPreview();
        const dailySelect = document.getElementById('daily_type');
        if (dailySelect && document.getElementById('dailyRecapBody')) {
            refreshDailyRecap(dailySelect.value);
        }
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

    let printPkgOriginalParent = null;
    let printPkgOriginalNextSibling = null;

    window.addEventListener('beforeprint', () => {
        populatePrintPreview();
        const pkg = document.getElementById('printLetterPackage');
        if (!pkg || pkg.parentElement === document.body) return;

        printPkgOriginalParent = pkg.parentElement;
        printPkgOriginalNextSibling = pkg.nextSibling;
        document.body.appendChild(pkg);
    });

    window.addEventListener('afterprint', () => {
        const pkg = document.getElementById('printLetterPackage');
        if (!pkg) return;
        if (printPkgOriginalParent && pkg.parentElement === document.body) {
            if (printPkgOriginalNextSibling && printPkgOriginalNextSibling.parentNode === printPkgOriginalParent) {
                printPkgOriginalParent.insertBefore(pkg, printPkgOriginalNextSibling);
            } else {
                printPkgOriginalParent.appendChild(pkg);
            }
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        syncSelectedSigners();
        updateDraftPrintIndicators();

        const scanInput = document.getElementById('aiScreenshotInput');
        const dropzone  = document.getElementById('aiDropzone');

        if (scanInput) {
            scanInput.addEventListener('change', () => {
                pastedScanFiles = [];
                updateSelectedScanLabel();
            });
        }

        if (dropzone) {
            ['dragenter', 'dragover'].forEach(evt => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.add('bg-teal-50', 'border-teal-500');
                });
            });
            ['dragleave', 'drop'].forEach(evt => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.remove('bg-teal-50', 'border-teal-500');
                });
            });
            dropzone.addEventListener('drop', (e) => {
                const files = e.dataTransfer?.files;
                if (files && files.length) applyFilesToScanInput(files);
            });
        }

        document.addEventListener('paste', (e) => {
            const items = e.clipboardData?.items;
            if (!items) return;

            const files = [];
            for (const item of items) {
                if (item.kind === 'file' && item.type.startsWith('image/')) {
                    const f = item.getAsFile();
                    if (f) files.push(f);
                }
            }
            if (files.length) {
                e.preventDefault();
                applyFilesToScanInput(files);
            }
        });
    });
</script>
@endpush

<!-- hbhbhjbcb -->