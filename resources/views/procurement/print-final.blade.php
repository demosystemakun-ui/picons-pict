{{-- resources/views/procurement/print-final.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Print Procurement Request (Final) — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: A4 portrait;
        margin: 10mm 12mm;
    }

    *, *::before, *::after {
        box-sizing: border-box;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    body {
        font-family: 'Arial', 'Helvetica', sans-serif;
        font-size: 11px;
        color: #000;
        background: #e5e7eb;
        margin: 0;
        padding: 0;
    }

    /* ── Toolbar (layar saja) ── */
    .toolbar {
        position: sticky;
        top: 0;
        z-index: 1000;
        background: #111827;
        color: #fff;
        padding: 10px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    }
    .toolbar-info { font-size: 12.5px; }
    .toolbar-actions { display: flex; align-items: center; gap: 8px; }
    .btn {
        border: none;
        border-radius: 6px;
        padding: 7px 14px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .btn-print { background: #0d9488; color: #fff; }
    .btn-print:hover { background: #0f766e; }
    .btn-close { background: #374151; color: #f3f4f6; }
    .btn-close:hover { background: #4b5563; }

    /* ── Wrapper & halaman ── */
    .page-wrapper {
        max-width: 210mm;
        margin: 18px auto 32px auto;
        padding: 0;
    }

    .sheet {
        position: relative;
        background: #fff;
        padding: 10mm 12mm;
        min-height: 260mm;
        box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        overflow: hidden;
    }
    .sheet + .sheet { margin-top: 24px; }

    /* Pastikan .pr1-sheet di dalam .sheet tidak punya padding/shadow ganda dan transparan agar watermark terlihat */
    .sheet > .pr1-sheet {
        padding: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        max-width: none !important;
        width: 100% !important;
    }
    .sheet > .pr1-sheet .sig-box,
    .sheet > .pr1-sheet .sig-label {
        background-color: transparent !important;
    }

    /* Watermark: absolut di dalam tiap halaman, di BELAKANG konten */
    .watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-45deg);
        font-size: 120px;
        font-weight: bold;
        color: rgba(180, 180, 180, 0.32);
        z-index: 0;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        letter-spacing: 10px;
    }
    .sheet > *:not(.watermark) { position: relative; z-index: 1; }

    /* Penanda approve (global: dipakai halaman 1 & 2) */
    .sig-ok {
        margin-top: .4em;
        font-size: .88em;
        color: #15803d;
        font-weight: bold;
        letter-spacing: .05em;
    }

    @media print {
        html, body { background: #fff; margin: 0; padding: 0; }
        .no-print { display: none !important; }

        .page-wrapper { max-width: none; width: 100%; margin: 0; padding: 0; }

        .sheet {
            padding: 0;
            box-shadow: none;
            min-height: 265mm;
            overflow: visible;
        }
        .sheet + .sheet {
            margin-top: 0;
            break-before: page;
            page-break-before: always;
        }

        tr, .sign-table, .att-grid-row, .csum-group {
            break-inside: avoid;
            page-break-inside: avoid;
        }
    }

    /* ═══ HALAMAN 2: PR 2 (FINAL PR) ═══ */
    .fpr table { width: 100%; border-collapse: collapse; }
    .fpr .main-table { table-layout: fixed; border: 1.5px solid #000; }
    .fpr .main-table td { border: 1px solid #000; padding: .42em .7em; vertical-align: middle; word-wrap: break-word; }

    .fpr .title-cell { text-align: center; padding: .55em 0 .35em 0 !important; }
    .fpr .bold-underline-title {
        font-size: 1.65em; font-weight: bold; display: inline-block;
        border-bottom: 2px solid #000; padding-bottom: 2px; line-height: 1.15;
    }
    .fpr .no-cell { text-align: center; padding: .35em 0 !important; }

    .fpr .label-col { font-weight: bold; }
    .fpr .center { text-align: center; }
    .fpr .bold { font-weight: bold; }
    .fpr .hdr { text-align: center; font-weight: bold; }
    .fpr .sub { font-weight: bold; }
    .fpr .note { color: #c0392b; font-size: .88em; line-height: 1.45; }
    .fpr .chk { font-size: 1.65em; line-height: 1; }

    .fpr .cand-total { height: 4.6em; }
    .fpr .reason-body { height: 9.2em; vertical-align: middle; line-height: 1.4; }
    .fpr .final-body { height: 5.2em; }

    .fpr .approved-col { padding: 0 !important; vertical-align: top; }
    .fpr table.inner { width: 100%; height: 100%; table-layout: fixed; }
    .fpr table.inner td { border: none !important; border-bottom: 1px solid #000 !important; padding: .32em .5em; }
    .fpr table.inner tr.last td { border-bottom: none !important; }

    .fpr .sig-space {
        height: 4.4em;
        text-align: center;
        vertical-align: top !important;
        padding-top: .45em !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .fpr .sig-label {
        text-align: right;
        font-weight: bold;
        font-size: 10px;
        background: #fff;
    }

    /* Format TTD Bawah yang Rapi & Simetris */
    .fpr .sign-table {
        width: 100%;
        margin-top: 1.2em;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .fpr .sign-table td.sig-col {
        border: none;
        padding: 0 8px;
        vertical-align: top;
    }
    .fpr .sign-table td.sig-col:first-child {
        padding-left: 0;
    }
    .fpr .sign-table td.sig-col:last-child {
        padding-right: 0;
    }
    .fpr .sig-box {
        border: 1px solid #000;
        background: #fff;
    }
    .fpr .sig-box-body {
        height: 4.8em;
        text-align: center;
        vertical-align: top;
        padding: .5em .4em .3em .4em;
        font-size: 10.5px;
        line-height: 1.25;
    }
    .fpr .sig-box-role {
        border-top: 1px solid #000;
        text-align: center;
        padding: .35em .3em;
        font-weight: bold;
        font-size: 10px;
    }

    /* ═══ HALAMAN 3: PRICE COMPARISON ═══ */
    .price-comparison-section { color: #000; }
    .pc-title {
        text-align: center;
        font-size: 14px;
        font-weight: bold;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        margin: 0 0 12px 0;
    }
    .pc-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    .pc-table th, .pc-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: middle; }
    .pc-table thead th { text-align: center; font-weight: bold; font-size: 11px; padding: 6px; background-color: #ffffff; }
    .pc-empty-corner { border-left: none !important; border-bottom: none !important; background: transparent !important; }
    .pc-item-col { text-align: left; }
    .pc-qty-col { text-align: center; white-space: nowrap; }
    .pc-price-rp { border-right: none !important; text-align: left; width: 24px; padding-right: 2px !important; white-space: nowrap; }
    .pc-price-val { border-left: none !important; text-align: right; padding-left: 2px !important; white-space: nowrap; }
    .pc-summary-label { font-weight: bold; text-align: left; vertical-align: middle; line-height: 1.3; }
    .pc-summary-val { font-weight: bold; }

    /* ═══ LAMPIRAN BUKTI SCREENSHOT ═══ */
    .att-header-table { width: 100%; border-collapse: collapse; border-bottom: 1.5px solid #111827; margin-bottom: 12px; }
    .att-header-table td { border: none; padding: 0 0 8px 0; vertical-align: top; }
    .att-doc-title { margin: 0 0 4px 0; font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; color: #111827; }
    .att-doc-meta { font-size: 10.5px; color: #374151; line-height: 1.4; }
    .att-grid-table { width: 100%; border-collapse: separate; border-spacing: 12px 12px; margin: -12px; table-layout: fixed; }
    .att-cell { width: 50%; vertical-align: top; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px 10px; background: #ffffff; }
    .att-cell.is-winner-evidence { border: 1.5px solid #059669; background: #f0fdf4; }
    .att-cell-empty { width: 50%; border: none; }
    .att-caption { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 10px; color: #4b5563; }
    .att-caption td { border: none; padding: 0; vertical-align: middle; }
    .winner-badge { display: inline-block; padding: 2px 7px; border-radius: 8px; background: #059669; color: #ffffff; font-size: 9px; font-weight: bold; }
    .att-img-wrap { text-align: center; height: 210px; display: flex; align-items: center; justify-content: center; }
    .att-img-wrap img { max-width: 100%; max-height: 205px; width: auto; height: auto; object-fit: contain; }

    /* ═══ LAMPIRAN KE-4: SUMMARY PURCHASE CONSUMABLE OPERATION ═══ */
    .csum-title {
        text-align: center;
        font-size: 13px;
        font-weight: bold;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        margin: 0 0 10px 0;
    }
    .csum-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 9.5px;
        color: #000;
    }
    .csum-table th,
    .csum-table td {
        border: 1px solid #000;
        padding: 4px 5px;
        vertical-align: middle;
    }
    .csum-table thead th {
        background: #f3f4f6;
        font-weight: bold;
        text-align: center;
    }
</style>
</head>
<body>

<div class="toolbar no-print">
    <div class="toolbar-info">
        <strong>Procurement Request Form (Final)</strong> — {{ $procurement['no'] ?? '-' }}
        @if(!empty($isDraft1))
            <span style="margin-left:8px; background:#f59e0b; color:#111827; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">PR 1 DRAFT</span>
        @endif
        @if(!empty($isDraft2))
            <span style="margin-left:6px; background:#f59e0b; color:#111827; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">PR 2 DRAFT</span>
        @endif
    </div>
    <div class="toolbar-actions">
        <button type="button" class="btn btn-print" onclick="window.print()">Print Sekarang</button>
        <button type="button" class="btn btn-close" onclick="window.close()">Tutup</button>
    </div>
</div>

<div class="page-wrapper">
@php
    if (! function_exists('pr_final_print_checkbox')) {
        function pr_final_print_checkbox(bool $checked): string {
            return '<span class="chk">' . ($checked ? '&#9745;' : '&#9744;') . '</span>';
        }
    }

    $p              = $procurement;
    $pr1            = $pr1 ?? ($p['pr1'] ?? null);
    $vendors        = collect($p['vendors'] ?? [])->values();
    $winner         = $p['winner'] ?? null;
    $budget         = strtolower(trim((string) ($p['budget_type'] ?? '')));
    $allAttachments = collect($p['attachments'] ?? [])->values();

    $money    = fn ($n) => number_format((float) $n, 0, ',', '.');
    $taxLabel = fn ($v) => ((float) ($v['tax_ppn'] ?? 0)) > 0 ? 'Including Tax' : 'Exclude Tax';
    $vName    = fn ($v) => trim((string) (($v['company_name'] ?? '') ?: ($v['vendor_name'] ?? '')));

    $vendorRowsCol = $vendors->chunk(3);
    if ($vendorRowsCol->isEmpty()) {
        $vendorRowsCol = collect([collect()]);
    }
    $vendorRowsList = $vendorRowsCol->all();

    $prItemsCol = collect($p['items'] ?? [])->values();

    $comparisonVendorsCol = $vendors->map(function ($v) use ($vName) {
        $vItems = collect($v['items'] ?? $v['vendor_items'] ?? $v['prices'] ?? [])->values();
        return [
            'id'          => $v['id'] ?? null,
            'name'        => $vName($v) ?: 'Vendor',
            'items'       => $vItems,
            'items_total' => (float) ($v['subtotal'] ?? $v['total_before_tax'] ?? 0),
            'extra_fee'   => (float) ($v['shipping_cost'] ?? 0) - (float) ($v['discount_voucher'] ?? 0),
            'tax_ppn'     => (float) ($v['tax_ppn'] ?? 0),
            'total_price' => (float) ($v['total_price'] ?? 0),
        ];
    })->values();

    if ($prItemsCol->isEmpty() && $comparisonVendorsCol->isNotEmpty()) {
        $prItemsCol = collect($comparisonVendorsCol->first()['items'] ?? [])->map(fn ($vi, $idx) => [
            'id'        => $vi['procurement_request_item_id'] ?? $vi['item_id'] ?? ($idx + 1),
            'item_name' => $vi['item_name'] ?? $vi['product_name'] ?? $vi['name'] ?? '-',
            'quantity'  => $vi['quantity'] ?? $vi['qty'] ?? '',
            'unit'      => $vi['unit'] ?? '',
        ])->values();
    }

    $tokenizeItemName = function (string $name): array {
        $clean = preg_replace('/[^a-z0-9\s]/i', ' ', strtolower($name));
        $parts = preg_split('/\s+/', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop  = ['dan', 'untuk', 'dengan', 'yang', 'di', 'ke', 'dari', 'pcs', 'unit', 'set', 'garansi', 'resmi', 'ori', 'original', 'cuci', 'piring', 'alat', 'bahan', 'kerja', 'safety', 'pelindung', 'serbaguna'];
        return array_values(array_filter($parts, fn ($w) => strlen($w) >= 3 && !in_array($w, $stop, true)));
    };

    $detectItemCategory = function (string $name): ?string {
        $lower = strtolower($name);
        $categories = [
            'meja'    => ['meja', 'desk', 'table', 'lesehan'],
            'kursi'   => ['kursi', 'chair', 'stool'],
            'printer' => ['printer', 'ecotank', 'ink tank', 'tinta'],
            'laptop'  => ['laptop', 'notebook', 'macbook'],
            'monitor' => ['monitor', 'display', 'screen'],
            'buku'    => ['buku', 'book', 'agenda'],
            'pulpen'  => ['pulpen', 'bolpoin', 'pen', 'ballpoint', 'spidol', 'pensil'],
            'tas'     => ['tas', 'backpack', 'ransel', 'bag'],
            'kertas'  => ['kertas', 'hvs', 'paper', 'a4', 'f4'],
            'sabun'   => ['sabun', 'detergen', 'deterjen', 'mama lemon', 'sunlight', 'cairan pembersih'],
            'sikat'   => ['gosokan', 'sikat', 'sabut', 'spons', 'kawat cuci'],
            'rompi'   => ['rompi', 'vest'],
        ];
        foreach ($categories as $cat => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) return $cat;
            }
        }
        return null;
    };

    $mappedVendorPrices = [];
    foreach ($comparisonVendorsCol as $vIdx => $vData) {
        $vItems = $vData['items'];
        $usedVendorItemIndices = [];
        $mappedVendorPrices[$vIdx] = [];

        foreach ($prItemsCol as $rIdx => $prItem) {
            if ($vItems->isEmpty()) {
                $mappedVendorPrices[$vIdx][$rIdx] = null;
                continue;
            }

            $prItemId   = is_array($prItem) ? ($prItem['id'] ?? null) : ($prItem->id ?? null);
            $prItemName = (string) (is_array($prItem) ? ($prItem['item_name'] ?? $prItem['name'] ?? '') : ($prItem->item_name ?? $prItem->name ?? ''));
            $prNorm     = strtolower(trim($prItemName));
            $prTokens   = $tokenizeItemName($prItemName);
            $prCat      = $detectItemCategory($prItemName);

            $bestViIdx = null;
            $bestScore = 0;

            foreach ($vItems as $viIdx => $vi) {
                if (isset($usedVendorItemIndices[$viIdx])) continue;

                $viItemId = is_array($vi)
                    ? ($vi['procurement_request_item_id'] ?? $vi['item_id'] ?? null)
                    : ($vi->procurement_request_item_id ?? $vi->item_id ?? null);
                $viName   = (string) (is_array($vi) ? ($vi['item_name'] ?? $vi['product_name'] ?? $vi['name'] ?? '') : ($vi->item_name ?? $vi->product_name ?? $vi->name ?? ''));
                $viNorm   = strtolower(trim($viName));
                $viTokens = $tokenizeItemName($viName);
                $viCat    = $detectItemCategory($viName);

                $score = 0;
                if ($prItemId !== null && $viItemId !== null && (int) $prItemId === (int) $viItemId) $score += 200;
                if ($prNorm !== '' && $viNorm !== '') {
                    if ($prNorm === $viNorm) $score += 150;
                    elseif (str_contains($viNorm, $prNorm) || str_contains($prNorm, $viNorm)) $score += 100;
                }
                if (!empty($prTokens) && !empty($viTokens)) {
                    $overlap = count(array_intersect($prTokens, $viTokens));
                    if ($overlap > 0) $score += $overlap * 25;
                }
                if ($prCat !== null && $viCat !== null && $prCat === $viCat) $score += 40;

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestViIdx = $viIdx;
                }
            }

            if ($bestViIdx === null) {
                $mappedVendorPrices[$vIdx][$rIdx] = null;
                continue;
            }

            $usedVendorItemIndices[$bestViIdx] = true;
            $matched = $vItems->get($bestViIdx);
            $subtotal = is_array($matched)
                ? ($matched['subtotal'] ?? $matched['total_price'] ?? $matched['price'] ?? null)
                : ($matched->subtotal ?? $matched->total_price ?? $matched->price ?? null);

            $mappedVendorPrices[$vIdx][$rIdx] = $subtotal !== null ? (float) $subtotal : null;
        }
    }

    $vendorSummariesCol = $comparisonVendorsCol->map(function ($vData, $vIdx) use ($prItemsCol, $mappedVendorPrices) {
        $sumItems = 0;
        foreach ($prItemsCol as $rIdx => $it) {
            $price = $mappedVendorPrices[$vIdx][$rIdx] ?? null;
            if ($price !== null) $sumItems += $price;
        }

        $totalBarang = $sumItems > 0 ? $sumItems : $vData['items_total'];
        $extraFee    = $vData['extra_fee'];
        $ppn         = $vData['tax_ppn'];
        $subTotal    = $vData['total_price'] > 0 ? $vData['total_price'] : ($totalBarang + $extraFee + $ppn);

        if ($extraFee == 0 && $totalBarang > 0 && $subTotal > ($totalBarang + $ppn)) {
            $extraFee = $subTotal - $totalBarang - $ppn;
        }

        return [
            'total_barang' => $totalBarang,
            'extra_fee'    => $extraFee,
            'ppn'          => $ppn,
            'sub_total'    => $subTotal,
        ];
    });

    $prItemsList           = $prItemsCol->all();
    $showPriceComparison   = count($prItemsList) > 1 && $comparisonVendorsCol->isNotEmpty();
    $comparisonVendorsList = $comparisonVendorsCol->all();
    $vendorSummariesList   = $vendorSummariesCol->all();

    /* ── Normalisasi TTD Atas (Approved by) & TTD Bawah ── */
    $classifySignatureSlot = function (array $sig): array {
        $role = strtolower(trim((string) ($sig['role'] ?? $sig['position'] ?? '')));
        $group = strtolower(trim((string) ($sig['slot_group'] ?? '')));

        if ($group === 'top' || str_contains($role, 'ops') || str_contains($role, 'fem') || str_contains($role, 'coo')) {
            $order = match (true) {
                str_contains($role, 'ops') => 1,
                str_contains($role, 'fem') => 2,
                str_contains($role, 'coo') => 3,
                default                    => (int) ($sig['slot_order'] ?? 9),
            };
            $label = match (true) {
                str_contains($role, 'ops') => 'Ops. MGR',
                str_contains($role, 'fem') => 'FEM. MGR',
                str_contains($role, 'coo') => 'COO',
                default                    => ($sig['role'] ?? 'Approved'),
            };
            return ['group' => 'top', 'order' => $order, 'label' => $label];
        }

        $order = match (true) {
            str_contains($role, 'accounting')                              => 1,
            str_contains($role, 'cfo')                                     => 2,
            str_contains($role, 'ceo') || str_contains($role, 'president') => 3,
            default                                                        => (int) ($sig['slot_order'] ?? 99),
        };
        $label = match (true) {
            str_contains($role, 'accounting')                              => 'Accounting MGR',
            str_contains($role, 'cfo')                                     => 'CFO',
            str_contains($role, 'ceo') || str_contains($role, 'president') => 'CEO',
            default                                                        => ($sig['role'] ?? 'Signer'),
        };
        return ['group' => 'bottom', 'order' => $order, 'label' => $label];
    };

    $rawCustomSigs = $p['custom_signatures'] ?? $p['custom_signatures_json'] ?? [];
    if (is_string($rawCustomSigs) && trim($rawCustomSigs) !== '') {
        $decodedCustom = json_decode($rawCustomSigs, true);
        $rawCustomSigs = is_array($decodedCustom) ? $decodedCustom : [];
    }

    $topSignatures = array_values(array_filter($p['signatures'] ?? [], function ($sig) {
        return is_array($sig) && trim((string) ($sig['name'] ?? '')) !== '';
    }));

    $bottomSignatures = array_values(array_filter($p['bottom_signatures'] ?? [], function ($sig) {
        return is_array($sig) && trim((string) ($sig['name'] ?? '')) !== '';
    }));

    // Jika data dikirim via custom_signatures (hasil dropdown Master Signature), gabungkan/isi otomatis
    if (is_array($rawCustomSigs) && count($rawCustomSigs) > 0) {
        if (empty($topSignatures) && empty($bottomSignatures)) {
            foreach ($rawCustomSigs as $cs) {
                if (!is_array($cs) || trim((string) ($cs['name'] ?? '')) === '') continue;
                $slot = $classifySignatureSlot($cs);
                $normalized = [
                    'name'     => trim((string) $cs['name']),
                    'role'     => $slot['label'],
                    'order'    => $slot['order'],
                    'approved' => !empty($cs['approved']),
                ];
                if ($slot['group'] === 'top') {
                    $topSignatures[] = $normalized;
                } else {
                    $bottomSignatures[] = $normalized;
                }
            }
        } else {
            // Pastikan FEM. MGR & signer tambahan dari custom_signatures tetap ikut terbaca
            $existingNames = collect(array_merge($topSignatures, $bottomSignatures))
                ->map(fn ($s) => strtolower(trim((string) ($s['name'] ?? ''))))
                ->all();

            foreach ($rawCustomSigs as $cs) {
                if (!is_array($cs)) continue;
                $cName = trim((string) ($cs['name'] ?? ''));
                if ($cName === '' || in_array(strtolower($cName), $existingNames, true)) continue;
                $slot = $classifySignatureSlot($cs);
                $normalized = [
                    'name'     => $cName,
                    'role'     => $slot['label'],
                    'order'    => $slot['order'],
                    'approved' => !empty($cs['approved']),
                ];
                if ($slot['group'] === 'top') {
                    $topSignatures[] = $normalized;
                } else {
                    $bottomSignatures[] = $normalized;
                }
            }
        }
    }

    // Urutkan slot atas & bawah secara konsisten
    $topSignatures = collect($topSignatures)->map(function ($sig) use ($classifySignatureSlot) {
        $slot = $classifySignatureSlot($sig);
        $sig['role']  = $sig['role'] ?? $slot['label'];
        $sig['_sort'] = $slot['order'];
        return $sig;
    })->sortBy('_sort')->values()->all();

    $bottomSignatures = collect($bottomSignatures)->map(function ($sig) use ($classifySignatureSlot) {
        $slot = $classifySignatureSlot($sig);
        $sig['role']  = $sig['role'] ?? $slot['label'];
        $sig['_sort'] = $slot['order'];
        return $sig;
    })->sortBy('_sort')->values()->all();

    $topCount = count($topSignatures);
    $approvedRowspan = max(3, 1 + ($topCount * 2));

    $isSigApproved = function (array $sig) use ($p): bool {
        if (!empty($sig['approved'])) return true;
        $role = strtolower(trim((string) ($sig['role'] ?? '')));
        return match (true) {
            str_contains($role, 'ops')                                     => !empty($p['is_final_ops_approved']),
            str_contains($role, 'fem')                                     => !empty($p['is_final_fem_approved']),
            str_contains($role, 'coo')                                     => !empty($p['is_final_coo_approved']),
            str_contains($role, 'accounting')                              => !empty($p['is_accounting_approved']),
            str_contains($role, 'cfo')                                     => !empty($p['is_cfo_approved']),
            str_contains($role, 'ceo') || str_contains($role, 'president') => !empty($p['is_ceo_approved']),
            default                                                        => false,
        };
    };

    /* ── Filter lampiran hanya milik vendor terpilih ($winner) ── */
    $winnerId       = is_array($winner) ? ($winner['id'] ?? null) : ($winner->id ?? null);
    $winnerLabel    = $winner ? $vName($winner) : '';
    $winnerKeywords = collect([
        strtolower((string) (is_array($winner) ? ($winner['marketplace'] ?? '') : ($winner->marketplace ?? ''))),
        strtolower($winnerLabel),
    ])->flatMap(function ($str) {
        $str = preg_replace('/\b(official|store|mall|id|indonesia)\b/i', ' ', $str);
        return array_filter(preg_split('/[\s\-\/_,]+/', trim((string) $str)));
    })->filter(fn ($k) => strlen($k) >= 3)->unique()->values();

    $matchesWinnerAttachment = function ($att) use ($winner, $winnerId, $winnerKeywords): bool {
        if (!$winner) {
            return true;
        }

        $attVendorId = is_array($att)
            ? ($att['procurement_vendor_id'] ?? $att['vendor_id'] ?? null)
            : ($att->procurement_vendor_id ?? $att->vendor_id ?? null);

        if ($winnerId !== null && $attVendorId !== null && (string) $attVendorId !== '') {
            return (string) $attVendorId === (string) $winnerId;
        }

        $haystack = strtolower(implode(' ', [
            (string) (is_array($att) ? ($att['original_name'] ?? '') : ($att->original_name ?? '')),
            (string) (is_array($att) ? ($att['file_path'] ?? '') : ($att->file_path ?? '')),
            (string) (is_array($att) ? ($att['notes'] ?? '') : ($att->notes ?? '')),
        ]));

        foreach ($winnerKeywords as $kw) {
            if (str_contains($haystack, $kw)) {
                return true;
            }
        }

        return false;
    };

    $attachments = $winner
        ? $allAttachments->filter(fn ($a) => $matchesWinnerAttachment($a))->values()
        : $allAttachments;

    $resolvePrintImage = function ($att): ?string {
        if (!$att) return null;
        $publicUrl = is_array($att) ? ($att['public_url'] ?? $att['image_url'] ?? $att['url'] ?? '') : ($att->public_url ?? $att->image_url ?? $att->url ?? '');
        if ($publicUrl !== '') return (string) $publicUrl;

        $dataUri = is_array($att) ? ($att['data_uri'] ?? '') : ($att->data_uri ?? '');
        if ($dataUri !== '') return (string) $dataUri;

        $path = ltrim((string) (is_array($att) ? ($att['file_path'] ?? '') : ($att->file_path ?? '')), '/');
        if ($path !== '') {
            $r2Base = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
            return $r2Base !== '' ? ($r2Base . '/' . $path) : asset('storage/' . $path);
        }
        return null;
    };

    $cleanAttachmentName = function ($att): string {
        $filePath = (string) (is_array($att) ? ($att['file_path'] ?? '') : ($att->file_path ?? ''));
        $rawName  = (string) (is_array($att) ? ($att['original_name'] ?? basename($filePath)) : ($att->original_name ?? basename($filePath)));
        return trim(str_replace([' [SAW:OK]', ' [SAW:NO]', '[SAW:OK]', '[SAW:NO]'], '', $rawName));
    };

    $getAttType = fn ($att) => strtolower((string) (is_array($att) ? ($att['attachment_type'] ?? $att['category'] ?? $att['type'] ?? '') : ($att->attachment_type ?? '')));

    $sorted = $attachments->sortBy(function ($a) {
        $ts = is_array($a) ? strtotime((string) ($a['created_at'] ?? 'now')) : ($a->created_at?->getTimestamp() ?? 0);
        $so = is_array($a) ? ($a['sort_order'] ?? 0) : ($a->sort_order ?? 0);
        $id = is_array($a) ? ($a['id'] ?? 0) : ($a->id ?? 0);
        return [$ts, $so, $id];
    })->values();

    $products = $sorted->filter(fn ($a) => $getAttType($a) === 'product')->values();
    $invoices = $sorted->filter(fn ($a) => in_array($getAttType($a), ['invoice', 'checkout', 'nota', 'receipt'], true))->values();
    $untyped  = $sorted->filter(fn ($a) => !in_array($getAttType($a), ['product', 'invoice', 'checkout', 'nota', 'receipt'], true))->values();

    $evidenceRowsCol = collect();
    if ($products->isNotEmpty() && $invoices->isNotEmpty()) {
        $maxPair = max($products->count(), $invoices->count());
        for ($i = 0; $i < $maxPair; $i++) {
            $evidenceRowsCol->push([
                'left'  => $products->get($i) ? ['item' => $products->get($i), 'label' => 'Produk #' . ($i + 1)] : null,
                'right' => $invoices->get($i) ? ['item' => $invoices->get($i), 'label' => 'Nota #' . ($i + 1)] : null,
            ]);
        }
    } else {
        for ($i = 0; $i < $sorted->count(); $i += 2) {
            $leftItem  = $sorted->get($i);
            $rightItem = $sorted->get($i + 1);
            $evidenceRowsCol->push([
                'left'  => $leftItem ? [
                    'item'  => $leftItem,
                    'label' => ($getAttType($leftItem) === 'product' ? 'Produk' : (in_array($getAttType($leftItem), ['invoice', 'checkout', 'nota', 'receipt'], true) ? 'Nota' : 'Bukti')) . ' #' . ($i + 1),
                ] : null,
                'right' => $rightItem ? [
                    'item'  => $rightItem,
                    'label' => ($getAttType($rightItem) === 'product' ? 'Produk' : (in_array($getAttType($rightItem), ['invoice', 'checkout', 'nota', 'receipt'], true) ? 'Nota' : 'Bukti')) . ' #' . ($i + 2),
                ] : null,
            ]);
        }
    }

    if ($products->isNotEmpty() && $invoices->isNotEmpty() && $untyped->isNotEmpty()) {
        for ($i = 0; $i < $untyped->count(); $i += 2) {
            $leftItem  = $untyped->get($i);
            $rightItem = $untyped->get($i + 1);
            $evidenceRowsCol->push([
                'left'  => $leftItem ? ['item' => $leftItem, 'label' => 'Bukti #' . ($i + 1)] : null,
                'right' => $rightItem ? ['item' => $rightItem, 'label' => 'Bukti #' . ($i + 2)] : null,
            ]);
        }
    }

    $evidenceRowsList  = $evidenceRowsCol->all();
    $hasEvidence       = count($evidenceRowsList) > 0;
    $attachmentCount   = $attachments->count();
    $evidencePages     = array_chunk($evidenceRowsList, 3);
    $consumableSummary = collect($p['consumable_summary'] ?? [])
        ->filter(fn ($grp) => empty($grp['is_current']) && !empty($grp['is_delivered']))
        ->values();
@endphp

{{-- ═══ HALAMAN 1: PR 1 (INITIAL PURCHASE REQUEST — PAKAI TEMPLATE print.blade.php) ═══ --}}
@if(!empty($pr1) && is_array($pr1))
    <div class="sheet">
        @if(!empty($isDraft1))<div class="watermark">DRAFT</div>@endif

        @include('procurement.print', [
            'procurement'     => $pr1,
            'isDraft'         => $isDraft1 ?? false,
            'embeddedInFinal' => true,
        ])
    </div>
@endif

{{-- ═══ HALAMAN 2: PR 2 (FINAL PR) ═══ --}}
<div class="sheet fpr">
    @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

    <table class="main-table">
        <colgroup>
            @for($i = 0; $i < 12; $i++)
                <col style="width: 8.3333%;">
            @endfor
        </colgroup>

        <tr>
            <td colspan="12" class="title-cell">
                <span class="bold-underline-title">Procurement Request form</span>
            </td>
        </tr>
        <tr>
            <td colspan="12" class="no-cell">
                <strong>No.</strong>
                &nbsp;&nbsp;&nbsp;&nbsp;
                <strong>{{ $p['no'] ?? '' }}</strong>
            </td>
        </tr>

        <tr>
            <td colspan="2" class="label-col">DATE</td>
            <td colspan="4">{{ $p['date'] ?? '' }}</td>
            <td colspan="2" rowspan="3" class="center">Budget<br>Issue</td>
            <td colspan="2" class="center">Budgeted</td>
            <td colspan="2" class="center">Non<br>Budgeted</td>
        </tr>
        <tr>
            <td colspan="2" class="label-col">REQUEST BY</td>
            <td colspan="4">{{ $p['request_by'] ?? '' }}</td>
            <td colspan="2" rowspan="2" class="center">{!! pr_final_print_checkbox($budget === 'budgeted') !!}</td>
            <td colspan="2" rowspan="2" class="center">{!! pr_final_print_checkbox($budget === 'non budgeted') !!}</td>
        </tr>
        <tr>
            <td colspan="2" class="label-col">DIVISION</td>
            <td colspan="4">{{ $p['division'] ?? '' }}</td>
        </tr>
        <tr>
            <td colspan="2" class="label-col">PREPARED BY</td>
            <td colspan="10">{{ $p['prepared_by'] ?? '' }}</td>
        </tr>
        <tr>
            <td colspan="2" class="label-col">DESCRIPTIONS</td>
            <td colspan="10">{{ $p['description'] ?? '' }}</td>
        </tr>

        <tr><td colspan="12" class="sub">&bull; Candidates of suppliers</td></tr>

        @foreach($vendorRowsList as $row)
            @php $cells = $row->values()->all(); @endphp
            <tr>
                @for($i = 0; $i < 3; $i++)
                    <td colspan="4" class="center">Company name</td>
                @endfor
            </tr>
            <tr>
                @for($i = 0; $i < 3; $i++)
                    @php $v = $cells[$i] ?? null; @endphp
                    <td colspan="4" class="center bold">{{ $v ? $vName($v) : '' }}</td>
                @endfor
            </tr>
            <tr>
                @for($i = 0; $i < 3; $i++)
                    <td colspan="4" class="center">TOTAL price</td>
                @endfor
            </tr>
            <tr>
                @for($i = 0; $i < 3; $i++)
                    @php $v = $cells[$i] ?? null; @endphp
                    <td colspan="4" class="center cand-total">
                        @if($v)
                            <strong>Total : {{ $money($v['total_price'] ?? 0) }}</strong><br>
                            <strong>{{ $taxLabel($v) }}</strong>
                        @endif
                    </td>
                @endfor
            </tr>
        @endforeach

        <tr>
            <td colspan="12" class="note">
                &#8251; The contents of quotation should be attached (At least 3 or more)<br>
                &#8251; If the supplier recommend similar products instead of our request, please indicate the reason
            </td>
        </tr>

        <tr>
            <td colspan="{{ $topCount > 0 ? 9 : 12 }}" class="hdr">Decision by Operation group</td>
            @if($topCount > 0)
                <td colspan="3" rowspan="{{ $approvedRowspan }}" class="approved-col">
                    <table class="inner">
                        <tr><td class="center bold">Approved by</td></tr>
                        @foreach($topSignatures as $sIdx => $sig)
                            <tr>
                                <td class="sig-space">
                                    <div>{{ $sig['name'] ?? '' }}</div>
                                    @if($isSigApproved($sig))
                                        <div class="sig-ok">[ APPROVED ]</div>
                                    @endif
                                </td>
                            </tr>
                            <tr class="{{ $sIdx === $topCount - 1 ? 'last' : '' }}">
                                <td class="sig-label">{{ $sig['role'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endif
        </tr>
        <tr>
            <td colspan="{{ $topCount > 0 ? 5 : 6 }}" class="center bold">Vendor/Supplier name</td>
            <td colspan="{{ $topCount > 0 ? 4 : 6 }}" class="center bold">Total Price</td>
        </tr>
        <tr>
            <td colspan="{{ $topCount > 0 ? 5 : 6 }}" class="center final-body">{{ $winner ? $vName($winner) : '-' }}</td>
            <td colspan="{{ $topCount > 0 ? 4 : 6 }}" class="center">
                @if($winner)
                    <strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br>
                    <strong>{{ $taxLabel($winner) }}</strong>
                @else
                    -
                @endif
            </td>
        </tr>
        <tr><td colspan="{{ $topCount > 0 ? 9 : 12 }}" class="hdr">Reason why choose this vendor/supplier</td></tr>
        <tr>
            <td colspan="{{ $topCount > 0 ? 9 : 12 }}" class="reason-body">{!! nl2br(e($p['reason_choose_vendor'] ?? '-')) !!}</td>
        </tr>

        <tr><td colspan="12" class="hdr">Final decision</td></tr>
        <tr>
            <td colspan="6" class="center bold">Vendor/Supplier name</td>
            <td colspan="6" class="center bold">Total Price</td>
        </tr>
        <tr>
            <td colspan="6" class="center final-body">{{ $winner ? $vName($winner) : '-' }}</td>
            <td colspan="6" class="center">
                @if($winner)
                    <strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br>
                    <strong>{{ $taxLabel($winner) }}</strong>
                @else
                    -
                @endif
            </td>
        </tr>
    </table>

    @if(!empty($bottomSignatures))
        @php
            $botCount = count($bottomSignatures);
            $botWidth = number_format(100 / $botCount, 4, '.', '');
        @endphp
        <table class="sign-table">
            <tr>
                @foreach($bottomSignatures as $sig)
                    <td class="sig-col" style="width: {{ $botWidth }}%;">
                        <div class="sig-box">
                            <div class="sig-box-body">
                                <div>{{ $sig['name'] ?? '' }}</div>
                                @if($isSigApproved($sig))
                                    <div class="sig-ok">[ APPROVED ]</div>
                                @endif
                            </div>
                            <div class="sig-box-role">{{ $sig['role'] ?? '' }}</div>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif
</div>

{{-- ═══ HALAMAN 3: PRICE COMPARISON ═══ --}}
@if($showPriceComparison)
    <div class="sheet price-comparison-section">
        @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

        <h2 class="pc-title">PRICE COMPARISON</h2>

        <table class="pc-table">
            <thead>
                <tr>
                    <th style="width: 38%;">Items</th>
                    <th style="width: 14%;">QTY</th>
                    @foreach($comparisonVendorsList as $cv)
                        <th colspan="2">{{ $cv['name'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($prItemsList as $idx => $item)
                    @php
                        $itemName = is_array($item) ? ($item['item_name'] ?? $item['name'] ?? '-') : ($item->item_name ?? $item->name ?? '-');
                        $qtyVal   = is_array($item) ? ($item['quantity'] ?? $item['qty'] ?? '') : ($item->quantity ?? $item->qty ?? '');
                        $unitVal  = is_array($item) ? ($item['unit_name'] ?? $item['unit'] ?? '') : ($item->unit->name ?? $item->unit ?? '');
                        $qtyText  = trim($qtyVal . ' ' . $unitVal);
                    @endphp
                    <tr>
                        <td class="pc-item-col">{{ $idx + 1 }}. {{ $itemName }}</td>
                        <td class="pc-qty-col">{{ $qtyText !== '' ? $qtyText : '-' }}</td>
                        @foreach($comparisonVendorsList as $vIdx => $cv)
                            @php $itemPrice = $mappedVendorPrices[$vIdx][$idx] ?? null; @endphp
                            <td class="pc-price-rp">Rp</td>
                            <td class="pc-price-val">
                                {{ ($itemPrice !== null && $itemPrice > 0) ? $money($itemPrice) : '-' }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach

                <tr>
                    <td rowspan="4" class="pc-empty-corner"></td>
                    <td class="pc-summary-label">Total</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">
                            {{ $sum['total_barang'] > 0 ? $money($sum['total_barang']) : '-' }}
                        </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">Delivery Fee, Admin Fee,<br>Diskon Fee</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">
                            {{ $sum['extra_fee'] != 0 ? $money($sum['extra_fee']) : '-' }}
                        </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">PPN</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">
                            {{ $sum['ppn'] > 0 ? $money($sum['ppn']) : '-' }}
                        </td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">Sub Total</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">
                            {{ $sum['sub_total'] > 0 ? $money($sum['sub_total']) : '-' }}
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
@endif

{{-- ═══ LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR TERPILIH (6 gambar / halaman) ═══ --}}
@if($hasEvidence)
    @foreach($evidencePages as $pageIdx => $pageRows)
        <div class="sheet attachment-section">
            @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

            @if($pageIdx === 0)
                <table class="att-header-table">
                    <tr>
                        <td>
                            <div class="att-doc-title">LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR TERPILIH</div>
                            <div class="att-doc-meta">
                                <div><strong>PR Final:</strong> {{ $p['no'] ?? '-' }} &nbsp;|&nbsp; <strong>PR Awal:</strong> {{ $p['pr_awal_no'] ?? '-' }}</div>
                                @if($winner)
                                    <div>
                                        <strong>Vendor Terpilih:</strong> {{ $winnerLabel }}
                                        (Rp {{ $money($winner['total_price'] ?? 0) }})
                                    </div>
                                @endif
                            </div>
                        </td>
                        <td class="att-doc-meta" style="text-align: right;">
                            <div><strong>Jumlah Lampiran:</strong> {{ $attachmentCount }} gambar</div>
                            <div><strong>Tanggal Cetak:</strong> {{ now()->format('d/m/Y H:i') }}</div>
                        </td>
                    </tr>
                </table>
            @else
                <div class="att-doc-meta" style="margin-bottom:10px; border-bottom:1px solid #9ca3af; padding-bottom:6px;">
                    <strong>LAMPIRAN BUKTI VENDOR TERPILIH (lanjutan)</strong> — {{ $p['no'] ?? '-' }} — halaman {{ $pageIdx + 1 }}/{{ count($evidencePages) }}
                </div>
            @endif

            <table class="att-grid-table">
                @foreach($pageRows as $row)
                    <tr class="att-grid-row">
                        @foreach(['left', 'right'] as $side)
                            @php
                                $cell   = $row[$side] ?? null;
                                $imgSrc = $cell ? $resolvePrintImage($cell['item']) : null;
                            @endphp
                            @if($cell)
                                <td class="att-cell {{ $winner ? 'is-winner-evidence' : '' }}">
                                    <table class="att-caption">
                                        <tr>
                                            <td>
                                                <strong>{{ $cell['label'] }}</strong>
                                                @if($winner && $winnerLabel !== '')
                                                    &nbsp;<span class="winner-badge">&#10003; {{ $winnerLabel }}</span>
                                                @endif
                                            </td>
                                            <td style="text-align: right;">
                                                {{ \Illuminate\Support\Str::limit($cleanAttachmentName($cell['item']), 26) }}
                                            </td>
                                        </tr>
                                    </table>
                                    <div class="att-img-wrap">
                                        @if($imgSrc)
                                            <img src="{{ $imgSrc }}" alt="{{ $cell['label'] }}">
                                        @else
                                            <div style="padding: 40px 10px; color: #6b7280; font-style: italic; font-size: 11px;">
                                                Gambar lampiran tidak tersedia
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            @else
                                <td class="att-cell-empty"></td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
@endif

{{-- ═══ LAMPIRAN KE-4: SUMMARY PURCHASE CONSUMABLE OPERATION (RIWAYAT TERKIRIM SEBELUMNYA) ═══ --}}
@if(!empty($p['is_consumable']) && $consumableSummary->isNotEmpty())
    <div class="sheet consumable-summary-section">
        @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

        <h2 class="csum-title">SUMMARY PURCHASE CONSUMABLE OPERATION</h2>

        <table class="csum-table">
            <thead>
                <tr>
                    <th style="width: 13%;">Number PR /<br>Request Date</th>
                    <th style="width: 27%;">Item</th>
                    <th style="width: 11%;">Divisi</th>
                    <th style="width: 9%;">Qty</th>
                    <th style="width: 12%;">PIC</th>
                    <th style="width: 8%;">Procurement<br>Date</th>
                    <th style="width: 8%;">Date of<br>Order</th>
                    <th style="width: 7%;">Delivery<br>Date</th>
                    <th style="width: 5%;">Lead Time<br>(Days)</th>
                </tr>
            </thead>
            @foreach($consumableSummary as $grp)
                @php
                    $grpItems = $grp['items'] ?? [];
                    $rowspan  = max(count($grpItems), 1);
                @endphp
                <tbody class="csum-group">
                    @foreach($grpItems as $i => $it)
                        <tr>
                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" style="vertical-align: top;">
                                    <div style="font-weight: bold;">{{ $grp['pr_no'] ?? '-' }}</div>
                                    <div style="color: #374151;">{{ $grp['pr_date'] ?? '-' }}</div>
                                </td>
                            @endif

                            <td>{{ $it['item_name'] ?? '-' }}</td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" style="text-align: center; font-weight: bold;">
                                    {{ $grp['division'] ?? '-' }}
                                </td>
                            @endif

                            <td style="text-align: center; white-space: nowrap;">
                                {{ rtrim(rtrim(number_format((float) ($it['qty'] ?? 0), 2, '.', ''), '0'), '.') }} {{ $it['unit'] ?? '' }}
                            </td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" style="text-align: center;">{{ $grp['pic'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;">{{ $grp['procurement_date'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;">{{ $grp['order_date'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;">{{ $grp['delivery_date'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; font-weight: bold; white-space: nowrap;">
                                    {{ $grp['lead_time_days'] !== null ? $grp['lead_time_days'] : '-' }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
@endif
</div>

</body>
</html>