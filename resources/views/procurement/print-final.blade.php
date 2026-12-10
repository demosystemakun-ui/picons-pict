{{-- resources/views/procurement/print-final.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Procurement Request Form (Final) — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: a4 portrait;
        margin: 10mm 12mm 8mm 12mm;
    }

    *, *::before, *::after { box-sizing: border-box; -webkit-box-sizing: border-box; }

    html, body {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        color: #000;
        margin: 0;
        padding: 0;
        background: #fff;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    /* ═══ CSS WATERMARK DRAFT ═══ */
    .watermark {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-45deg);
        font-size: 150px;
        font-weight: 900;
        color: rgba(200, 200, 200, 0.35);
        z-index: 9999;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        font-family: sans-serif;
        letter-spacing: 5px;
    }

    .sheet {
        width: 100%;
        max-width: 186mm;
        margin: 0 auto;
        background: #fff;
        padding: 0;
        position: relative;
        font-size: 11px;
    }
    body .fpr .bold-underline-title { font-size: 2.1em; }

    /* ═══ LAMPIRAN 1: PRICE COMPARISON (REKAP HARGA BARANG PER VENDOR) ═══ */
    .price-comparison-section {
        page-break-before: always;
        break-before: page;
        width: 100%;
        margin-top: 24px;
        font-family: Arial, Helvetica, sans-serif;
        color: #000;
    }
    .pc-title {
        text-align: center;
        font-size: 14px;
        font-weight: bold;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        margin: 0 0 10px 0;
    }
    .pc-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 10px;
    }
    .pc-table th,
    .pc-table td {
        border: 1px solid #000;
        padding: 4px 7px;
        vertical-align: middle;
    }
    .pc-table thead th {
        text-align: center;
        font-weight: bold;
        font-size: 11px;
        padding: 5px 7px;
        background-color: #ffffff;
    }
    .pc-empty-corner {
        border-left: none !important;
        border-bottom: none !important;
        background: transparent !important;
    }
    .pc-item-col {
        text-align: left;
    }
    .pc-qty-col {
        text-align: center;
        white-space: nowrap;
    }
    .pc-price-rp {
        border-right: none !important;
        text-align: left;
        width: 24px;
        padding-right: 2px !important;
        white-space: nowrap;
    }
    .pc-price-val {
        border-left: none !important;
        text-align: right;
        padding-left: 2px !important;
        white-space: nowrap;
    }
    .pc-summary-label {
        font-weight: bold;
        text-align: left;
        vertical-align: middle;
        line-height: 1.25;
    }
    .pc-summary-val {
        font-weight: bold;
    }

    /* ═══ LAMPIRAN 2: BUKTI SCREENSHOT HARGA VENDOR (GRID 2 KOLOM + SAW) ═══ */
    .attachment-section {
        page-break-before: always;
        break-before: page;
        width: 100%;
        margin-top: 24px;
        font-family: Arial, Helvetica, sans-serif;
        color: #111827;
    }
    .doc-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        border-bottom: 1.5px solid #111827;
        padding-bottom: 6px;
        margin-bottom: 12px;
    }
    .doc-title {
        margin: 0 0 3px;
        font-size: 14px;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: uppercase;
    }
    .doc-meta {
        font-size: 10px;
        color: #374151;
        line-height: 1.35;
    }
    .pair-rows {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .pair-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        align-items: stretch;
        page-break-inside: avoid;
        break-inside: avoid;
    }
    .evidence-box {
        border: 1px solid #d1d5db;
        border-radius: 6px;
        padding: 6px 8px;
        background: #ffffff;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .evidence-box.is-saw-selected {
        border: 1.5px solid #059669;
        background: #f0fdf4;
    }
    .evidence-caption {
        font-size: 9.5px;
        font-weight: 600;
        color: #4b5563;
        margin-bottom: 5px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 6px;
    }
    .caption-left {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        flex-wrap: wrap;
    }
    .saw-check-badge {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        padding: 1.5px 6px;
        border-radius: 9999px;
        background: #059669;
        color: #ffffff;
        font-size: 9px;
        font-weight: 700;
        line-height: 1.1;
    }
    .shot-cell {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        height: 185px;
        overflow: hidden;
    }
    .shot-cell img {
        max-width: 100%;
        max-height: 180px;
        width: auto;
        height: auto;
        object-fit: contain;
    }

    @media print {
        html, body { background: #fff; }
        .sheet { box-shadow: none; margin: 0 auto; width: 100%; max-width: none; }
        .price-comparison-section,
        .attachment-section { margin-top: 0; }
    }

    @media screen {
        body { background-color: #f1f5f9; padding: 20px 0; }
        .sheet { padding: 10mm 12mm; box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1); }
    }
</style>
</head>
<body>

@if(isset($isDraft) && $isDraft)
    <div class="watermark">DRAFT</div>
@endif

<div class="sheet">
    @php
    $mode = 'print';

    if (! function_exists('pr_final_checkbox')) {
        function pr_final_checkbox(bool $checked, string $mode = 'print', int $px = 16): string {
            if ($mode === 'pdf' && function_exists('imagecreatetruecolor')) {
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

    $p           = $procurement;
    $vendors     = collect($p['vendors'] ?? [])->values();
    $winner      = $p['winner'] ?? null;
    $budget      = strtolower(trim((string) ($p['budget_type'] ?? '')));
    $attachments = collect($p['attachments'] ?? [])->values();

    $money    = fn ($n) => number_format((float) $n, 0, ',', '.');
    $taxLabel = fn ($v) => ((float) ($v['tax_ppn'] ?? 0)) > 0 ? 'Including Tax' : 'Exclude Tax';
    $vName    = fn ($v) => trim((string) (($v['company_name'] ?? '') ?: ($v['vendor_name'] ?? '')));

    $vendorRows = $vendors->chunk(3);
    if ($vendorRows->isEmpty()) {
        $vendorRows = collect([collect()]);
    }

    /* ═══ PENYUSUN DATA REKAP PRICE COMPARISON PER ITEM & VENDOR ═══ */
    $prItems = collect($p['items'] ?? [])->values();

    $comparisonVendors = $vendors->map(function ($v) use ($vName) {
        $vItems = collect($v['items'] ?? $v['vendor_items'] ?? $v['prices'] ?? []);

        return [
            'id'           => $v['id'] ?? null,
            'name'         => $vName($v) ?: 'Vendor',
            'items'        => $vItems,
            'items_total'  => (float) ($v['subtotal'] ?? $v['total_before_tax'] ?? 0),
            'extra_fee'    => (float) ($v['shipping_cost'] ?? 0)
                            - (float) ($v['discount_voucher'] ?? 0),
            'tax_ppn'      => (float) ($v['tax_ppn'] ?? 0),
            'total_price'  => (float) ($v['total_price'] ?? 0),
        ];
    })->values();

    if ($prItems->isEmpty() && $comparisonVendors->isNotEmpty()) {
        $prItems = collect($comparisonVendors->first()['items'] ?? [])->map(fn ($vi, $idx) => [
            'id'        => $vi['procurement_request_item_id'] ?? $vi['item_id'] ?? ($idx + 1),
            'item_name' => $vi['item_name'] ?? $vi['product_name'] ?? $vi['name'] ?? '-',
            'quantity'  => $vi['quantity'] ?? $vi['qty'] ?? '',
            'unit'      => $vi['unit'] ?? '',
        ])->values();
    }

    $findVendorItemPrice = function (array $vendorData, $item, int $rowIndex): ?float {
        $vItems = $vendorData['items'];
        if ($vItems->isEmpty()) {
            return null;
        }

        $itemId   = is_array($item) ? ($item['id'] ?? null) : ($item->id ?? null);
        $itemName = strtolower(trim((string) (is_array($item) ? ($item['item_name'] ?? $item['name'] ?? '') : ($item->item_name ?? $item->name ?? ''))));

        $matched = $vItems->first(function ($vi) use ($itemId) {
            $viItemId = is_array($vi)
                ? ($vi['procurement_request_item_id'] ?? $vi['item_id'] ?? null)
                : ($vi->procurement_request_item_id ?? $vi->item_id ?? null);
            return $itemId !== null && $viItemId !== null && (int) $viItemId === (int) $itemId;
        });

        if (!$matched && $itemName !== '') {
            $matched = $vItems->first(function ($vi) use ($itemName) {
                $viName = strtolower(trim((string) (is_array($vi) ? ($vi['item_name'] ?? $vi['product_name'] ?? $vi['name'] ?? '') : ($vi->item_name ?? $vi->product_name ?? $vi->name ?? ''))));
                return $viName === $itemName;
            });
        }

        if (!$matched) {
            $matched = $vItems->values()->get($rowIndex);
        }

        if (!$matched) {
            return null;
        }

        $subtotal = is_array($matched)
            ? ($matched['subtotal'] ?? $matched['total_price'] ?? $matched['price'] ?? null)
            : ($matched->subtotal ?? $matched->total_price ?? $matched->price ?? null);

        return $subtotal !== null ? (float) $subtotal : null;
    };

    $vendorSummaries = $comparisonVendors->map(function ($vData) use ($prItems, $findVendorItemPrice) {
        $sumItems = 0;
        foreach ($prItems as $idx => $it) {
            $price = $findVendorItemPrice($vData, $it, $idx);
            if ($price !== null) {
                $sumItems += $price;
            }
        }

        $totalBarang = $sumItems > 0 ? $sumItems : $vData['items_total'];
        $extraFee    = $vData['extra_fee'];
        $ppn         = $vData['tax_ppn'];
        $subTotal    = $vData['total_price'] > 0
            ? $vData['total_price']
            : ($totalBarang + $extraFee + $ppn);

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

    $topSignatures    = $p['signatures'] ?? [];
    $bottomSignatures = $p['bottom_signatures'] ?? [];

    /* ═══ HELPER CEK STATUS APPROVED PER KOLOM TTD ═══ */
    $isSigApproved = function (array $sig) use ($p): bool {
        if (!empty($sig['approved'])) {
            return true;
        }
        $role = strtolower(trim((string) ($sig['role'] ?? '')));
        return match (true) {
            str_contains($role, 'ops')        => !empty($p['is_final_ops_approved']),
            str_contains($role, 'fem')        => !empty($p['is_final_fem_approved']),
            str_contains($role, 'coo')        => !empty($p['is_final_coo_approved']),
            str_contains($role, 'accounting') => !empty($p['is_accounting_approved']),
            str_contains($role, 'cfo')        => !empty($p['is_cfo_approved']),
            str_contains($role, 'ceo')        => !empty($p['is_ceo_approved']),
            default                           => false,
        };
    };

    /* ═══ HELPER RESOLVE URL LAMPIRAN R2 / URL LANGSUNG ═══ */
    $resolveEvidenceUrl = function ($att): string {
        if (!$att) {
            return '';
        }

        $dataUri = is_array($att) ? ($att['data_uri'] ?? '') : ($att->data_uri ?? '');
        if ($dataUri !== '') {
            return (string) $dataUri;
        }

        $path   = ltrim((string) (is_array($att) ? ($att['file_path'] ?? '') : ($att->file_path ?? '')), '/');
        $disk   = (string) (is_array($att) ? ($att['disk'] ?? '') : ($att->disk ?? ''));
        $rawUrl = (string) (is_array($att) ? ($att['image_url'] ?? $att['url'] ?? '') : ($att->image_url ?? $att->url ?? ''));

        if ($disk === '' && config('filesystems.disks.r2')) {
            $disk = 'r2';
        }

        if ($disk === 'r2' && $path !== '' && config('filesystems.disks.r2')) {
            try {
                $r2Url = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
                if ($r2Url !== '') {
                    return $r2Url . '/' . $path;
                }
                return \Illuminate\Support\Facades\Storage::disk('r2')->temporaryUrl($path, now()->addMinutes(60));
            } catch (\Throwable $e) {
                // lanjut ke fallback
            }
        }

        if ($rawUrl !== '' && preg_match('#^https?://#i', $rawUrl)) {
            return $rawUrl;
        }

        if ($path !== '' && $disk !== '' && config("filesystems.disks.{$disk}")) {
            try {
                return \Illuminate\Support\Facades\Storage::disk($disk)->url($path);
            } catch (\Throwable $e) {
                // lanjut ke fallback
            }
        }

        return $rawUrl !== '' ? $rawUrl : ($path !== '' ? asset('storage/' . $path) : '');
    };

    $parseSawAutoFlag = function ($att): bool {
        if (!$att) return false;

        $flag = is_array($att) ? ($att['is_saw_selected'] ?? false) : ($att->is_saw_selected ?? false);
        if ((bool) $flag) return true;

        $rawName = (string) (is_array($att) ? ($att['original_name'] ?? '') : ($att->original_name ?? ''));
        return str_contains($rawName, '[SAW:OK]');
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

    $evidenceRows = collect();

    if ($products->isNotEmpty() && $invoices->isNotEmpty()) {
        $maxPair = max($products->count(), $invoices->count());
        for ($i = 0; $i < $maxPair; $i++) {
            $evidenceRows->push([
                'left'  => $products->get($i) ? ['item' => $products->get($i), 'label' => 'Produk #' . ($i + 1)] : null,
                'right' => $invoices->get($i) ? ['item' => $invoices->get($i), 'label' => 'Nota #' . ($i + 1)] : null,
            ]);
        }
    } else {
        for ($i = 0; $i < $sorted->count(); $i += 2) {
            $leftItem  = $sorted->get($i);
            $rightItem = $sorted->get($i + 1);
            $evidenceRows->push([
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
            $evidenceRows->push([
                'left'  => $leftItem ? ['item' => $leftItem, 'label' => 'Bukti #' . ($i + 1)] : null,
                'right' => $rightItem ? ['item' => $rightItem, 'label' => 'Bukti #' . ($i + 2)] : null,
            ]);
        }
    }
@endphp

<style>
    .fpr table { width: 100%; border-collapse: collapse; }
    .fpr .main-table { table-layout: fixed; border: 1.5px solid #000; }
    .fpr .main-table td { border: 1px solid #000; padding: .37em .65em; vertical-align: middle; word-wrap: break-word; }

    .fpr .title-cell { text-align: center; padding: .5em 0 .3em 0 !important; }
    .fpr .bold-underline-title {
        font-size: 1.6em; font-weight: bold; display: inline-block;
        border-bottom: 2px solid #000; padding-bottom: 1px; line-height: 1.1;
    }
    .fpr .no-cell { text-align: center; padding: .3em 0 !important; }

    .fpr .label-col { font-weight: bold; }
    .fpr .center { text-align: center; }
    .fpr .bold { font-weight: bold; }
    .fpr .hdr { text-align: center; font-weight: bold; }
    .fpr .sub { font-weight: bold; }
    .fpr .note { color: #c0392b; font-size: .85em; line-height: 1.4; }
    .fpr .dj { font-family: 'DejaVu Sans', sans-serif; }
    .fpr .chk { font-family: 'DejaVu Sans', sans-serif; font-size: 1.5em; }

    .fpr .cand-total { height: 4.5em; }
    .fpr .reason-body { height: 9em; vertical-align: middle; line-height: 1.35; }
    .fpr .final-body { height: 5em; }

    .fpr .approved-col { padding: 0 !important; vertical-align: top; }
    .fpr table.inner td { border: none !important; border-bottom: 1px solid #000 !important; padding: .3em .5em; }
    .fpr table.inner tr.last td { border-bottom: none !important; }

    .fpr .sig-space { height: 4.6em; text-align: center; vertical-align: top !important; padding-top: .4em !important; }
    .fpr .sig-label { text-align: right; font-weight: bold; }
    .fpr .sig-ok { margin-top: .6em; font-size: .9em; color: #15803d; font-weight: bold; letter-spacing: .05em; }

    .fpr .sign-table { margin-top: 1.1em; page-break-inside: avoid; }
    .fpr .sign-table td { border: none; padding: 0; vertical-align: top; }
    .fpr .sign-table td.sig-box-body { height: 4.6em; text-align: center; padding: .4em; border: 1px solid #000; }
    .fpr .sign-table td.sig-box-role { border: 1px solid #000; text-align: center; padding: .3em 0; }
</style>

<div class="fpr">
    <table class="main-table">
        <colgroup>
            @for($i = 0; $i < 12; $i++)
                <col style="width: 8.3333%;">
            @endfor
        </colgroup>

        {{-- ═══ HEADER ═══ --}}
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

        {{-- ═══ BASIC INFO + BUDGET ISSUE ═══ --}}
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
            <td colspan="2" rowspan="2" class="center">{!! pr_final_checkbox($budget === 'budgeted', $mode, 16) !!}</td>
            <td colspan="2" rowspan="2" class="center">{!! pr_final_checkbox($budget === 'non budgeted', $mode, 16) !!}</td>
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

        {{-- ═══ CANDIDATES OF SUPPLIERS ═══ --}}
        <tr><td colspan="12" class="sub dj">&bull; Candidates of suppliers</td></tr>

        @foreach($vendorRows as $row)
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

        {{-- ═══ NOTES ═══ --}}
        <tr>
            <td colspan="12" class="note dj">
                &#8251; The contents of quotation should be attached (At least 3 or more)<br>
                &#8251; If the supplier recommend similar products instead of our request, please indicate the reason
            </td>
        </tr>

        {{-- ═══ DECISION BY OPERATION GROUP + APPROVED BY ═══ --}}
        <tr>
            <td colspan="9" class="hdr">Decision by Operation group</td>
            <td colspan="3" rowspan="5" class="approved-col">
                <table class="inner">
                    <tr><td class="center bold">Approved by</td></tr>
                    @foreach($topSignatures as $sig)
                        <tr>
                            <td class="sig-space">
                                {{ $sig['name'] ?? '' }}
                                @if($isSigApproved($sig))
                                    <div class="sig-ok">[ APPROVED ]</div>
                                @endif
                            </td>
                        </tr>
                        <tr @if($loop->last) class="last" @endif>
                            <td class="sig-label">{{ $sig['role'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
        <tr>
            <td colspan="5" class="center bold">Vendor/Supplier name</td>
            <td colspan="4" class="center bold">Total Price</td>
        </tr>
        <tr>
            <td colspan="5" class="center final-body">{{ $winner ? $vName($winner) : '-' }}</td>
            <td colspan="4" class="center">
                @if($winner)
                    <strong>Total : {{ $money($winner['total_price'] ?? 0) }}</strong><br>
                    <strong>{{ $taxLabel($winner) }}</strong>
                @else
                    -
                @endif
            </td>
        </tr>
        <tr><td colspan="9" class="hdr">Reason why choose this vendor/supplier</td></tr>
        <tr>
            <td colspan="9" class="reason-body">{!! nl2br(e($p['reason_choose_vendor'] ?? '-')) !!}</td>
        </tr>

        {{-- ═══ FINAL DECISION ═══ --}}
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

    {{-- ═══ ACCOUNTING MGR / CFO / CEO ═══ --}}
    <table class="sign-table">
        <tr>
            @foreach($bottomSignatures as $sig)
                <td class="sig-box-body" style="width: 20%;">
                    {{ $sig['name'] ?? '' }}
                    @if($isSigApproved($sig))
                        <div class="sig-ok">[ APPROVED ]</div>
                    @endif
                </td>
                @if(!$loop->last)
                    <td style="width: 5%;"></td>
                @endif
            @endforeach
            <td></td>
        </tr>
        <tr>
            @foreach($bottomSignatures as $sig)
                <td class="sig-box-role">{{ $sig['role'] ?? '' }}</td>
                @if(!$loop->last)
                    <td></td>
                @endif
            @endforeach
            <td></td>
        </tr>
    </table>

    {{-- ═══ LAMPIRAN 1: PRICE COMPARISON (REKAP DAFTAR HARGA PER VENDOR) ═══ --}}
    @if($prItems->isNotEmpty() && $comparisonVendors->isNotEmpty())
        <div class="price-comparison-section">
            <h2 class="pc-title">PRICE COMPARISON</h2>

            <table class="pc-table">
                <thead>
                    <tr>
                        <th style="width: 38%;">Items</th>
                        <th style="width: 14%;">QTY</th>
                        @foreach($comparisonVendors as $cv)
                            <th colspan="2">{{ $cv['name'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($prItems as $idx => $item)
                        @php
                            $itemName = is_array($item) ? ($item['item_name'] ?? $item['name'] ?? '-') : ($item->item_name ?? $item->name ?? '-');
                            $qtyVal   = is_array($item) ? ($item['quantity'] ?? $item['qty'] ?? '') : ($item->quantity ?? $item->qty ?? '');
                            $unitVal  = is_array($item) ? ($item['unit_name'] ?? $item['unit'] ?? '') : ($item->unit->name ?? $item->unit ?? '');
                            $qtyText  = trim($qtyVal . ' ' . $unitVal);
                        @endphp
                        <tr>
                            <td class="pc-item-col">{{ $idx + 1 }}. {{ $itemName }}</td>
                            <td class="pc-qty-col">{{ $qtyText !== '' ? $qtyText : '-' }}</td>
                            @foreach($comparisonVendors as $cv)
                                @php $itemPrice = $findVendorItemPrice($cv, $item, $idx); @endphp
                                <td class="pc-price-rp">Rp</td>
                                <td class="pc-price-val">
                                    {{ ($itemPrice !== null && $itemPrice > 0) ? $money($itemPrice) : '-' }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach

                    {{-- BARIS RINGKASAN BAWAH --}}
                    <tr>
                        <td rowspan="4" class="pc-empty-corner"></td>
                        <td class="pc-summary-label">Total</td>
                        @foreach($vendorSummaries as $sum)
                            <td class="pc-price-rp pc-summary-val">Rp</td>
                            <td class="pc-price-val pc-summary-val">
                                {{ $sum['total_barang'] > 0 ? $money($sum['total_barang']) : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">Delivery Fee, Admin Fee,<br>Diskon Fee</td>
                        @foreach($vendorSummaries as $sum)
                            <td class="pc-price-rp pc-summary-val">Rp</td>
                            <td class="pc-price-val pc-summary-val">
                                {{ $sum['extra_fee'] != 0 ? $money($sum['extra_fee']) : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">PPN</td>
                        @foreach($vendorSummaries as $sum)
                            <td class="pc-price-rp pc-summary-val">Rp</td>
                            <td class="pc-price-val pc-summary-val">
                                {{ $sum['ppn'] > 0 ? $money($sum['ppn']) : '-' }}
                            </td>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="pc-summary-label">Sub Total</td>
                        @foreach($vendorSummaries as $sum)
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

    {{-- ═══ LAMPIRAN 2: BUKTI SCREENSHOT HARGA VENDOR (2 KOLOM + R2 + SAW) ═══ --}}
    @if($evidenceRows->isNotEmpty())
        <div class="attachment-section">
            <div class="doc-header">
                <div>
                    <h2 class="doc-title">LAMPIRAN BUKTI SCREENSHOT HARGA VENDOR</h2>
                    <div class="doc-meta">
                        <div><strong>PR Final:</strong> {{ $p['no'] ?? '-' }} &nbsp;|&nbsp; <strong>PR Awal:</strong> {{ $p['pr_awal_no'] ?? '-' }}</div>
                        @if($winner)
                            <div>
                                <strong>Vendor Terpilih:</strong> {{ $vName($winner) }}
                                (Rp {{ $money($winner['total_price'] ?? 0) }})
                            </div>
                        @endif
                    </div>
                </div>
                <div class="doc-meta" style="text-align: right;">
                    <div><strong>Jumlah Lampiran:</strong> {{ $attachments->count() }} gambar</div>
                    <div><strong>Tanggal Cetak:</strong> {{ now()->format('d/m/Y H:i') }}</div>
                </div>
            </div>

            <div class="pair-rows">
                @foreach($evidenceRows as $row)
                    <div class="pair-row">
                        @foreach(['left', 'right'] as $side)
                            @php
                                $cell    = $row[$side] ?? null;
                                $autoSaw = $cell ? $parseSawAutoFlag($cell['item']) : false;
                                $imgSrc  = $cell ? $resolveEvidenceUrl($cell['item']) : '';
                            @endphp
                            @if($cell)
                                <div class="evidence-box {{ $autoSaw ? 'is-saw-selected' : '' }}">
                                    <div class="evidence-caption">
                                        <span class="caption-left">
                                            <span>{{ $cell['label'] }}</span>
                                            @if($autoSaw)
                                                <span class="saw-check-badge">&#10003; Terpilih SAW</span>
                                            @endif
                                        </span>
                                        <span>{{ \Illuminate\Support\Str::limit($cleanAttachmentName($cell['item']), 30) }}</span>
                                    </div>
                                    <div class="shot-cell">
                                        @if($imgSrc !== '')
                                            <img src="{{ $imgSrc }}" alt="{{ $cell['label'] }}">
                                        @else
                                            <span style="font-size: 10px; color: #6b7280; font-style: italic;">Gambar tidak tersedia</span>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>

{{-- AUTO PRINT (TUNGGU SEMUA GAMBAR R2 SELESAI DIMUAT) --}}
<script>
    (function () {
        const returnUrl = document.referrer || null;

        function waitForImagesAndPrint() {
            const images = Array.from(document.querySelectorAll('img'));
            const pending = images.filter(img => !img.complete);

            if (pending.length === 0) {
                setTimeout(() => window.print(), 300);
                return;
            }

            let loaded = 0;
            const done = () => {
                loaded++;
                if (loaded >= pending.length) {
                    setTimeout(() => window.print(), 300);
                }
            };

            pending.forEach(img => {
                img.addEventListener('load', done, { once: true });
                img.addEventListener('error', done, { once: true });
            });

            setTimeout(() => window.print(), 5000);
        }

        window.addEventListener('load', waitForImagesAndPrint);

        window.addEventListener('afterprint', function () {
            setTimeout(function () {
                if (returnUrl) {
                    window.location.href = returnUrl;
                } else if (window.history.length > 1) {
                    window.history.back();
                }
            }, 100);
        });
    })();
</script>

</body>
</html>