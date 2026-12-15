{{-- resources/views/procurement/print-final.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Print Procurement Request (Final) — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: A4 landscape;
        margin: 7mm 9mm;
    }

    *, *::before, *::after {
        box-sizing: border-box;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    body {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 10.5px;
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
    .toolbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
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

    /* ── Wrapper & halaman (A4 Landscape) ── */
    .page-wrapper {
        max-width: 297mm;
        margin: 18px auto 32px auto;
        padding: 0;
    }

    .sheet {
        position: relative;
        background: #fff;
        padding: 7mm 9mm;
        min-height: 190mm;
        box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        overflow: hidden;
    }
    .sheet + .sheet { margin-top: 24px; }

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

    /* Watermark: di belakang konten */
    .watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-32deg);
        font-size: 115px;
        font-weight: bold;
        color: rgba(180, 180, 180, 0.26);
        z-index: 0;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        letter-spacing: 10px;
    }
    .sheet > *:not(.watermark) { position: relative; z-index: 1; }

    .sig-ok {
        margin-top: .3em;
        font-size: .85em;
        color: #15803d;
        font-weight: bold;
        letter-spacing: .04em;
    }

    @media print {
        html, body { background: #fff; margin: 0; padding: 0; }
        .no-print { display: none !important; }

        .page-wrapper { max-width: none; width: 100%; margin: 0; padding: 0; }

        .sheet {
            padding: 0;
            box-shadow: none;
            min-height: 0;
            overflow: visible;
        }
        .sheet + .sheet {
            margin-top: 0;
            break-before: page;
            page-break-before: always;
        }

        tr, .fpr-decision-wrap, .fpr-bottom-sigs, .att-grid-row, .csum-group {
            break-inside: avoid;
            page-break-inside: avoid;
        }
    }

    /* ═══ HALAMAN 2: PR 2 (FINAL PR — PERSIS FORMAT EXCEL) ═══ */
    .fpr table { width: 100%; border-collapse: collapse; }
    .fpr .main-table { table-layout: fixed; border: 1.5px solid #000; }
    .fpr .main-table td {
        border: 1px solid #000;
        padding: 4px 7px;
        vertical-align: middle;
        word-wrap: break-word;
    }

    .fpr .title-cell { text-align: center; padding: 6px 0 4px 0 !important; }
    .fpr .bold-underline-title {
        font-size: 19px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 2px;
        line-height: 1.15;
    }
    .fpr .no-cell { text-align: center; padding: 4px 0 !important; font-size: 11px; }

    .fpr .label-col { font-weight: bold; font-size: 10px; }
    .fpr .center { text-align: center; }
    .fpr .bold { font-weight: bold; }
    .fpr .hdr { text-align: center; font-weight: bold; font-size: 10.5px; }
    .fpr .sub { font-weight: bold; font-size: 10.5px; }
    .fpr .note { color: #c0392b; font-size: 9.2px; line-height: 1.4; }
    .fpr .chk { font-size: 15px; line-height: 1; }

    .fpr .cand-total { height: 42px; }

    .fpr-decision-wrap { width: 100%; margin-top: 8px; }
    .fpr-decision-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .fpr-decision-grid > tbody > tr > td { border: none; vertical-align: top; padding: 0; }
    .fpr-decision-left { width: 74%; padding-right: 10px !important; }
    .fpr-decision-right { width: 26%; }

    .fpr-box-table { width: 100%; border-collapse: collapse; table-layout: fixed; border: 1.5px solid #000; }
    .fpr-box-table th, .fpr-box-table td {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
        font-size: 10px;
    }

    .fpr-reason-body { height: 82px; text-align: center; vertical-align: middle !important; line-height: 1.35; padding: 6px 10px !important; }
    .fpr-approved-space { height: 40px; text-align: center; vertical-align: top !important; padding-top: 4px !important; font-size: 9.5px; line-height: 1.25; }
    .fpr-approved-role { text-align: center; font-size: 9.5px; font-weight: bold; padding: 2px 4px !important; }
    .fpr-final-wrap { width: 100%; margin-top: 8px; }

    .fpr-bottom-sigs { width: 100%; margin-top: 10px; border-collapse: collapse; table-layout: fixed; }
    .fpr-bottom-sigs td.sig-slot { width: 33.3333%; border: none; vertical-align: top; padding: 0 8px; }
    .fpr-bottom-sigs td.sig-slot:first-child { padding-left: 0; }
    .fpr-bottom-sigs td.sig-slot:last-child { padding-right: 0; }
    .fpr-sig-card { width: 100%; border-collapse: collapse; table-layout: fixed; border: 1.2px solid #000; }
    .fpr-sig-card td.sig-card-space { height: 46px; text-align: center; vertical-align: top; padding: 5px 4px 2px 4px; font-size: 10px; line-height: 1.25; border-bottom: 1px solid #000; }
    .fpr-sig-card td.sig-card-role { text-align: center; padding: 3px 4px; font-weight: bold; font-size: 10px; }

    /* ═══ HALAMAN 3: PRICE COMPARISON ═══ */
    .price-comparison-section { color: #000; }
    .pc-title { text-align: center; font-size: 14px; font-weight: bold; letter-spacing: 0.5px; text-transform: uppercase; margin: 0 0 12px 0; }
    .pc-table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    .pc-table th, .pc-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: middle; }
    .pc-table thead th { text-align: center; font-weight: bold; font-size: 11px; padding: 6px; background-color: #ffffff; }
    .pc-empty-corner { border-left: none !important; border-bottom: none !important; background: transparent !important; }
    .pc-item-col { text-align: left; }
    .pc-qty-col { text-align: center; white-space: nowrap; }
    .pc-price-rp { border-right: none !important; text-align: left; width: 32px; padding-right: 2px !important; white-space: nowrap; }
    .pc-price-val { border-left: none !important; text-align: right; padding-left: 2px !important; white-space: nowrap; }
    .pc-summary-label { font-weight: bold; text-align: left; vertical-align: middle; line-height: 1.3; }
    .pc-summary-val { font-weight: bold; }

    /* ═══ LAMPIRAN BUKTI SCREENSHOT ═══ */
    .att-header-table { width: 100%; border-collapse: collapse; border-bottom: 1.5px solid #111827; margin-bottom: 12px; }
    .att-header-table td { border: none; padding: 0 0 8px 0; vertical-align: top; }
    .att-doc-title { margin: 0 0 4px 0; font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; color: #111827; }
    .att-doc-meta { font-size: 10.5px; color: #374151; line-height: 1.4; }
    .att-group-chip {
        display: inline-block;
        padding: 2px 9px;
        border-radius: 999px;
        background: #1f4e78;
        color: #ffffff;
        font-size: 10px;
        font-weight: 700;
        margin-left: 6px;
        vertical-align: middle;
    }
    .att-grid-table { width: 100%; border-collapse: separate; border-spacing: 12px 12px; margin: -12px; table-layout: fixed; }
    .att-cell { width: 50%; vertical-align: top; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px 10px; background: #ffffff; }
    .att-cell.is-winner-evidence { border: 1.5px solid #059669; background: #f0fdf4; }
    .att-cell-empty { width: 50%; border: none; }
    .att-caption { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 10px; color: #4b5563; }
    .att-caption td { border: none; padding: 0; vertical-align: middle; }
    .winner-badge { display: inline-block; padding: 2px 7px; border-radius: 8px; background: #059669; color: #ffffff; font-size: 9px; font-weight: bold; }
    .att-img-wrap { text-align: center; height: 200px; display: flex; align-items: center; justify-content: center; }
    .att-img-wrap img { max-width: 100%; max-height: 195px; width: auto; height: auto; object-fit: contain; }

    /* ═══ LAMPIRAN INVENTORY STOCK, DAILY INVENTORY & SUMMARY ═══ */
    .csum-title { text-align: center; font-size: 13px; font-weight: bold; letter-spacing: 0.4px; text-transform: uppercase; margin: 0 0 8px 0; }
    .csum-subtitle { text-align: center; font-size: 10.5px; color: #374151; margin: -4px 0 10px 0; font-weight: 600; }
    .csum-table { width: 100%; border-collapse: collapse; font-size: 9.5px; color: #000; }
    .csum-table th, .csum-table td { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; }
    .csum-table thead th { background: #f3f4f6; font-weight: bold; text-align: center; }
    .inv-table { width: 100%; border-collapse: collapse; font-size: 10.5px; color: #000; }
    .inv-table th, .inv-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: middle; }
    .inv-table thead th { background: #f3f4f6; font-weight: bold; text-align: center; }

    .daily-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 6.5px; color: #000; margin-bottom: 10px; }
    .daily-table th, .daily-table td { border: 1px solid #000; padding: 2px 1px; text-align: center; vertical-align: middle; overflow: hidden; white-space: nowrap; }
    .daily-hdr-main { background: #1f4e78; color: #fff; font-weight: bold; }
    .daily-hdr-day { background: #d9e1f2; font-weight: bold; }
    .col-u { background: #ddebf7; }
    .col-i { background: #fff2cc; }
    .col-s { background: #e2efda; font-weight: 600; }
    .daily-table .col-item { text-align: left; padding-left: 4px; white-space: nowrap; text-overflow: ellipsis; }
    .col-status-ok { background: #dcfce7; color: #15803d; font-weight: bold; }
    .col-status-ng { background: #fee2e2; color: #b91c1c; font-weight: bold; }
</style>
</head>
<body>
@php
    $p = $procurement;

    /* ── Tentukan bulan acuan dari tanggal PR yang dibuat (jika tidak dipilih manual di dropdown) ── */
    $prDateRef = null;
    if (!empty($p['date'])) {
        try {
            $prDateRef = \Carbon\Carbon::parse($p['date']);
        } catch (\Throwable $e) {
            $prDateRef = null;
        }
    }
    $defaultPeriod   = $p['daily_period'] ?? ($prDateRef ? $prDateRef->format('Y-m') : now()->format('Y-m'));
    $selectedPeriod  = request('daily_period', $defaultPeriod);
    if (!preg_match('/^\d{4}-\d{2}$/', (string) $selectedPeriod)) {
        $selectedPeriod = $defaultPeriod;
    }

    $availableMonths = collect($p['available_daily_periods'] ?? [
        $defaultPeriod,
        now()->format('Y-m'),
        now()->subMonth()->format('Y-m'),
        now()->subMonths(2)->format('Y-m'),
    ])->filter(fn ($m) => preg_match('/^\d{4}-\d{2}$/', (string) $m))->unique()->sortDesc()->values();

    /* ── Resolve Departemen pembuat PR (dari department_id atau nama division) ── */
    $resolvedDeptId = $p['department_id'] ?? null;
    $resolvedDeptName = trim((string) ($p['division'] ?? ''));
    if (class_exists(\App\Models\Department::class)) {
        if (!$resolvedDeptId && $resolvedDeptName !== '') {
            $deptModel = \App\Models\Department::whereRaw('LOWER(TRIM(name)) = ?', [strtolower($resolvedDeptName)])->first();
            if ($deptModel) {
                $resolvedDeptId = $deptModel->id;
            }
        } elseif ($resolvedDeptId && $resolvedDeptName === '') {
            $deptModel = \App\Models\Department::find($resolvedDeptId);
            if ($deptModel) {
                $resolvedDeptName = $deptModel->name;
            }
        }
    }
@endphp

<div class="toolbar no-print">
    <div class="toolbar-info">
        <strong>Procurement Request Form (Final)</strong> — {{ $p['no'] ?? '-' }}
        <span style="margin-left:8px; background:#0284c7; color:#fff; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">A4 LANDSCAPE</span>
        @if(!empty($isDraft1))
            <span style="margin-left:6px; background:#f59e0b; color:#111827; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">PR 1 DRAFT</span>
        @endif
        @if(!empty($isDraft2))
            <span style="margin-left:6px; background:#f59e0b; color:#111827; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">PR 2 DRAFT</span>
        @endif
    </div>
    <div class="toolbar-actions">
        <form method="GET" action="{{ url()->current() }}" style="display:inline-flex; align-items:center; gap:6px; margin-right:6px;">
            @foreach(request()->except('daily_period') as $k => $v)
                @if(is_scalar($v))
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <label for="daily_period" style="font-size:11.5px; color:#d1d5db;">Bulan Stock:</label>
            <select id="daily_period" name="daily_period" onchange="this.form.submit()"
                    style="border-radius:6px; padding:6px 10px; font-size:12px; color:#111827; background:#fff;">
                @foreach($availableMonths as $ym)
                    <option value="{{ $ym }}" {{ $selectedPeriod === $ym ? 'selected' : '' }}>
                        {{ \Carbon\Carbon::createFromFormat('Y-m', $ym)->translatedFormat('F Y') }}
                    </option>
                @endforeach
            </select>
        </form>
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

    $pr1            = $pr1 ?? ($p['pr1'] ?? null);
    $vendors        = collect($p['vendors'] ?? [])->values();
    $winner         = $p['winner'] ?? null;
    $budget         = strtolower(trim((string) ($p['budget_type'] ?? '')));
    $allAttachments = collect($p['attachments'] ?? [])->values();

    $money    = fn ($n) => number_format((float) $n, 0, ',', '.');
    $vName    = fn ($v) => trim((string) (($v['company_name'] ?? '') ?: ($v['vendor_name'] ?? '')));
    $isShopeeVendor = function ($v) use ($vName): bool {
        if (!$v) return false;
        $haystack = strtolower(trim(
            ($vName($v) ?: '') . ' ' . (string) (is_array($v) ? ($v['marketplace'] ?? '') : ($v->marketplace ?? ''))
        ));
        return str_contains($haystack, 'shopee');
    };
    $taxLabel = fn ($v) => (!$isShopeeVendor($v) && ((float) ($v['tax_ppn'] ?? 0)) > 0) ? 'Including Tax' : 'Exclude Tax';

    $vendorRowsCol = $vendors->chunk(3);
    if ($vendorRowsCol->isEmpty()) {
        $vendorRowsCol = collect([collect()]);
    }
    $vendorRowsList = $vendorRowsCol->all();

    $prItemsCol = collect($p['items'] ?? [])->values();

    $comparisonVendorsCol = $vendors->map(function ($v) use ($vName, $isShopeeVendor) {
        $vItems   = collect($v['items'] ?? $v['vendor_items'] ?? $v['prices'] ?? [])->values();
        $isShopee = $isShopeeVendor($v);

        $shipping = (float) ($v['shipping_cost'] ?? $v['delivery_fee'] ?? 0);
        $adminFee = (float) ($v['admin_fee'] ?? $v['service_fee'] ?? $v['handling_fee'] ?? 0);
        $discount = (float) ($v['discount_voucher'] ?? $v['discount'] ?? $v['promo_discount'] ?? 0);

        $rawPpn = (float) ($v['tax_ppn'] ?? $v['ppn'] ?? 0);
        $ppn    = $isShopee ? 0.0 : $rawPpn;

        return [
            'id'          => $v['id'] ?? null,
            'name'        => $vName($v) ?: 'Vendor',
            'is_shopee'   => $isShopee,
            'items'       => $vItems,
            'items_total' => (float) ($v['subtotal'] ?? $v['total_before_tax'] ?? 0),
            'extra_fee'   => $shipping + $adminFee - $discount,
            'tax_ppn'     => $ppn,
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
        $ppn         = $vData['is_shopee'] ? 0.0 : (float) $vData['tax_ppn'];
        $subTotal    = $vData['total_price'] > 0
            ? $vData['total_price']
            : ($totalBarang + $extraFee + $ppn);

        if ($totalBarang > 0 && $subTotal > 0) {
            $actualNetFee = round($subTotal - $totalBarang - $ppn, 2);
            if (abs(($totalBarang + $extraFee + $ppn) - $subTotal) >= 1) {
                $extraFee = $actualNetFee;
            }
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

    /* ── TTD Atas & Bawah ── */
    $isConsumablePr = !empty($p['is_consumable'])
        || str_contains(strtoupper((string) ($p['no'] ?? '')), 'CONS')
        || str_contains(strtoupper((string) ($p['pr_awal_no'] ?? '')), 'CONS')
        || strtolower(trim((string) ($p['source'] ?? ''))) === 'consumable';

    /*
     * ── Deteksi PR Manual ──
     * PR Manual = BUKAN PR Consumable. Aturan lampiran:
     *   - PR Manual     : SEMUA screenshot tetap dijadikan lampiran (vendor non-pemenang tidak dibuang).
     *   - PR Consumable : hanya screenshot milik vendor pemenang.
     */
    $inputModeLower = strtolower(trim((string) ($p['input_mode'] ?? $p['mode'] ?? '')));
    $isManualPr = !$isConsumablePr
        || !empty($p['is_manual'])
        || in_array($inputModeLower, ['manual', 'manual_pr', 'pr_manual'], true);

    $rawCustomSigs = $p['custom_signatures'] ?? $p['custom_signatures_json'] ?? [];
    if (is_string($rawCustomSigs) && trim($rawCustomSigs) !== '') {
        $decodedCustom = json_decode($rawCustomSigs, true);
        $rawCustomSigs = is_array($decodedCustom) ? $decodedCustom : [];
    } elseif ($rawCustomSigs instanceof \Illuminate\Support\Collection) {
        $rawCustomSigs = $rawCustomSigs->toArray();
    }

    $customList = collect(is_array($rawCustomSigs) ? $rawCustomSigs : [])
        ->filter(fn ($s) => is_array($s) && (!isset($s['enabled']) || $s['enabled']))
        ->values();

    $findByRole = function (array $keywords) use ($customList): ?array {
        foreach ($customList as $s) {
            $role = strtolower(trim((string) ($s['role'] ?? $s['position'] ?? '')));
            foreach ($keywords as $kw) {
                if ($kw !== '' && str_contains($role, $kw)) {
                    return $s;
                }
            }
        }
        return null;
    };

    $opsSig  = $findByRole(['ops', 'operational']);
    $cooSig  = $findByRole(['coo']);
    $hrgaSig = $findByRole(['hrga', 'hr', 'ga']);
    $accSig  = $findByRole(['accounting']);
    $cfoSig  = $findByRole(['cfo']);
    $ceoSig  = $findByRole(['ceo', 'president']);

    $usedSigKeys = collect([$opsSig, $cooSig, $hrgaSig, $accSig, $cfoSig, $ceoSig])
        ->filter()
        ->map(fn ($s) => strtolower(trim((string) ($s['name'] ?? '')) . '|' . trim((string) ($s['role'] ?? $s['position'] ?? ''))))
        ->values();

    $extraSelected = $customList->filter(function ($s) use ($usedSigKeys) {
        $key = strtolower(trim((string) ($s['name'] ?? '')) . '|' . trim((string) ($s['role'] ?? $s['position'] ?? '')));
        return !$usedSigKeys->contains($key);
    })->values();

    $topSignatures = [
        [
            'role'     => 'Ops. MGR',
            'name'     => trim((string) ($opsSig['name'] ?? $p['ops_mgr_name'] ?? $p['ops_manager_name'] ?? '')),
            'approved' => !empty($p['is_final_ops_approved']),
        ],
        [
            'role'     => 'COO',
            'name'     => trim((string) ($cooSig['name'] ?? $p['coo_name'] ?? '')),
            'approved' => !empty($p['is_final_coo_approved']),
        ],
    ];

    if ($isConsumablePr || $hrgaSig) {
        $topSignatures[] = [
            'role'     => trim((string) ($hrgaSig['role'] ?? $hrgaSig['position'] ?? 'HRGA')) ?: 'HRGA',
            'name'     => trim((string) ($hrgaSig['name'] ?? '')),
            'approved' => !empty($p['is_final_hrga_approved']),
        ];
    } elseif ($extraSelected->isNotEmpty()) {
        $extraTop = $extraSelected->shift();
        $topSignatures[] = [
            'role'     => trim((string) ($extraTop['role'] ?? $extraTop['position'] ?? 'Signer')) ?: 'Signer',
            'name'     => trim((string) ($extraTop['name'] ?? '')),
            'approved' => false,
        ];
    }

    $bottomSignatures = [
        [
            'role'     => 'Accounting MGR',
            'name'     => trim((string) ($accSig['name'] ?? $p['accounting_mgr_name'] ?? '')),
            'approved' => !empty($p['is_accounting_approved']),
        ],
        [
            'role'     => 'CFO',
            'name'     => trim((string) ($cfoSig['name'] ?? $p['cfo_name'] ?? '')),
            'approved' => !empty($p['is_cfo_approved']),
        ],
        [
            'role'     => 'CEO',
            'name'     => trim((string) ($ceoSig['name'] ?? $p['ceo_name'] ?? '')),
            'approved' => !empty($p['is_ceo_approved']),
        ],
    ];

    foreach ($extraSelected as $ex) {
        $bottomSignatures[] = [
            'role'     => trim((string) ($ex['role'] ?? $ex['position'] ?? 'Signer')) ?: 'Signer',
            'name'     => trim((string) ($ex['name'] ?? '')),
            'approved' => false,
        ];
    }

    $topCount = count($topSignatures);
    $bottomChunks = array_chunk($bottomSignatures, 3);

    $isSigApproved = function (array $sig) use ($p): bool {
        if (!empty($sig['approved'])) return true;
        $role = strtolower(trim((string) ($sig['role'] ?? '')));
        return match (true) {
            str_contains($role, 'ops')                                     => !empty($p['is_final_ops_approved']),
            str_contains($role, 'fem')                                     => !empty($p['is_final_fem_approved']),
            str_contains($role, 'hrga') || str_contains($role, 'hr')       => !empty($p['is_final_hrga_approved']),
            str_contains($role, 'coo')                                     => !empty($p['is_final_coo_approved']),
            str_contains($role, 'accounting')                              => !empty($p['is_accounting_approved']),
            str_contains($role, 'cfo')                                     => !empty($p['is_cfo_approved']),
            str_contains($role, 'ceo') || str_contains($role, 'president') => !empty($p['is_ceo_approved']),
            default                                                        => false,
        };
    };

    /* ── Vendor lookup untuk mapping attachment -> jenis vendor (Shopee / Monotaro / Other) ── */
    $vendorTypeMap = [];
    foreach ($vendors as $v) {
        $vId = is_array($v) ? ($v['id'] ?? null) : ($v->id ?? null);
        if ($vId !== null && (string) $vId !== '') {
            $hay = strtolower(trim(
                ($vName($v) ?: '') . ' ' . (string) (is_array($v) ? ($v['marketplace'] ?? '') : ($v->marketplace ?? ''))
            ));
            if (str_contains($hay, 'shopee')) {
                $vendorTypeMap[(string) $vId] = 'shopee';
            } elseif (str_contains($hay, 'monotaro')) {
                $vendorTypeMap[(string) $vId] = 'monotaro';
            } else {
                $vendorTypeMap[(string) $vId] = 'other';
            }
        }
    }

    /*
     * ── Tentukan jenis lembar lampiran (shopee / monotaro / other) ──
     * Prioritas:
     *  1) Tombol scan yang dipakai saat upload (kolom `mode`: shopee / monotaro / others)
     *  2) scan_source dari controller
     *  3) Kata kunci pada nama file / path / notes
     *  4) Marketplace vendor yang terhubung dengan lampiran
     *  5) Fallback: other
     */
    $detectAttachmentVendorGroup = function ($att) use ($vendorTypeMap, $winner, $isManualPr): string {
        $attGet = fn (string $key) => is_array($att) ? ($att[$key] ?? '') : ($att->{$key} ?? '');

        $mode = strtolower(trim((string) $attGet('mode')));
        if ($mode === 'shopee') return 'shopee';
        if ($mode === 'monotaro') return 'monotaro';
        if (in_array($mode, ['others', 'other'], true)) return 'other';

        $explicitSource = strtolower(trim((string) (
            $attGet('scan_source') ?: ($attGet('vendor_type') ?: ($attGet('marketplace') ?: $attGet('source_type')))
        )));
        if (str_contains($explicitSource, 'shopee')) return 'shopee';
        if (str_contains($explicitSource, 'monotaro')) return 'monotaro';
        if ($explicitSource === 'other' || $explicitSource === 'others') return 'other';

        $haystack = strtolower(implode(' ', [
            (string) $attGet('original_name'),
            (string) $attGet('file_path'),
            (string) $attGet('notes'),
        ]));

        if (str_contains($haystack, 'shopee')) return 'shopee';
        if (str_contains($haystack, 'monotaro')) return 'monotaro';
        if (str_contains($haystack, 'tokopedia') || str_contains($haystack, 'lazada') || str_contains($haystack, 'blibli')) {
            return 'other';
        }

        $attVendorId = $attGet('procurement_vendor_id') ?: $attGet('vendor_id');
        if ($attVendorId !== null && $attVendorId !== '' && isset($vendorTypeMap[(string) $attVendorId])) {
            return $vendorTypeMap[(string) $attVendorId];
        }

        if (!$isManualPr && $winner) {
            $wHay = strtolower(trim(
                (string) (is_array($winner) ? (($winner['company_name'] ?? '') . ' ' . ($winner['vendor_name'] ?? '') . ' ' . ($winner['marketplace'] ?? '')) : '')
            ));
            if (str_contains($wHay, 'shopee')) return 'shopee';
            if (str_contains($wHay, 'monotaro')) return 'monotaro';
        }

        return 'other';
    };

    $groupMeta = [
        'shopee'   => ['label' => 'Shopee',   'badge' => 'SHOPEE'],
        'monotaro' => ['label' => 'Monotaro', 'badge' => 'MONOTARO'],
        'other'    => ['label' => 'Other',    'badge' => 'OTHER'],
    ];

    /* ── Filter lampiran: PR Manual simpan SEMUA lampiran; PR Consumable filter ke winner ── */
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
        if (!$winner) return true;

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
            if (str_contains($haystack, $kw)) return true;
        }

        return false;
    };

    // PR Manual => semua lampiran. PR Consumable => hanya lampiran vendor pemenang.
    $attachments = (!$isManualPr && $winner)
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
        $so = is_array($a) ? ($a['sort_order'] ?? 0) : ($a->sort_order ?? 0);
        $id = is_array($a) ? ($a['id'] ?? 0) : ($a->id ?? 0);
        return sprintf('%08d-%010d', (int) $so, (int) $id);
    })->values();

    /* ── Kelompokkan lampiran per vendor (Shopee, Monotaro, Other) -> tiap grup di-chunk per lembar (maks 4 foto = 2x2) ── */
    $evidenceSheetPages = [];
    $groupedAttachments = $sorted->groupBy(fn ($a) => $detectAttachmentVendorGroup($a));

    foreach (['shopee', 'monotaro', 'other'] as $grpKey) {
        $grpItems = $groupedAttachments->get($grpKey, collect())->values();
        if ($grpItems->isEmpty()) continue;

        $products = $grpItems->filter(fn ($a) => $getAttType($a) === 'product')->values();
        $invoices = $grpItems->filter(fn ($a) => in_array($getAttType($a), ['invoice', 'checkout', 'nota', 'receipt'], true))->values();
        $untyped  = $grpItems->filter(fn ($a) => !in_array($getAttType($a), ['product', 'invoice', 'checkout', 'nota', 'receipt'], true))->values();

        $rowsCol = collect();
        if ($products->isNotEmpty() && $invoices->isNotEmpty()) {
            $maxPair = max($products->count(), $invoices->count());
            for ($i = 0; $i < $maxPair; $i++) {
                $rowsCol->push([
                    'left'  => $products->get($i) ? ['item' => $products->get($i), 'label' => 'Produk #' . ($i + 1)] : null,
                    'right' => $invoices->get($i) ? ['item' => $invoices->get($i), 'label' => 'Nota #' . ($i + 1)] : null,
                ]);
            }
        } else {
            for ($i = 0; $i < $grpItems->count(); $i += 2) {
                $leftItem  = $grpItems->get($i);
                $rightItem = $grpItems->get($i + 1);
                $rowsCol->push([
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
                $rowsCol->push([
                    'left'  => $leftItem ? ['item' => $leftItem, 'label' => 'Bukti #' . ($i + 1)] : null,
                    'right' => $rightItem ? ['item' => $rightItem, 'label' => 'Bukti #' . ($i + 2)] : null,
                ]);
            }
        }

        // 2 baris per lembar (maks 4 gambar/lembar). Vendor lain TIDAK boleh mengisi slot kosong grup ini.
        $chunks = array_chunk($rowsCol->all(), 2);
        $totalChunks = count($chunks);
        foreach ($chunks as $cIdx => $chunkRows) {
            $evidenceSheetPages[] = [
                'group_key'   => $grpKey,
                'group_label' => $groupMeta[$grpKey]['label'] ?? strtoupper($grpKey),
                'group_badge' => $groupMeta[$grpKey]['badge'] ?? strtoupper($grpKey),
                'group_count' => $grpItems->count(),
                'page_idx'    => $cIdx,
                'page_total'  => $totalChunks,
                'rows'        => $chunkRows,
            ];
        }
    }

    $hasEvidence     = count($evidenceSheetPages) > 0;
    $attachmentCount = $attachments->count();

    /* ── Periode Bulan Acuan untuk Stock & Daily Inventory ── */
    $refDate     = \Carbon\Carbon::createFromFormat('Y-m', $selectedPeriod);
    $dailyMonth  = $p['daily_inventory_month'] ?? $refDate->translatedFormat('F Y');
    $daysInMonth = (int) ($p['daily_inventory_days'] ?? $refDate->daysInMonth);
    $startM      = $refDate->copy()->startOfMonth();
    $endM        = $refDate->copy()->endOfMonth();

    /* ── Lampiran Inventory Stock: Ambil SEMUA barang stock dari departemen pembuat PR ── */
    $inventoryStocks = collect($p['inventory_stocks'] ?? $p['stock_attachments'] ?? [])->values();

    if ($inventoryStocks->isEmpty() && $isConsumablePr) {
        if (class_exists(\App\Models\DepartmentStock::class) && class_exists(\App\Models\Item::class)) {
            $deptStocks = \App\Models\DepartmentStock::with(['item.unit'])
                ->when($resolvedDeptId, fn ($q) => $q->where('department_id', $resolvedDeptId))
                ->get()
                ->filter(fn ($ds) => $ds->item !== null)
                ->groupBy('item_id');

            if ($deptStocks->isNotEmpty()) {
                $usageAfterMonth = \Illuminate\Support\Facades\DB::table('stock_usages')
                    ->selectRaw('department_stock_id, SUM(quantity_used) as qty')
                    ->where('created_at', '>', $endM->toDateTimeString())
                    ->groupBy('department_stock_id')
                    ->pluck('qty', 'department_stock_id');

                $inAfterMonth = \Illuminate\Support\Facades\DB::table('stock_ins')
                    ->selectRaw('department_stock_id, SUM(quantity_in) as qty')
                    ->where('created_at', '>', $endM->toDateTimeString())
                    ->groupBy('department_stock_id')
                    ->pluck('qty', 'department_stock_id');

                $inventoryStocks = $deptStocks->map(function ($rows, $itemId) use ($usageAfterMonth, $inAfterMonth) {
                    $firstRow   = $rows->first();
                    $stockItem  = $firstRow->item;
                    $unitName   = (string) ($stockItem->unit?->name ?? 'pcs');
                    $minVal     = (float) ($stockItem->minimum_stock ?? 0);

                    $currentSum = (float) $rows->sum('stock');
                    $afterIn    = (float) $rows->sum(fn ($r) => (float) ($inAfterMonth[$r->id] ?? 0));
                    $afterUsage = (float) $rows->sum(fn ($r) => (float) ($usageAfterMonth[$r->id] ?? 0));
                    $lastVal    = max(0.0, $currentSum - $afterIn + $afterUsage);

                    return [
                        'item_id'         => (int) $itemId,
                        'ds_ids'          => $rows->pluck('id')->all(),
                        'item_name'       => (string) ($stockItem->item_name ?? '-'),
                        'unit'            => $unitName !== '' ? $unitName : 'pcs',
                        'min_stock'       => $minVal,
                        'last_stock'      => $lastVal,
                        'required_months' => 1,
                        'remarks'         => $lastVal <= $minVal ? 'Need to buy' : 'Still OK',
                    ];
                })
                ->sortBy(fn ($row) => strtolower($row['item_name']))
                ->values();
            }
        }

        if ($inventoryStocks->isEmpty() && $prItemsCol->isNotEmpty()) {
            $inventoryStocks = $prItemsCol->map(function ($it) use ($resolvedDeptId) {
                $itemName  = (string) (is_array($it) ? ($it['item_name'] ?? $it['name'] ?? '-') : ($it->item_name ?? $it->name ?? '-'));
                $unit      = (string) (is_array($it) ? ($it['unit_name'] ?? $it['unit'] ?? 'pcs') : ($it->unit->name ?? $it->unit ?? 'pcs'));
                $minStock  = is_array($it) ? ($it['min_stock'] ?? null) : ($it->min_stock ?? null);
                $lastStock = is_array($it) ? ($it['last_stock'] ?? null) : ($it->last_stock ?? null);
                $reqMonths = (int) (is_array($it) ? ($it['required_months'] ?? $it['required_time'] ?? 1) : ($it->required_months ?? $it->required_time ?? 1));
                $remarks   = is_array($it) ? ($it['remarks'] ?? null) : ($it->remarks ?? null);
                $itemId    = is_array($it) ? ($it['consumable_item_id'] ?? null) : ($it->consumable_item_id ?? null);

                if (($minStock === null || $lastStock === null) && class_exists(\App\Models\Item::class)) {
                    $needle    = strtolower(trim($itemName));
                    $stockItem = \App\Models\Item::query()
                            ->whereRaw('LOWER(TRIM(item_name)) = ?', [$needle])
                            ->first()
                        ?? \App\Models\Item::query()
                            ->where('item_name', 'like', '%' . trim($itemName) . '%')
                            ->first();

                    if ($stockItem) {
                        $itemId = $stockItem->id;
                        if ($minStock === null) $minStock = (float) ($stockItem->minimum_stock ?? 0);
                        if ($unit === '' || $unit === '-') $unit = (string) ($stockItem->unit?->name ?? 'pcs');
                        if ($lastStock === null) {
                            if (class_exists(\App\Models\DepartmentStock::class)) {
                                $stockQuery = \App\Models\DepartmentStock::where('item_id', $stockItem->id);
                                if ($resolvedDeptId) $stockQuery->where('department_id', $resolvedDeptId);
                                $lastStock = (float) $stockQuery->sum('stock');
                            } else {
                                $lastStock = (float) ($stockItem->current_stock ?? 0);
                            }
                        }
                    }
                }

                $minVal  = (float) ($minStock ?? 0);
                $lastVal = (float) ($lastStock ?? 0);

                return [
                    'item_id'         => $itemId,
                    'ds_ids'          => [],
                    'item_name'       => $itemName,
                    'unit'            => $unit !== '' ? $unit : 'pcs',
                    'min_stock'       => $minVal,
                    'last_stock'      => $lastVal,
                    'required_months' => $reqMonths > 0 ? $reqMonths : 1,
                    'remarks'         => $remarks ?: ($lastVal <= $minVal ? 'Need to buy' : 'Still OK'),
                ];
            })->values();
        }
    }

    $minStockMap = collect($inventoryStocks ?? [])->mapWithKeys(function ($inv) {
        $key = strtolower(trim((string) ($inv['item_name'] ?? '')));
        return $key !== '' ? [$key => (float) ($inv['min_stock'] ?? 0)] : [];
    });

    /* ── Lampiran Daily Inventory (U | I | Stock PER HARI) ── */
    $dailyInventory = collect($p['daily_inventory'] ?? [])->values();

    if ($dailyInventory->isEmpty() && $isConsumablePr && $inventoryStocks->isNotEmpty()) {
        $usageByDs = \Illuminate\Support\Facades\DB::table('stock_usages')
            ->selectRaw('department_stock_id, DAY(created_at) as day_num, SUM(quantity_used) as total_u')
            ->whereBetween('created_at', [$startM->toDateTimeString(), $endM->toDateTimeString()])
            ->groupBy('department_stock_id', 'day_num')
            ->get()
            ->groupBy('department_stock_id');

        $inByDs = \Illuminate\Support\Facades\DB::table('stock_ins')
            ->selectRaw('department_stock_id, DAY(created_at) as day_num, SUM(quantity_in) as total_i')
            ->whereBetween('created_at', [$startM->toDateTimeString(), $endM->toDateTimeString()])
            ->groupBy('department_stock_id', 'day_num')
            ->get()
            ->groupBy('department_stock_id');

        $dailyInventory = $inventoryStocks->map(function ($inv) use ($daysInMonth, $resolvedDeptId, $usageByDs, $inByDs) {
            $name = (string) ($inv['item_name'] ?? '-');
            $rawDays = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $rawDays[$d] = ['u' => 0.0, 'i' => 0.0, 'stock' => 0.0];
            }

            $dsIds = collect($inv['ds_ids'] ?? []);
            if ($dsIds->isEmpty() && class_exists(\App\Models\DepartmentStock::class)) {
                $dsQuery = \App\Models\DepartmentStock::query()
                    ->when($resolvedDeptId, fn ($q) => $q->where('department_id', $resolvedDeptId));

                if (!empty($inv['item_id'])) {
                    $dsQuery->where('item_id', $inv['item_id']);
                } elseif (class_exists(\App\Models\Item::class)) {
                    $itemModel = \App\Models\Item::whereRaw('LOWER(TRIM(item_name)) = ?', [strtolower(trim($name))])->first();
                    if ($itemModel) {
                        $dsQuery->where('item_id', $itemModel->id);
                    } else {
                        $dsQuery->whereRaw('1 = 0');
                    }
                }
                $dsIds = $dsQuery->pluck('id');
            }

            foreach ($dsIds as $dsId) {
                foreach ($usageByDs->get($dsId, collect()) as $row) {
                    $d = (int) $row->day_num;
                    if (isset($rawDays[$d])) $rawDays[$d]['u'] += (float) $row->total_u;
                }
                foreach ($inByDs->get($dsId, collect()) as $row) {
                    $d = (int) $row->day_num;
                    if (isset($rawDays[$d])) $rawDays[$d]['i'] += (float) $row->total_i;
                }
            }

            $totalU    = collect($rawDays)->sum('u');
            $totalI    = collect($rawDays)->sum('i');
            $closing   = (float) ($inv['last_stock'] ?? 0);
            $stdStock  = (float) ($inv['min_stock'] ?? 0);
            $prevStock = max(0.0, $closing - $totalI + $totalU);

            $running = $prevStock;
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $running = $running - $rawDays[$d]['u'] + $rawDays[$d]['i'];
                $rawDays[$d]['stock'] = $running;
            }

            return [
                'item_name'  => $name,
                'unit'       => $inv['unit'] ?? 'Pieces',
                'min_stock'  => $stdStock,
                'prev_stock' => $prevStock,
                'days'       => $rawDays,
                'total_u'    => $totalU,
                'total_i'    => $totalI,
                'last_stock' => $closing,
                'status'     => $closing <= $stdStock ? 'NG' : 'OK',
            ];
        })->values();
    }

    $dayRanges = [
        ['start' => 1,  'end' => min(16, $daysInMonth), 'show_summary' => false],
        ['start' => 17, 'end' => $daysInMonth,          'show_summary' => true],
    ];

    /* ── Filter Summary Purchase Consumable Operation (delivery_date terisi / bukan Pending) ── */
    $hasValidDeliveryDate = function ($grp): bool {
        if (!empty($grp['is_delivered'])) {
            return true;
        }
        $delivDate = trim((string) ($grp['delivery_date'] ?? ''));
        return $delivDate !== ''
            && $delivDate !== '-'
            && strtolower($delivDate) !== 'pending';
    };

    $consumableSummary = collect($p['consumable_summary'] ?? [])
        ->filter(fn ($grp) => $hasValidDeliveryDate($grp))
        ->values();
@endphp

{{-- ═══ HALAMAN 1: PR 1 ═══ --}}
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

        <tr><td colspan="12" class="title-cell"><span class="bold-underline-title">Procurement Request form</span></td></tr>
        <tr><td colspan="12" class="no-cell"><strong>No.</strong> &nbsp;&nbsp;&nbsp;&nbsp; <strong>{{ $p['no'] ?? '' }}</strong></td></tr>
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
        <tr><td colspan="2" class="label-col">PREPARED BY</td><td colspan="10">{{ $p['prepared_by'] ?? '' }}</td></tr>
        <tr><td colspan="2" class="label-col">DESCRIPTIONS</td><td colspan="10">{{ $p['description'] ?? '' }}</td></tr>
        <tr><td colspan="12" class="sub">&bull; Candidates of suppliers</td></tr>

        @foreach($vendorRowsList as $row)
            @php $cells = $row->values()->all(); @endphp
            <tr>@for($i = 0; $i < 3; $i++)<td colspan="4" class="center">Company name</td>@endfor</tr>
            <tr>
                @for($i = 0; $i < 3; $i++)
                    @php $v = $cells[$i] ?? null; @endphp
                    <td colspan="4" class="center bold">{{ $v ? $vName($v) : '' }}</td>
                @endfor
            </tr>
            <tr>@for($i = 0; $i < 3; $i++)<td colspan="4" class="center">TOTAL price</td>@endfor</tr>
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
    </table>

    <div class="fpr-decision-wrap">
        <table class="fpr-decision-grid">
            <tr>
                <td class="fpr-decision-left" style="{{ $topCount > 0 ? '' : 'width:100%; padding-right:0 !important;' }}">
                    <table class="fpr-box-table">
                        <tr><th colspan="2" class="hdr">Decision by Operation group</th></tr>
                        <tr>
                            <th style="width: 55%;" class="center bold">Vendor/Supplier name</th>
                            <th style="width: 45%;" class="center bold">Total Price</th>
                        </tr>
                        <tr>
                            <td style="height: 54px;" class="center bold">{{ $winner ? $vName($winner) : '-' }}</td>
                            <td style="height: 54px;" class="center">
                                @if($winner)
                                    <strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br>
                                    <strong>{{ $taxLabel($winner) }}</strong>
                                @else - @endif
                            </td>
                        </tr>
                        <tr><th colspan="2" class="hdr">Reason why choose this vendor/supplier</th></tr>
                        <tr><td colspan="2" class="fpr-reason-body">{!! nl2br(e($p['reason_choose_vendor'] ?? '-')) !!}</td></tr>
                    </table>
                </td>

                @if($topCount > 0)
                    <td class="fpr-decision-right">
                        <table class="fpr-box-table">
                            <tr><th class="hdr">Approved by</th></tr>
                            @foreach($topSignatures as $sig)
                                <tr>
                                    <td class="fpr-approved-space">
                                        @if(($sig['name'] ?? '') !== '')<div>{{ $sig['name'] }}</div>@endif
                                        @if($isSigApproved($sig))<div class="sig-ok">[ APPROVED ]</div>@endif
                                    </td>
                                </tr>
                                <tr><td class="fpr-approved-role">{{ $sig['role'] }}</td></tr>
                            @endforeach
                        </table>
                    </td>
                @endif
            </tr>
        </table>
    </div>

    <div class="fpr-final-wrap">
        <table class="fpr-box-table">
            <tr><th colspan="2" class="hdr">Final decision</th></tr>
            <tr>
                <th style="width: 55%;" class="center bold">Vendor/Supplier name</th>
                <th style="width: 45%;" class="center bold">Total Price</th>
            </tr>
            <tr>
                <td style="height: 48px;" class="center bold">{{ $winner ? $vName($winner) : '-' }}</td>
                <td style="height: 48px;" class="center">
                    @if($winner)
                        <strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br>
                        <strong>{{ $taxLabel($winner) }}</strong>
                    @else - @endif
                </td>
            </tr>
        </table>
    </div>

    @foreach($bottomChunks as $chunk)
        <table class="fpr-bottom-sigs">
            <tr>
                @foreach($chunk as $sig)
                    <td class="sig-slot">
                        <table class="fpr-sig-card">
                            <tr>
                                <td class="sig-card-space">
                                    @if(($sig['name'] ?? '') !== '')<div>{{ $sig['name'] }}</div>@endif
                                    @if($isSigApproved($sig))<div class="sig-ok">[ APPROVED ]</div>@endif
                                </td>
                            </tr>
                            <tr><td class="sig-card-role">{{ $sig['role'] }}</td></tr>
                        </table>
                    </td>
                @endforeach
            </tr>
        </table>
    @endforeach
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
                            <td class="pc-price-val">{{ ($itemPrice !== null && $itemPrice > 0) ? $money($itemPrice) : '-' }}</td>
                        @endforeach
                    </tr>
                @endforeach

                <tr>
                    <td rowspan="4" class="pc-empty-corner"></td>
                    <td class="pc-summary-label">Total</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">{{ $sum['total_barang'] > 0 ? $money($sum['total_barang']) : '-' }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">Delivery Fee, Admin Fee,<br>Diskon Fee</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">{{ $sum['extra_fee'] < 0 ? '-Rp' : 'Rp' }}</td>
                        <td class="pc-price-val pc-summary-val">{{ $sum['extra_fee'] != 0 ? $money(abs($sum['extra_fee'])) : '-' }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">PPN</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">{{ $sum['ppn'] > 0 ? 'Rp' : '' }}</td>
                        <td class="pc-price-val pc-summary-val">{{ $sum['ppn'] > 0 ? $money($sum['ppn']) : '-' }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="pc-summary-label">Sub Total</td>
                    @foreach($vendorSummariesList as $sum)
                        <td class="pc-price-rp pc-summary-val">Rp</td>
                        <td class="pc-price-val pc-summary-val">{{ $sum['sub_total'] > 0 ? $money($sum['sub_total']) : '-' }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
@endif

{{-- ═══ LAMPIRAN BUKTI SCREENSHOT (PER LEMBAR PER JENIS VENDOR: SHOPEE / MONOTARO / OTHER) ═══ --}}
@if($hasEvidence)
    @foreach($evidenceSheetPages as $sheetIdx => $evPage)
        @php
            $grpLabel   = $evPage['group_label'];
            $grpBadge   = $evPage['group_badge'];
            $grpCount   = $evPage['group_count'];
            $grpPageIdx = $evPage['page_idx'];
            $grpPageTot = $evPage['page_total'];
            $pageRows   = $evPage['rows'];
        @endphp
        <div class="sheet attachment-section">
            @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

            @if($grpPageIdx === 0)
                <table class="att-header-table">
                    <tr>
                        <td>
                            <div class="att-doc-title">
                                LAMPIRAN BUKTI SCREENSHOT — {{ strtoupper($grpLabel) }}
                                <span class="att-group-chip">{{ $grpBadge }}</span>
                            </div>
                            <div class="att-doc-meta">
                                <div><strong>PR Final:</strong> {{ $p['no'] ?? '-' }} &nbsp;|&nbsp; <strong>PR Awal:</strong> {{ $p['pr_awal_no'] ?? '-' }} &nbsp;|&nbsp; <strong>Mode:</strong> {{ $isManualPr ? 'Manual (Semua Lampiran)' : 'Vendor Terpilih' }}</div>
                                @if(!$isManualPr && $winner)
                                    <div><strong>Vendor Terpilih:</strong> {{ $winnerLabel }} (Rp {{ $money($winner['total_price'] ?? 0) }})</div>
                                @endif
                            </div>
                        </td>
                        <td class="att-doc-meta" style="text-align: right;">
                            <div><strong>Lampiran {{ $grpLabel }}:</strong> {{ $grpCount }} gambar (Total PR: {{ $attachmentCount }})</div>
                            <div><strong>Halaman {{ $grpLabel }}:</strong> 1/{{ $grpPageTot }} &nbsp;|&nbsp; <strong>Cetak:</strong> {{ now()->format('d/m/Y H:i') }}</div>
                        </td>
                    </tr>
                </table>
            @else
                <div class="att-doc-meta" style="margin-bottom:10px; border-bottom:1px solid #9ca3af; padding-bottom:6px;">
                    <strong>LAMPIRAN BUKTI — {{ strtoupper($grpLabel) }} (lanjutan)</strong> — {{ $p['no'] ?? '-' }} — halaman {{ $grpPageIdx + 1 }}/{{ $grpPageTot }}
                </div>
            @endif

            <table class="att-grid-table">
                @foreach($pageRows as $row)
                    <tr class="att-grid-row">
                        @foreach(['left', 'right'] as $side)
                            @php
                                $cell   = $row[$side] ?? null;
                                $imgSrc = $cell ? $resolvePrintImage($cell['item']) : null;
                                $isWinCell = (!$isManualPr && $winner) || ($isManualPr && $winner && str_contains(strtolower($winnerLabel), strtolower($grpLabel)));
                            @endphp
                            @if($cell)
                                <td class="att-cell {{ $isWinCell ? 'is-winner-evidence' : '' }}">
                                    <table class="att-caption">
                                        <tr>
                                            <td>
                                                <strong>{{ $cell['label'] }}</strong>
                                                &nbsp;<span class="winner-badge">{{ $grpBadge }}</span>
                                            </td>
                                            <td style="text-align: right;">{{ \Illuminate\Support\Str::limit($cleanAttachmentName($cell['item']), 34) }}</td>
                                        </tr>
                                    </table>
                                    <div class="att-img-wrap">
                                        @if($imgSrc)
                                            <img src="{{ $imgSrc }}" alt="{{ $cell['label'] }}">
                                        @else
                                            <div style="padding: 40px 10px; color: #6b7280; font-style: italic; font-size: 11px;">Gambar lampiran tidak tersedia</div>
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

{{-- ═══ LAMPIRAN INVENTORY STOCK (SEMUA BARANG DEPARTEMEN PEMBUAT PR) ═══ --}}
@if($isConsumablePr && $inventoryStocks->isNotEmpty())
    <div class="sheet inventory-stock-section">
        @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

        <h2 class="csum-title">LAMPIRAN INVENTORY STOCK</h2>
        <div class="csum-subtitle">
            Departemen: {{ $resolvedDeptName !== '' ? $resolvedDeptName : '-' }} &nbsp;|&nbsp; Periode: {{ $dailyMonth }}
        </div>

        <table class="inv-table">
            <thead>
                <tr>
                    <th style="width: 5%;">No</th>
                    <th style="width: 34%;">Consumable item</th>
                    <th style="width: 9%;">Unit</th>
                    <th style="width: 11%;">Min<br>Stock</th>
                    <th style="width: 11%;">Last<br>Stock</th>
                    <th style="width: 15%;">REQUIRED<br>TIME<br>(MONTH)</th>
                    <th style="width: 15%;">REMARKS</th>
                </tr>
            </thead>
            <tbody>
                @foreach($inventoryStocks as $idx => $inv)
                    @php
                        $minVal  = (float) ($inv['min_stock'] ?? 0);
                        $lastVal = (float) ($inv['last_stock'] ?? 0);
                        $remarks = $inv['remarks'] ?? ($lastVal <= $minVal ? 'Need to buy' : 'Still OK');
                        $isBuy   = strtolower(trim((string) $remarks)) === 'need to buy';
                    @endphp
                    <tr>
                        <td style="text-align: center;">{{ $idx + 1 }}</td>
                        <td>{{ $inv['item_name'] ?? '-' }}</td>
                        <td style="text-align: center;">{{ $inv['unit'] ?? '-' }}</td>
                        <td style="text-align: center; font-weight: bold;">{{ rtrim(rtrim(number_format($minVal, 2, '.', ''), '0'), '.') }}</td>
                        <td style="text-align: center; font-weight: bold;">{{ rtrim(rtrim(number_format($lastVal, 2, '.', ''), '0'), '.') }}</td>
                        <td style="text-align: center;">{{ $inv['required_months'] ?? 1 }}</td>
                        <td style="text-align: center; font-weight: bold; color: {{ $isBuy ? '#b91c1c' : '#111827' }};">{{ $remarks }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

{{-- ═══ LAMPIRAN DAILY INVENTORY (U | I | Stock PER HARI + STATUS) ═══ --}}
@if($isConsumablePr && $dailyInventory->isNotEmpty())
    <div class="sheet daily-inventory-section">
        @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

        <h2 class="csum-title">DAILY CONSUMABLE INVENTORY — {{ strtoupper($dailyMonth) }}</h2>
        <div class="csum-subtitle">
            Departemen: {{ $resolvedDeptName !== '' ? $resolvedDeptName : '-' }}
        </div>

        @foreach($dayRanges as $range)
            @if($range['start'] <= $range['end'])
                <table class="daily-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="daily-hdr-main" style="width: {{ $range['show_summary'] ? '2.2%' : '2.4%' }};">No</th>
                            <th rowspan="2" class="daily-hdr-main" style="width: {{ $range['show_summary'] ? '13.0%' : '14.5%' }};">Consumable Item</th>
                            <th rowspan="2" class="daily-hdr-main" style="width: {{ $range['show_summary'] ? '3.8%' : '4.4%' }};">Unit</th>
                            <th rowspan="2" class="daily-hdr-main" style="width: {{ $range['show_summary'] ? '4.0%' : '4.6%' }};">Prev.<br>Stock</th>
                            @for($d = $range['start']; $d <= $range['end']; $d++)
                                <th colspan="3" class="daily-hdr-day">{{ $d }}</th>
                            @endfor
                            @if($range['show_summary'])
                                <th rowspan="2" class="daily-hdr-main" style="width: 3.0%;">Tot<br>U</th>
                                <th rowspan="2" class="daily-hdr-main" style="width: 3.0%;">Tot<br>I</th>
                                <th rowspan="2" class="daily-hdr-main" style="width: 3.6%;">Last<br>Stock</th>
                                <th rowspan="2" class="daily-hdr-main" style="width: 3.4%;">Status</th>
                            @endif
                        </tr>
                        <tr>
                            @for($d = $range['start']; $d <= $range['end']; $d++)
                                <th class="col-u">U</th>
                                <th class="col-i">I</th>
                                <th class="col-s">Stock</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dailyInventory as $idx => $row)
                            @php
                                $itemKey   = strtolower(trim((string) ($row['item_name'] ?? '')));
                                $stdStock  = (float) ($row['min_stock'] ?? $minStockMap[$itemKey] ?? 0);
                                $lastStock = (float) ($row['last_stock'] ?? 0);
                                $statusLbl = $row['status'] ?? ($lastStock <= $stdStock ? 'NG' : 'OK');
                                $isNg      = strtoupper(trim((string) $statusLbl)) === 'NG';
                            @endphp
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td class="col-item" title="{{ $row['item_name'] ?? '-' }}">{{ $row['item_name'] ?? '-' }}</td>
                                <td>{{ $row['unit'] ?? '-' }}</td>
                                <td style="font-weight: bold;">{{ (float) ($row['prev_stock'] ?? 0) + 0 }}</td>
                                @for($d = $range['start']; $d <= $range['end']; $d++)
                                    @php
                                        $uVal = (float) ($row['days'][$d]['u'] ?? 0);
                                        $iVal = (float) ($row['days'][$d]['i'] ?? 0);
                                        $sVal = (float) ($row['days'][$d]['stock'] ?? 0);
                                    @endphp
                                    <td class="col-u">{{ $uVal > 0 ? ($uVal + 0) : '' }}</td>
                                    <td class="col-i">{{ $iVal > 0 ? ($iVal + 0) : '' }}</td>
                                    <td class="col-s">{{ $sVal + 0 }}</td>
                                @endfor
                                @if($range['show_summary'])
                                    <td style="font-weight: bold;">{{ (float) ($row['total_u'] ?? 0) + 0 }}</td>
                                    <td style="font-weight: bold;">{{ (float) ($row['total_i'] ?? 0) + 0 }}</td>
                                    <td style="font-weight: bold;">{{ $lastStock + 0 }}</td>
                                    <td class="{{ $isNg ? 'col-status-ng' : 'col-status-ok' }}">{{ strtoupper((string) $statusLbl) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
    </div>
@endif

{{-- ═══ LAMPIRAN SUMMARY PURCHASE CONSUMABLE OPERATION ═══ --}}
@if($isConsumablePr)
    <div class="sheet consumable-summary-section">
        @if(!empty($isDraft2))<div class="watermark">DRAFT</div>@endif

        <h2 class="csum-title">SUMMARY PURCHASE CONSUMABLE OPERATION</h2>

        @if($consumableSummary->isEmpty())
            <p style="text-align:center; color:#6b7280; font-style:italic; margin-top:40px;">
                Belum ada pembelian consumable dengan delivery date terisi.
            </p>
        @else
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
                    <th style="width: 5%;">Order to<br>Delivery<br>(Days)</th>
                </tr>
            </thead>
            @foreach($consumableSummary as $grp)
                @php
                    $grpItems     = $grp['items'] ?? [];
                    $rowspan      = max(count($grpItems), 1);
                    $delivDateStr = trim((string) ($grp['delivery_date'] ?? ''));
                    $rowDelivered = $hasValidDeliveryDate($grp);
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
                                <td rowspan="{{ $rowspan }}" style="text-align: center; font-weight: bold;">{{ $grp['division'] ?? '-' }}</td>
                            @endif

                            <td style="text-align: center; white-space: nowrap;">
                                {{ rtrim(rtrim(number_format((float) ($it['qty'] ?? 0), 2, '.', ''), '0'), '.') }} {{ $it['unit'] ?? '' }}
                            </td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" style="text-align: center;">{{ $grp['pic'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;">{{ $grp['procurement_date'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;">{{ $grp['order_date'] ?? '-' }}</td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; white-space: nowrap;{{ !$rowDelivered ? ' color:#b45309; font-weight:bold;' : '' }}">
                                    {{ $rowDelivered ? ($delivDateStr !== '' ? $delivDateStr : '-') : 'Pending' }}
                                </td>
                                <td rowspan="{{ $rowspan }}" style="text-align: center; font-weight: bold; white-space: nowrap;">
                                    {{ $grp['lead_time_days'] !== null ? $grp['lead_time_days'] : '-' }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
        @endif
    </div>
@endif
</div>
</body>
</html>