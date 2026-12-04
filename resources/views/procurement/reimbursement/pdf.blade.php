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

    * { box-sizing: border-box; }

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

    /* ═══ KOP SURAT ═══ */
    .kop-table {
        width: 100%;
        border-collapse: collapse;
        border-bottom: 2px solid #000;
        margin-bottom: 8px;
    }
    .kop-table td {
        vertical-align: middle;
        padding: 0 0 6px 0;
    }
    .kop-logo-cell {
        width: 110px;
        text-align: left;
    }
    .kop-logo-img {
        max-height: 54px;
        max-width: 104px;
        width: auto;
        height: auto;
    }
    .kop-info-cell {
        text-align: center;
    }
    .kop-company-name {
        font-size: 15px;
        font-weight: bold;
        letter-spacing: 0.4px;
        color: #0f172a;
        line-height: 1.25;
    }
    .kop-address {
        font-size: 10px;
        color: #1e293b;
        line-height: 1.35;
        margin-top: 2px;
    }
    .kop-spacer-cell {
        width: 110px;
    }

    /* ═══ LAMPIRAN PAGE BREAK & STYLING ═══ */
    .attachment-section {
        page-break-before: always;
        width: 100%;
        margin-top: 24px;
    }
    .attachment-header {
        border-bottom: 1.5px solid #000;
        padding-bottom: 6px;
        margin-bottom: 14px;
    }
    .attachment-header h2 {
        margin: 0 0 4px 0;
        font-size: 15px;
        text-transform: uppercase;
        letter-spacing: 0.4px;
    }
    .attachment-header p {
        margin: 0;
        font-size: 11px;
        color: #333;
    }
    .attachment-card {
        border: 1px solid #000;
        margin-bottom: 16px;
        page-break-inside: avoid;
    }
    .attachment-card-title {
        background: #f3f4f6;
        border-bottom: 1px solid #000;
        padding: 6px 10px;
        font-weight: bold;
        font-size: 11px;
    }
    .attachment-card-body {
        padding: 10px;
        text-align: center;
    }
    .attachment-card-body img {
        max-width: 100%;
        max-height: 220mm;
        width: auto;
        height: auto;
    }

    @media print {
        html, body { background: #fff; }
        .sheet { box-shadow: none; margin: 0 auto; width: 100%; max-width: none; }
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
    $isPdfRender = !empty($isPdf) || (($mode ?? '') === 'pdf');
    $mode = $isPdfRender ? 'pdf' : 'print';
    $hasGd = extension_loaded('gd');

    $logoPath = public_path('logo/pict.png');
    $logoSrc = null;
    if (file_exists($logoPath)) {
        // Di mode PDF, DomPDF butuh ekstensi GD untuk PNG
        if (!$isPdfRender || $hasGd) {
            $logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
        }
    } elseif (!$isPdfRender) {
        $logoSrc = asset('logo/pict.png');
    }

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

    $topSignatures    = $p['signatures'] ?? [];
    $bottomSignatures = $p['bottom_signatures'] ?? [];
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

{{-- ═══ KOP SURAT ═══ --}}
<table class="kop-table">
    <tr>
        <td class="kop-logo-cell">
            @if(!empty($logoSrc))
                <img src="{{ $logoSrc }}" alt="PT Patimban International Car Terminal" class="kop-logo-img">
            @endif
        </td>
        <td class="kop-info-cell">
            <div class="kop-company-name">PT PATIMBAN INTERNATIONAL CAR TERMINAL</div>
            <div class="kop-address">
                Address : Pelabuhan Patimban, Kec. Pusakanagara, Kab. Subang,<br>
                Jawa Barat - Indonesia
            </div>
        </td>
        <td class="kop-spacer-cell"></td>
    </tr>
</table>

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
                                @if(!empty($sig['approved']) && empty($isDraft))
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
                    @if(!empty($sig['approved']) && empty($isDraft))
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

    {{-- ═══ LAMPIRAN SCREENSHOT BUKTI PERBANDINGAN VENDOR ═══ --}}
    @if($attachments->isNotEmpty())
        <div class="attachment-section">
            <div class="attachment-header">
                <h2>Lampiran Bukti Perbandingan Vendor</h2>
                <p>
                    <strong>No. Final PR:</strong> {{ $p['no'] ?? '-' }}
                    &nbsp;|&nbsp;
                    <strong>PR Awal:</strong> {{ $p['pr_awal_no'] ?? '-' }}
                    &nbsp;|&nbsp;
                    <strong>Total Lampiran:</strong> {{ $attachments->count() }} file
                </p>
            </div>

            @foreach($attachments as $idx => $att)
                @php
                    $typeRaw = strtolower((string) ($att['attachment_type'] ?? $att['category'] ?? $att['type'] ?? ''));
                    $typeLabel = match ($typeRaw) {
                        'checkout', 'nota', 'receipt', 'invoice' => 'Nota / Checkout',
                        'product', 'barang', 'item'              => 'Barang / Produk',
                        default                                  => ($typeRaw !== '' ? ucfirst($typeRaw) : 'Lampiran'),
                    };
                    $vendorName = $att['vendor']['company_name']
                        ?? $att['vendor']['vendor_name']
                        ?? $att['vendor_name']
                        ?? null;
                    $imgSrc = $att['data_uri'] ?? (!$isPdfRender ? ($att['image_url'] ?? null) : null);
                @endphp

                <div class="attachment-card">
                    <div class="attachment-card-title">
                        Lampiran {{ $idx + 1 }} — {{ $typeLabel }}
                        @if(!empty($vendorName))
                            ({{ $vendorName }})
                        @endif
                    </div>
                    <div class="attachment-card-body">
                        @if(!empty($imgSrc) && (!$isPdfRender || $hasGd))
                            <img src="{{ $imgSrc }}" alt="Lampiran {{ $idx + 1 }}">
                        @else
                            <div style="padding: 16px; color: #555; font-style: italic;">
                                Lampiran gambar tersedia pada versi cetak / halaman perbandingan.
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@if(!$isPdfRender)
{{-- AUTO PRINT (TUNGGU SEMUA GAMBAR SELESAI DIMUAT) --}}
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

            setTimeout(() => window.print(), 4000);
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
@endif

</body>
</html>