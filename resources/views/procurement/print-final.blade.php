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
        $itemName = strtolower(trim((string) (is_array($item) ? ($