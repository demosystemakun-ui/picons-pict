{{-- resources/views/procurement/pdf-final.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<title>Procurement Request Form (Final) — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: A4 portrait;
        margin: 8mm 10mm;
    }
    @page daily_landscape {
        size: A4 landscape;
        margin: 5mm 6mm;
    }

    *, *::before, *::after {
        box-sizing: border-box;
        -webkit-box-sizing: border-box;
    }

    body {
        font-family: 'Helvetica', 'Arial', sans-serif;
        font-size: 9.5px;
        color: #000;
        margin: 0;
        padding: 0;
        background: #fff;
    }

    .watermark {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-38deg);
        font-size: 130px;
        font-weight: bold;
        color: rgba(180, 180, 180, 0.30);
        z-index: 9999;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        letter-spacing: 10px;
    }

    .sheet {
        width: 100%;
        background: #fff;
        margin: 0;
        padding: 0;
        position: relative;
        font-size: 9.5px;
    }
    .page-break {
        page-break-before: always;
    }

    .sig-ok {
        margin-top: 3px;
        font-size: 8.5px;
        color: #15803d;
        font-weight: bold;
        letter-spacing: 0.4px;
    }

    /* ═══ HALAMAN 1: PR 1 ═══ */
    .pr1-table {
        width: 100%;
        border-collapse: collapse;
        border: 1.5px solid #000;
        font-size: 9.5px;
    }
    .pr1-table td, .pr1-table th {
        border: 1px solid #000;
        padding: 5px 7px;
        vertical-align: middle;
    }
    .pr1-title {
        text-align: center;
        font-size: 15px;
        font-weight: bold;
        text-decoration: underline;
        padding: 8px 0 3px 0 !important;
    }
    .pr1-no {
        text-align: center;
        font-weight: bold;
        padding: 3px 0 8px 0 !important;
    }
    .pr1-hdr {
        background: #f3f4f6;
        font-weight: bold;
        text-align: center;
    }
    .pr1-sig-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 12px;
        page-break-inside: avoid;
    }
    .pr1-sig-table td {
        border: 1px solid #000;
        text-align: center;
        padding: 5px;
        width: 33.3333%;
    }
    .pr1-sig-space { height: 48px; vertical-align: top !important; }

    /* ═══ HALAMAN 2: PR 2 (FINAL PR) ═══ */
    .fpr table { width: 100%; border-collapse: collapse; }
    .fpr .main-table { table-layout: fixed; border: 1.5px solid #000; }
    .fpr .main-table td {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
    }
    .fpr .title-cell { text-align: center; padding: 6px 0 4px 0 !important; }
    .fpr .bold-underline-title {
        font-size: 17px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 2px;
        line-height: 1.15;
    }
    .fpr .no-cell { text-align: center; padding: 4px 0 !important; font-size: 10.5px; }
    .fpr .label-col { font-weight: bold; font-size: 9.5px; }
    .fpr .center { text-align: center; }
    .fpr .bold { font-weight: bold; }
    .fpr .hdr { text-align: center; font-weight: bold; font-size: 10px; }
    .fpr .sub { font-weight: bold; font-size: 10px; }
    .fpr .note { color: #c0392b; font-size: 8.8px; line-height: 1.35; }
    .fpr .dj { font-family: 'DejaVu Sans', sans-serif; }
    .fpr .chk { font-family: 'DejaVu Sans', sans-serif; font-size: 14px; }
    .fpr .cand-total { height: 40px; }

    .fpr-decision-wrap { width: 100%; margin-top: 8px; page-break-inside: avoid; }
    .fpr-decision-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .fpr-decision-grid > tbody > tr > td { border: none; vertical-align: top; padding: 0; }
    .fpr-decision-left { width: 73%; padding-right: 10px !important; }
    .fpr-decision-right { width: 27%; }

    .fpr-box-table { width: 100%; border-collapse: collapse; table-layout: fixed; border: 1.5px solid #000; }
    .fpr-box-table th, .fpr-box-table td {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
        font-size: 9.5px;
    }
    .fpr-reason-body {
        height: 82px;
        text-align: center;
        vertical-align: middle !important;
        line-height: 1.35;
        padding: 6px 10px !important;
    }
    .fpr-approved-space {
        height: 40px;
        text-align: center;
        vertical-align: top !important;
        padding-top: 4px !important;
        font-size: 9px;
        line-height: 1.25;
    }
    .fpr-approved-role {
        text-align: center;
        font-size: 9px;
        font-weight: bold;
        padding: 2px 4px !important;
    }
    .fpr-final-wrap { width: 100%; margin-top: 8px; page-break-inside: avoid; }

    .fpr-bottom-sigs {
        width: 100%;
        margin-top: 10px;
        border-collapse: collapse;
        table-layout: fixed;
        page-break-inside: avoid;
    }
    .fpr-bottom-sigs td.sig-slot {
        width: 33.3333%;
        border: none;
        vertical-align: top;
        padding: 0 7px;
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
        height: 46px;
        text-align: center;
        vertical-align: top;
        padding: 5px 4px 2px 4px;
        font-size: 9.5px;
        line-height: 1.25;
        border-bottom: 1px solid #000;
    }
    .fpr-sig-card td.sig-card-role {
        text-align: center;
        padding: 3px 4px;
        font-weight: bold;
        font-size: 9.5px;
    }

    /* ═══ HALAMAN 3: PRICE COMPARISON ═══ */
    .pc-title {
        text-align: center;
        font-size: 13px;
        font-weight: bold;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        margin: 0 0 10px 0;
    }
    .pc-table { width: 100%; border-collapse: collapse; font-size: 9.5px; }
    .pc-table th, .pc-table td { border: 1px solid #000; padding: 4px 6px; vertical-align: middle; }
    .pc-table thead th { text-align: center; font-weight: bold; font-size: 10px; padding: 5px 6px; background-color: #ffffff; }
    .pc-empty-corner { border-left: none !important; border-bottom: none !important; background: transparent !important; }
    .pc-item-col { text-align: left; }
    .pc-qty-col { text-align: center; white-space: nowrap; }
    .pc-price-rp { border-right: none !important; text-align: left; width: 22px; padding-right: 2px !important; white-space: nowrap; }
    .pc-price-val { border-left: none !important; text-align: right; padding-left: 2px !important; white-space: nowrap; }
    .pc-summary-label { font-weight: bold; text-align: left; vertical-align: middle; line-height: 1.25; }
    .pc-summary-val { font-weight: bold; }

    /* ═══ LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR TERPILIH ═══ */
    .att-header-table {
        width: 100%;
        border-collapse: collapse;
        border-bottom: 1.5px solid #111827;
        margin-bottom: 10px;
    }
    .att-header-table td { border: none; padding: 0 0 6px 0; vertical-align: top; }
    .att-doc-title {
        margin: 0 0 3px 0;
        font-size: 13px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #111827;
    }
    .att-doc-meta { font-size: 9.5px; color: #374151; line-height: 1.35; }
    .att-grid-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 10px 10px;
        margin: -10px;
        table-layout: fixed;
    }
    .att-grid-row { page-break-inside: avoid; }
    .att-cell {
        width: 50%;
        vertical-align: top;
        border: 1px solid #d1d5db;
        border-radius: 5px;
        padding: 6px 8px;
        background: #ffffff;
    }
    .att-cell.is-winner-evidence {
        border: 1.5px solid #059669;
        background: #f0fdf4;
    }
    .att-cell-empty { width: 50%; border: none; }
    .att-caption {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
        font-size: 9px;
        color: #4b5563;
    }
    .att-caption td { border: none; padding: 0; vertical-align: middle; }
    .winner-badge {
        display: inline-block;
        padding: 1.5px 6px;
        border-radius: 8px;
        background: #059669;
        color: #ffffff;
        font-size: 8px;
        font-weight: bold;
    }
    .att-img-wrap {
        width: 100%;
        height: 205px;
        text-align: center;
        vertical-align: middle;
    }
    .att-img-wrap img {
        max-width: 100%;
        max-height: 200px;
        width: auto;
        height: auto;
    }

    /* ═══ LAMPIRAN INVENTORY STOCK, DAILY INVENTORY & SUMMARY ═══ */
    .csum-title {
        text-align: center;
        font-size: 13px;
        font-weight: bold;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        margin: 0 0 6px 0;
    }
    .csum-subtitle {
        text-align: center;
        font-size: 10px;
        color: #374151;
        margin: -2px 0 10px 0;
        font-weight: bold;
    }
    .inv-table { width: 100%; border-collapse: collapse; font-size: 10px; color: #000; }
    .inv-table th, .inv-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: middle; }
    .inv-table thead th { background: #f3f4f6; font-weight: bold; text-align: center; }

    .daily-inventory-section {
        page: daily_landscape;
        width: 100%;
    }
    .daily-table {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
        font-size: 6.2px;
        line-height: 1.2;
        color: #000;
        margin-bottom: 8px;
    }
    .daily-table th, .daily-table td {
        border: 0.6px solid #000;
        padding: 2px 1px;
        text-align: center;
        vertical-align: middle;
        overflow: hidden;
        white-space: nowrap;
    }
    .daily-hdr-main { background: #1f4e78; color: #fff; font-weight: bold; }
    .daily-hdr-day  { background: #d9e1f2; font-weight: bold; }
    .col-u { background: #ddebf7; }
    .col-i { background: #fff2cc; }
    .col-s { background: #e2efda; font-weight: bold; }
    .daily-table .col-item {
        text-align: left;
        padding-left: 3px;
        padding-right: 2px;
    }
    .col-status-ok {
        background: #dcfce7;
        color: #15803d;
        font-weight: bold;
    }
    .col-status-ng {
        background: #fee2e2;
        color: #b91c1c;
        font-weight: bold;
    }

    .csum-table { width: 100%; border-collapse: collapse; font-size: 9px; color: #000; }
    .csum-table th, .csum-table td { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; }
    .csum-table thead th { background: #f3f4f6; font-weight: bold; text-align: center; }
    .csum-group { page-break-inside: avoid; }
</style>
</head>
<body>
@php
    $p = $procurement;

    if (! function_exists('pr_final_checkbox')) {
        function pr_final_checkbox(bool $checked, int $px = 15): string {
            if (function_exists('imagecreatetruecolor')) {
                $size  = 20;
                $img   = imagecreatetruecolor($size, $size);
                $white = imagecolorallocate($img, 255, 255, 255);
                $black = imagecolorallocate($img, 0, 0, 0);

                imagefill($img, 0, 0, $white);
                imagesetthickness($img, 2);
                imagerectangle($img, 1, 1, $size - 2, $size - 2, $black);

                if ($checked) {
                    imagesetthickness($img, 3);
                    imageline($img, 5, 10, 8, 14, $black);
                    imageline($img, 8, 14, 15, 6, $black);
                }

                ob_start();
                imagepng($img);
                $png = ob_get_clean();
                imagedestroy($img);

                return '<img src="data:image/png;base64,' . base64_encode($png) . '" width="' . $px . '" height="' . $px . '" alt="">';
            }

            return '<span class="chk">' . ($checked ? '&#9745;' : '&#9744;') . '</span>';
        }
    }

    $prDateRef = null;
    if (!empty($p['date'])) {
        try {
            $prDateRef = \Carbon\Carbon::parse($p['date']);
        } catch (\Throwable $e) {
            $prDateRef = null;
        }
    }
    $defaultPeriod  = $p['daily_period'] ?? ($prDateRef ? $prDateRef->format('Y-m') : now()->format('Y-m'));
    $selectedPeriod = request('daily_period', $defaultPeriod);
    if (!preg_match('/^\d{4}-\d{2}$/', (string) $selectedPeriod)) {
        $selectedPeriod = $defaultPeriod;
    }

    $resolvedDeptId   = $p['department_id'] ?? null;
    $resolvedDeptName = trim((string) ($p['division'] ?? ''));
    if (class_exists(\App\Models\Department::class)) {
        if (!$resolvedDeptId && $resolvedDeptName !== '') {
            $deptModel = \App\Models\Department::whereRaw('LOWER(TRIM(name)) = ?', [strtolower($resolvedDeptName)])->first();
            if ($deptModel) $resolvedDeptId = $deptModel->id;
        } elseif ($resolvedDeptId && $resolvedDeptName === '') {
            $deptModel = \App\Models\Department::find($resolvedDeptId);
            if ($deptModel) $resolvedDeptName = $deptModel->name;
        }
    }

    $pr1            = $pr1 ?? ($p['pr1'] ?? null);
    $vendors        = collect($p['vendors'] ?? [])->values();
    $winner         = $p['winner'] ?? null;
    $budget         = strtolower(trim((string) ($p['budget_type'] ?? '')));
    $allAttachments = collect($p['attachments'] ?? [])->values();

    $money    = fn ($n) => number_format((float) $n, 0, ',', '.');
    $taxLabel = fn ($v) => ((float) ($v['tax_ppn'] ?? 0)) > 0 ? 'Including Tax' : 'Exclude Tax';
    $vName    = fn ($v) => trim((string) (($v['company_name'] ?? '') ?: ($v['vendor_name'] ?? '')));

    $vendorRowsCol = $vendors->chunk(3);
    if ($vendorRowsCol->isEmpty()) $vendorRowsCol = collect([collect()]);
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
            $prItemName = strtolower(trim((string) (is_array($prItem) ? ($prItem['item_name'] ?? $prItem['name'] ?? '') : ($prItem->item_name ?? $prItem->name ?? ''))));
            $bestViIdx  = null;
            $bestScore  = 0;

            foreach ($vItems as $viIdx => $vi) {
                if (isset($usedVendorItemIndices[$viIdx])) continue;
                $viItemId = is_array($vi) ? ($vi['procurement_request_item_id'] ?? $vi['item_id'] ?? null) : ($vi->procurement_request_item_id ?? $vi->item_id ?? null);
                $viName   = strtolower(trim((string) (is_array($vi) ? ($vi['item_name'] ?? $vi['product_name'] ?? $vi['name'] ?? '') : ($vi->item_name ?? $vi->product_name ?? $vi->name ?? ''))));
                $score = 0;
                if ($prItemId !== null && $viItemId !== null && (int) $prItemId === (int) $viItemId) $score += 200;
                if ($prItemName !== '' && $viName !== '' && ($prItemName === $viName || str_contains($viName, $prItemName) || str_contains($prItemName, $viName))) $score += 120;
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
            $subtotal = is_array($matched) ? ($matched['subtotal'] ?? $matched['total_price'] ?? $matched['price'] ?? null) : ($matched->subtotal ?? $matched->total_price ?? $matched->price ?? null);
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
        return ['total_barang' => $totalBarang, 'extra_fee' => $extraFee, 'ppn' => $ppn, 'sub_total' => $subTotal];
    });

    $prItemsList           = $prItemsCol->all();
    $showPriceComparison   = count($prItemsList) > 1 && $comparisonVendorsCol->isNotEmpty();
    $comparisonVendorsList = $comparisonVendorsCol->all();
    $vendorSummariesList   = $vendorSummariesCol->all();

    $isConsumablePr = !empty($p['is_consumable'])
        || str_contains(strtoupper((string) ($p['no'] ?? '')), 'CONS')
        || str_contains(strtoupper((string) ($p['pr_awal_no'] ?? '')), 'CONS')
        || strtolower(trim((string) ($p['source'] ?? ''))) === 'consumable';

    $rawCustomSigs = $p['custom_signatures'] ?? $p['custom_signatures_json'] ?? [];
    if (is_string($rawCustomSigs) && trim($rawCustomSigs) !== '') {
        $decodedCustom = json_decode($rawCustomSigs, true);
        $rawCustomSigs = is_array($decodedCustom) ? $decodedCustom : [];
    } elseif ($rawCustomSigs instanceof \Illuminate\Support\Collection) {
        $rawCustomSigs = $rawCustomSigs->toArray();
    }
    $customList = collect(is_array($rawCustomSigs) ? $rawCustomSigs : [])->filter(fn ($s) => is_array($s) && (!isset($s['enabled']) || $s['enabled']))->values();
    $findByRole = function (array $keywords) use ($customList): ?array {
        foreach ($customList as $s) {
            $role = strtolower(trim((string) ($s['role'] ?? $s['position'] ?? '')));
            foreach ($keywords as $kw) {
                if ($kw !== '' && str_contains($role, $kw)) return $s;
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
    $usedSigKeys = collect([$opsSig, $cooSig, $hrgaSig, $accSig, $cfoSig, $ceoSig])->filter()->map(fn ($s) => strtolower(trim((string) ($s['name'] ?? '')) . '|' . trim((string) ($s['role'] ?? $s['position'] ?? ''))))->values();
    $extraSelected = $customList->filter(fn ($s) => !$usedSigKeys->contains(strtolower(trim((string) ($s['name'] ?? '')) . '|' . trim((string) ($s['role'] ?? $s['position'] ?? '')))))->values();

    $topSignatures = [
        ['role' => 'Ops. MGR', 'name' => trim((string) ($opsSig['name'] ?? $p['ops_mgr_name'] ?? $p['ops_manager_name'] ?? '')), 'approved' => !empty($p['is_final_ops_approved'])],
        ['role' => 'COO', 'name' => trim((string) ($cooSig['name'] ?? $p['coo_name'] ?? '')), 'approved' => !empty($p['is_final_coo_approved'])],
    ];
    if ($isConsumablePr || $hrgaSig) {
        $topSignatures[] = ['role' => trim((string) ($hrgaSig['role'] ?? $hrgaSig['position'] ?? 'HRGA')) ?: 'HRGA', 'name' => trim((string) ($hrgaSig['name'] ?? '')), 'approved' => !empty($p['is_final_hrga_approved'])];
    }
    $bottomSignatures = [
        ['role' => 'Accounting MGR', 'name' => trim((string) ($accSig['name'] ?? $p['accounting_mgr_name'] ?? '')), 'approved' => !empty($p['is_accounting_approved'])],
        ['role' => 'CFO', 'name' => trim((string) ($cfoSig['name'] ?? $p['cfo_name'] ?? '')), 'approved' => !empty($p['is_cfo_approved'])],
        ['role' => 'CEO', 'name' => trim((string) ($ceoSig['name'] ?? $p['ceo_name'] ?? '')), 'approved' => !empty($p['is_ceo_approved'])],
    ];
    foreach ($extraSelected as $ex) {
        $bottomSignatures[] = ['role' => trim((string) ($ex['role'] ?? $ex['position'] ?? 'Signer')) ?: 'Signer', 'name' => trim((string) ($ex['name'] ?? '')), 'approved' => false];
    }
    $topCount     = count($topSignatures);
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

    $winnerId    = is_array($winner) ? ($winner['id'] ?? null) : ($winner->id ?? null);
    $winnerLabel = $winner ? $vName($winner) : '';
    $attachments = $winner
        ? $allAttachments->filter(function ($a) use ($winnerId) {
            $vid = is_array($a) ? ($a['procurement_vendor_id'] ?? $a['vendor_id'] ?? null) : ($a->procurement_vendor_id ?? $a->vendor_id ?? null);
            return $winnerId === null || $vid === null || (string) $vid === (string) $winnerId;
        })->values()
        : $allAttachments;

    $resolvePdfImage = function ($att): ?string {
        if (!$att) return null;
        $dataUri = is_array($att) ? ($att['data_uri'] ?? '') : ($att->data_uri ?? '');
        if ($dataUri !== '') return (string) $dataUri;
        $path   = ltrim((string) (is_array($att) ? ($att['file_path'] ?? '') : ($att->file_path ?? '')), '/');
        $disk   = (string) (is_array($att) ? ($att['disk'] ?? '') : ($att->disk ?? '')) ?: 'r2';
        $rawUrl = (string) (is_array($att) ? ($att['public_url'] ?? $att['image_url'] ?? $att['url'] ?? '') : ($att->public_url ?? $att->image_url ?? $att->url ?? ''));
        $binary = null;
        if ($path !== '' && config("filesystems.disks.{$disk}")) {
            try {
                if (\Illuminate\Support\Facades\Storage::disk($disk)->exists($path)) {
                    $binary = \Illuminate\Support\Facades\Storage::disk($disk)->get($path);
                }
            } catch (\Throwable $e) {}
        }
        if ($binary === null && preg_match('#^https?://#i', $rawUrl)) {
            try {
                $resp = \Illuminate\Support\Facades\Http::timeout(8)->get($rawUrl);
                if ($resp->successful()) $binary = $resp->body();
            } catch (\Throwable $e) {}
        }
        if (!$binary) return null;
        $ext = strtolower(pathinfo($path ?: $rawUrl, PATHINFO_EXTENSION));
        $mime = match ($ext) { 'png' => 'image/png', 'gif' => 'image/gif', default => 'image/jpeg' };
        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    };

    $evidenceRowsList = [];
    for ($i = 0; $i < $attachments->count(); $i += 2) {
        $evidenceRowsList[] = [
            'left'  => $attachments->get($i) ? ['item' => $attachments->get($i), 'label' => 'Bukti #' . ($i + 1)] : null,
            'right' => $attachments->get($i + 1) ? ['item' => $attachments->get($i + 1), 'label' => 'Bukti #' . ($i + 2)] : null,
        ];
    }
    $hasEvidence     = count($evidenceRowsList) > 0;
    $attachmentCount = $attachments->count();
    $evidencePages   = array_chunk($evidenceRowsList, 2);

    $refDate     = \Carbon\Carbon::createFromFormat('Y-m', $selectedPeriod);
    $dailyMonth  = $p['daily_inventory_month'] ?? $refDate->translatedFormat('F Y');
    $daysInMonth = (int) ($p['daily_inventory_days'] ?? $refDate->daysInMonth);
    $startM      = $refDate->copy()->startOfMonth();
    $endM        = $refDate->copy()->endOfMonth();

    $inventoryStocks = collect($p['inventory_stocks'] ?? $p['stock_attachments'] ?? [])->values();
    $dailyInventory  = collect($p['daily_inventory'] ?? [])->values();

    $hasValidDeliveryDate = function ($grp): bool {
        if (!empty($grp['is_delivered'])) return true;
        $d = trim((string) ($grp['delivery_date'] ?? ''));
        return $d !== '' && $d !== '-' && strtolower($d) !== 'pending';
    };
    $consumableSummary = collect($p['consumable_summary'] ?? [])->filter(fn ($grp) => $hasValidDeliveryDate($grp))->values();

    $renderMode = $pdfSection ?? 'all';
    $showBefore = in_array($renderMode, ['all', 'portrait_before_daily', 'portrait'], true);
    $showDaily  = in_array($renderMode, ['all', 'daily_landscape'], true);
    $showAfter  = in_array($renderMode, ['all', 'portrait_after_daily', 'portrait'], true);
@endphp

@if($showBefore)
    @if(!empty($pr1) && is_array($pr1))
        <div class="sheet">
            @if(!empty($isDraft1) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
            <table class="pr1-table">
                <tr><td colspan="4" class="pr1-title">Procurement Request Form (Initial / PR 1)</td></tr>
                <tr><td colspan="4" class="pr1-no">No. &nbsp;&nbsp; {{ $pr1['no'] ?? ($p['pr_awal_no'] ?? '') }}</td></tr>
                <tr>
                    <td style="width:18%;"><strong>DATE</strong></td>
                    <td style="width:32%;">{{ $pr1['date'] ?? ($p['date'] ?? '') }}</td>
                    <td style="width:18%;"><strong>DIVISION</strong></td>
                    <td style="width:32%;">{{ $pr1['division'] ?? ($p['division'] ?? '') }}</td>
                </tr>
                <tr>
                    <td><strong>REQUEST BY</strong></td>
                    <td>{{ $pr1['request_by'] ?? ($p['request_by'] ?? '') }}</td>
                    <td><strong>PREPARED BY</strong></td>
                    <td>{{ $pr1['prepared_by'] ?? ($p['prepared_by'] ?? '') }}</td>
                </tr>
                <tr>
                    <td><strong>DESCRIPTIONS</strong></td>
                    <td colspan="3">{{ $pr1['description'] ?? ($p['description'] ?? '') }}</td>
                </tr>
                <tr><td colspan="4" class="pr1-hdr">Initial Items</td></tr>
                @foreach(collect($pr1['items'] ?? $prItemsList) as $idx => $pi)
                    <tr>
                        <td style="text-align:center;">{{ $idx + 1 }}</td>
                        <td colspan="2">{{ is_array($pi) ? ($pi['item_name'] ?? $pi['name'] ?? '-') : ($pi->item_name ?? '-') }}</td>
                        <td style="text-align:center;">{{ is_array($pi) ? ($pi['quantity'] ?? 1) : ($pi->quantity ?? 1) }} {{ is_array($pi) ? ($pi['unit'] ?? '') : ($pi->unit ?? '') }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="sheet fpr {{ (!empty($pr1) && is_array($pr1)) ? 'page-break' : '' }}">
        @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
        <table class="main-table">
            <colgroup>@for($i = 0; $i < 12; $i++)<col style="width: 8.3333%;">@endfor</colgroup>
            <tr><td colspan="12" class="title-cell"><span class="bold-underline-title">Procurement Request form</span></td></tr>
            <tr><td colspan="12" class="no-cell"><strong>No.</strong> &nbsp;&nbsp;&nbsp;&nbsp; <strong>{{ $p['no'] ?? '' }}</strong></td></tr>
            <tr>
                <td colspan="2" class="label-col">DATE</td><td colspan="4">{{ $p['date'] ?? '' }}</td>
                <td colspan="2" rowspan="3" class="center">Budget<br>Issue</td>
                <td colspan="2" class="center">Budgeted</td><td colspan="2" class="center">Non<br>Budgeted</td>
            </tr>
            <tr>
                <td colspan="2" class="label-col">REQUEST BY</td><td colspan="4">{{ $p['request_by'] ?? '' }}</td>
                <td colspan="2" rowspan="2" class="center">{!! pr_final_checkbox($budget === 'budgeted', 15) !!}</td>
                <td colspan="2" rowspan="2" class="center">{!! pr_final_checkbox($budget === 'non budgeted', 15) !!}</td>
            </tr>
            <tr><td colspan="2" class="label-col">DIVISION</td><td colspan="4">{{ $p['division'] ?? '' }}</td></tr>
            <tr><td colspan="2" class="label-col">PREPARED BY</td><td colspan="10">{{ $p['prepared_by'] ?? '' }}</td></tr>
            <tr><td colspan="2" class="label-col">DESCRIPTIONS</td><td colspan="10">{{ $p['description'] ?? '' }}</td></tr>
            <tr><td colspan="12" class="sub dj">&bull; Candidates of suppliers</td></tr>
            @foreach($vendorRowsList as $row)
                @php $cells = $row->values()->all(); @endphp
                <tr>@for($i = 0; $i < 3; $i++)<td colspan="4" class="center">Company name</td>@endfor</tr>
                <tr>@for($i = 0; $i < 3; $i++)@php $v = $cells[$i] ?? null; @endphp<td colspan="4" class="center bold">{{ $v ? $vName($v) : '' }}</td>@endfor</tr>
                <tr>@for($i = 0; $i < 3; $i++)<td colspan="4" class="center">TOTAL price</td>@endfor</tr>
                <tr>@for($i = 0; $i < 3; $i++)@php $v = $cells[$i] ?? null; @endphp<td colspan="4" class="center cand-total">@if($v)<strong>Total : {{ $money($v['total_price'] ?? 0) }}</strong><br><strong>{{ $taxLabel($v) }}</strong>@endif</td>@endfor</tr>
            @endforeach
        </table>

        <div class="fpr-decision-wrap">
            <table class="fpr-decision-grid">
                <tr>
                    <td class="fpr-decision-left">
                        <table class="fpr-box-table">
                            <tr><th colspan="2" class="hdr">Decision by Operation group</th></tr>
                            <tr><th style="width:55%;">Vendor/Supplier name</th><th style="width:45%;">Total Price</th></tr>
                            <tr>
                                <td style="height:50px;" class="center bold">{{ $winner ? $vName($winner) : '-' }}</td>
                                <td style="height:50px;" class="center">@if($winner)<strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br><strong>{{ $taxLabel($winner) }}</strong>@else - @endif</td>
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
                                    <tr><td class="fpr-approved-space">@if($sig['name'] !== '')<div>{{ $sig['name'] }}</div>@endif @if($isSigApproved($sig))<div class="sig-ok">[ APPROVED ]</div>@endif</td></tr>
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
                <tr><th style="width:55%;">Vendor/Supplier name</th><th style="width:45%;">Total Price</th></tr>
                <tr>
                    <td style="height:46px;" class="center bold">{{ $winner ? $vName($winner) : '-' }}</td>
                    <td style="height:46px;" class="center">@if($winner)<strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br><strong>{{ $taxLabel($winner) }}</strong>@else - @endif</td>
                </tr>
            </table>
        </div>

        @foreach($bottomChunks as $chunk)
            <table class="fpr-bottom-sigs">
                <tr>
                    @foreach($chunk as $sig)
                        <td class="sig-slot">
                            <table class="fpr-sig-card">
                                <tr><td class="sig-card-space">@if($sig['name'] !== '')<div>{{ $sig['name'] }}</div>@endif @if($isSigApproved($sig))<div class="sig-ok">[ APPROVED ]</div>@endif</td></tr>
                                <tr><td class="sig-card-role">{{ $sig['role'] }}</td></tr>
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
        @endforeach
    </div>

    @if($showPriceComparison)
        <div class="sheet price-comparison-section page-break">
            @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
            <h2 class="pc-title">PRICE COMPARISON</h2>
            <table class="pc-table">
                <thead>
                    <tr>
                        <th style="width:38%;">Items</th><th style="width:14%;">QTY</th>
                        @foreach($comparisonVendorsList as $cv)<th colspan="2">{{ $cv['name'] }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($prItemsList as $idx => $item)
                        <tr>
                            <td class="pc-item-col">{{ $idx + 1 }}. {{ is_array($item) ? ($item['item_name'] ?? '-') : ($item->item_name ?? '-') }}</td>
                            <td class="pc-qty-col">{{ is_array($item) ? ($item['quantity'] ?? '') : ($item->quantity ?? '') }}</td>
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
                        @foreach($vendorSummariesList as $sum)<td class="pc-price-rp pc-summary-val">Rp</td><td class="pc-price-val pc-summary-val">{{ $sum['total_barang'] > 0 ? $money($sum['total_barang']) : '-' }}</td>@endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">Delivery Fee, Admin Fee,<br>Diskon Fee</td>
                        @foreach($vendorSummariesList as $sum)<td class="pc-price-rp pc-summary-val">Rp</td><td class="pc-price-val pc-summary-val">{{ $sum['extra_fee'] != 0 ? $money($sum['extra_fee']) : '-' }}</td>@endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">PPN</td>
                        @foreach($vendorSummariesList as $sum)<td class="pc-price-rp pc-summary-val">Rp</td><td class="pc-price-val pc-summary-val">{{ $sum['ppn'] > 0 ? $money($sum['ppn']) : '-' }}</td>@endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">Sub Total</td>
                        @foreach($vendorSummariesList as $sum)<td class="pc-price-rp pc-summary-val">Rp</td><td class="pc-price-val pc-summary-val">{{ $sum['sub_total'] > 0 ? $money($sum['sub_total']) : '-' }}</td>@endforeach
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if($hasEvidence)
        @foreach($evidencePages as $pageIdx => $pageRows)
            <div class="sheet attachment-section page-break">
                @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
                <table class="att-header-table">
                    <tr>
                        <td>
                            <div class="att-doc-title">LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR TERPILIH</div>
                            <div class="att-doc-meta"><strong>PR Final:</strong> {{ $p['no'] ?? '-' }}</div>
                        </td>
                        <td class="att-doc-meta" style="text-align:right;"><strong>Jumlah Lampiran:</strong> {{ $attachmentCount }}</td>
                    </tr>
                </table>
                <table class="att-grid-table">
                    @foreach($pageRows as $row)
                        <tr class="att-grid-row">
                            @foreach(['left', 'right'] as $side)
                                @php $cell = $row[$side] ?? null; $imgSrc = $cell ? $resolvePdfImage($cell['item']) : null; @endphp
                                @if($cell)
                                    <td class="att-cell {{ $winner ? 'is-winner-evidence' : '' }}">
                                        <div class="att-img-wrap">@if($imgSrc)<img src="{{ $imgSrc }}" alt="">@endif</div>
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

    @if($isConsumablePr && $inventoryStocks->isNotEmpty())
        <div class="sheet inventory-stock-section page-break">
            @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
            <h2 class="csum-title">LAMPIRAN INVENTORY STOCK</h2>
            <div class="csum-subtitle">Departemen: {{ $resolvedDeptName !== '' ? $resolvedDeptName : '-' }} | Periode: {{ $dailyMonth }}</div>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th style="width:5%;">No</th><th style="width:34%;">Consumable item</th><th style="width:9%;">Unit</th>
                        <th style="width:11%;">Min Stock</th><th style="width:11%;">Last Stock</th><th style="width:15%;">REQUIRED TIME</th><th style="width:15%;">REMARKS</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($inventoryStocks as $idx => $inv)
                        @php $minVal = (float) ($inv['min_stock'] ?? 0); $lastVal = (float) ($inv['last_stock'] ?? 0); $remarks = $inv['remarks'] ?? ($lastVal <= $minVal ? 'Need to buy' : 'Still OK'); @endphp
                        <tr>
                            <td style="text-align:center;">{{ $idx + 1 }}</td>
                            <td>{{ $inv['item_name'] ?? '-' }}</td>
                            <td style="text-align:center;">{{ $inv['unit'] ?? '-' }}</td>
                            <td style="text-align:center;">{{ $minVal + 0 }}</td>
                            <td style="text-align:center;">{{ $lastVal + 0 }}</td>
                            <td style="text-align:center;">{{ $inv['required_months'] ?? 1 }}</td>
                            <td style="text-align:center; font-weight:bold;">{{ $remarks }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif

@if($showDaily && $isConsumablePr && $dailyInventory->isNotEmpty())
    @php
        $dayRanges = [
            ['start' => 1,  'end' => min(16, $daysInMonth), 'show_summary' => false],
            ['start' => 17, 'end' => $daysInMonth,          'show_summary' => true],
        ];
        $minStockMap = collect($inventoryStocks ?? [])->mapWithKeys(fn ($inv) => [strtolower(trim((string) ($inv['item_name'] ?? ''))) => (float) ($inv['min_stock'] ?? 0)]);
    @endphp
    <div class="sheet daily-inventory-section {{ $renderMode === 'all' ? 'page-break' : '' }}">
        @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
        <h2 class="csum-title">DAILY CONSUMABLE INVENTORY — {{ strtoupper($dailyMonth) }}</h2>
        <div class="csum-subtitle">Departemen: {{ $resolvedDeptName !== '' ? $resolvedDeptName : '-' }}</div>

        @foreach($dayRanges as $range)
            @if($range['start'] <= $range['end'])
                @php
                    $rangeDays  = max($range['end'] - $range['start'] + 1, 1);
                    $fixedPct   = $range['show_summary'] ? (2.2 + 13.0 + 3.8 + 4.0 + 3.0 + 3.0 + 3.6 + 3.4) : (2.4 + 14.5 + 4.4 + 4.6);
                    $dayGroupW  = round((100.0 - $fixedPct) / $rangeDays, 4);
                    $singleDayW = round($dayGroupW / 3, 4);
                @endphp
                <table class="daily-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="daily-hdr-main" style="width:{{ $range['show_summary'] ? '2.2%' : '2.4%' }};">No</th>
                            <th rowspan="2" class="daily-hdr-main" style="width:{{ $range['show_summary'] ? '13.0%' : '14.5%' }};">Consumable Item</th>
                            <th rowspan="2" class="daily-hdr-main" style="width:{{ $range['show_summary'] ? '3.8%' : '4.4%' }};">Unit</th>
                            <th rowspan="2" class="daily-hdr-main" style="width:{{ $range['show_summary'] ? '4.0%' : '4.6%' }};">Prev.<br>Stock</th>
                            @for($d = $range['start']; $d <= $range['end']; $d++)
                                <th colspan="3" class="daily-hdr-day" style="width:{{ $dayGroupW }}%;">{{ $d }}</th>
                            @endfor
                            @if($range['show_summary'])
                                <th rowspan="2" class="daily-hdr-main" style="width:3.0%;">Tot<br>U</th>
                                <th rowspan="2" class="daily-hdr-main" style="width:3.0%;">Tot<br>I</th>
                                <th rowspan="2" class="daily-hdr-main" style="width:3.6%;">Last<br>Stock</th>
                                <th rowspan="2" class="daily-hdr-main" style="width:3.4%;">Status</th>
                            @endif
                        </tr>
                        <tr>
                            @for($d = $range['start']; $d <= $range['end']; $d++)
                                <th class="col-u" style="width:{{ $singleDayW }}%;">U</th>
                                <th class="col-i" style="width:{{ $singleDayW }}%;">I</th>
                                <th class="col-s" style="width:{{ $singleDayW }}%;">S</th>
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
                                <td class="col-item" title="{{ $row['item_name'] ?? '-' }}">{{ \Illuminate\Support\Str::limit($row['item_name'] ?? '-', 26) }}</td>
                                <td>{{ $row['unit'] ?? '-' }}</td>
                                <td style="font-weight:bold;">{{ (float) ($row['prev_stock'] ?? 0) + 0 }}</td>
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
                                    <td style="font-weight:bold;">{{ (float) ($row['total_u'] ?? 0) + 0 }}</td>
                                    <td style="font-weight:bold;">{{ (float) ($row['total_i'] ?? 0) + 0 }}</td>
                                    <td style="font-weight:bold;">{{ $lastStock + 0 }}</td>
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

@if($showAfter && $isConsumablePr)
    <div class="sheet consumable-summary-section {{ $renderMode === 'all' ? 'page-break' : '' }}">
        @if(!empty($isDraft2) || !empty($isDraft))<div class="watermark">DRAFT</div>@endif
        <h2 class="csum-title">SUMMARY PURCHASE CONSUMABLE OPERATION</h2>
        @if($consumableSummary->isEmpty())
            <p style="text-align:center; color:#6b7280; font-style:italic; margin-top:40px;">Belum ada pembelian consumable dengan delivery date terisi.</p>
        @else
            <table class="csum-table">
                <thead>
                    <tr>
                        <th style="width:13%;">Number PR / Request Date</th><th style="width:27%;">Item</th><th style="width:11%;">Divisi</th>
                        <th style="width:9%;">Qty</th><th style="width:12%;">PIC</th><th style="width:8%;">Procurement Date</th>
                        <th style="width:8%;">Date of Order</th><th style="width:7%;">Delivery Date</th><th style="width:5%;">Days</th>
                    </tr>
                </thead>
                @foreach($consumableSummary as $grp)
                    @php $grpItems = $grp['items'] ?? []; $rowspan = max(count($grpItems), 1); @endphp
                    <tbody class="csum-group">
                        @foreach($grpItems as $i => $it)
                            <tr>
                                @if($i === 0)<td rowspan="{{ $rowspan }}"><strong>{{ $grp['pr_no'] ?? '-' }}</strong><br>{{ $grp['pr_date'] ?? '-' }}</td>@endif
                                <td>{{ $it['item_name'] ?? '-' }}</td>
                                @if($i === 0)<td rowspan="{{ $rowspan }}" style="text-align:center; font-weight:bold;">{{ $grp['division'] ?? '-' }}</td>@endif
                                <td style="text-align:center;">{{ ($it['qty'] ?? 0) + 0 }} {{ $it['unit'] ?? '' }}</td>
                                @if($i === 0)
                                    <td rowspan="{{ $rowspan }}" style="text-align:center;">{{ $grp['pic'] ?? '-' }}</td>
                                    <td rowspan="{{ $rowspan }}" style="text-align:center;">{{ $grp['procurement_date'] ?? '-' }}</td>
                                    <td rowspan="{{ $rowspan }}" style="text-align:center;">{{ $grp['order_date'] ?? '-' }}</td>
                                    <td rowspan="{{ $rowspan }}" style="text-align:center;">{{ $grp['delivery_date'] ?? '-' }}</td>
                                    <td rowspan="{{ $rowspan }}" style="text-align:center; font-weight:bold;">{{ $grp['lead_time_days'] ?? '-' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        @endif
    </div>
@endif
</body>
</html>