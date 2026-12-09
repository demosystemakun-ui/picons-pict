{{--
    resources/views/procurement/print.blade.php
    Print-optimized A4 Procurement Request form.
--}}

@php
    /* ═══════════════════════════════════════════════════════════════
       HELPERS
    ═══════════════════════════════════════════════════════════════ */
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

    /* ═══════════════════════════════════════════════════════════════
       DATA NORMALIZATION
    ═══════════════════════════════════════════════════════════════ */
    $orderType = $procurement['order_type'] ?? [
        'new_order'    => false,
        'repeat_order' => false,
        'goods'        => false,
        'services'     => false,
    ];

    $items      = array_values($procurement['purchase_items'] ?? []);
    $rowCount   = max((int) ceil(count($items) / 2), 4);
    $leftItems  = array_slice($items, 0, $rowCount);
    $rightItems = array_slice($items, $rowCount);

    $signatures = $procurement['signatures'] ?? [
        ['role' => 'PIC',         'name' => ''],
        ['role' => 'Ops Manager', 'name' => ''],
        ['role' => 'FEM Manager', 'name' => ''],
        ['role' => 'COO',         'name' => ''],
    ];

    $orderTypeCells = [
        ['key' => 'new_order',    'label' => 'New Order',    'width' => '19%'],
        ['key' => 'repeat_order', 'label' => 'Repeat Order', 'width' => '20%'],
        ['key' => 'goods',        'label' => 'Goods',        'width' => '17%'],
        ['key' => 'services',     'label' => 'Services',     'width' => '20%'],
    ];

    $textSections = [
        [
            'label' => 'Background',
            'hint'  => '(Why you would like to purchase?)',
            'value' => $procurement['background'] ?? '',
        ],
        [
            'label' => 'Purpose',
            'hint'  => '(What is the effect to purchase it? What is if not purchase it?)',
            'value' => $procurement['purpose'] ?? '',
        ],
        [
            'label' => 'Required spec',
            'hint'  => '(Detail and reason of it)',
            'value' => $procurement['required_spec'] ?? '',
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Procurement Request Form — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: a4 portrait;
        margin: 10mm 12mm 8mm 12mm;
    }

    * { box-sizing: border-box; -webkit-box-sizing: border-box; }

    html, body {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 11px;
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
    /* ═══════════════════════════ */

    .sheet {
        width: 100%;
        max-width: 186mm;
        margin: 0 auto;
        background: #fff;
        border: none;
        padding: 0;
        position: relative;
    }

    table { width: 100%; border-collapse: collapse; }

    .main-table {
        table-layout: fixed;
        border: 1.5px solid #000;
    }
    .main-table td,
    .main-table th {
        border: 1px solid #000;
        padding: 3.5px 6px;
        vertical-align: middle;
        word-wrap: break-word;
    }

    .title-cell {
        text-align: center;
        padding: 5px 0 3px 0 !important;
        border: 1px solid #000 !important;
    }
    .bold-underline-title {
        font-size: 24px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 1px;
        line-height: 1.1;
    }
    .no-cell {
        text-align: center;
        padding: 3px 0 !important;
        font-size: 11px;
        border: 1px solid #000 !important;
    }

    .label-col {
        width: 24%;
        font-weight: bold;
        font-size: 10px;
        padding-top: 4px !important;
        padding-bottom: 4px !important;
    }
    .section-label {
        font-weight: normal;
        width: 24%;
        font-size: 10px;
    }
    .section-hint {
        text-align: center;
        font-style: italic;
        font-size: 9px;
    }

    .section-body {
        height: 72px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .item-cell {
        vertical-align: middle !important;
        padding: 4px 6px !important;
        font-size: 10px;
        line-height: 1.3;
        height: 22px;
    }
    .target-body {
        height: 48px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }

    .qty {
        text-align: center;
        vertical-align: middle !important;
        font-weight: normal;
        font-size: 10.5px;
    }

    .chk {
        font-family: 'DejaVu Sans', sans-serif;
        font-size: 12px;
        margin-right: 2px;
    }

    .sign-table {
        width: 100%;
        margin-top: 12px;
        border-collapse: collapse;
        border: none !important;
        page-break-inside: avoid;
        position: relative;
        z-index: 1;
    }
    .sign-table td {
        border: none !important;
        vertical-align: top;
        padding: 0;
    }
    .sig-col { width: 23%; }
    .sig-gap { width: 2.66%; }
    .sig-box {
        border: 1px solid #000;
        background-color: #fff;
    }
    .sig-space {
        height: 52px;
        text-align: center;
        vertical-align: top;
        font-size: 9.5px;
        padding-top: 4px;
    }
    .sig-label {
        border-top: 1px solid #000;
        text-align: center;
        font-size: 9.5px;
        padding: 4px 0;
        background-color: #fff;
    }

    @media print {
        html, body { background: #fff; }
        .sheet {
            box-shadow: none;
            margin: 0 auto;
            width: 100%;
            max-width: none;
        }
    }

    @media screen {
        body {
            background-color: #f1f5f9;
            padding: 20px 0;
        }
        .sheet {
            padding: 10mm 12mm;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
    }
</style>
</head>
<body>

{{-- ═══ TAMBAHAN WATERMARK DRAFT ═══ --}}
@if(isset($isDraft) && $isDraft)
    <div class="watermark">DRAFT</div>
@endif
{{-- ═════════════════════════════════ --}}

<div class="sheet">
    <table class="main-table">

        {{-- HEADER --}}
        <tr>
            <td colspan="5" class="title-cell">
                <span class="bold-underline-title">Procurement Request Form</span>
            </td>
        </tr>
        <tr>
            <td colspan="5" class="no-cell">
                <strong>No.</strong>
                &nbsp;&nbsp;&nbsp;&nbsp;
                <strong>{{ $procurement['no'] ?? '' }}</strong>
            </td>
        </tr>

        {{-- BASIC INFORMATION --}}
        @php
            $basicInfo = [
                ['label' => 'DATE',         'value' => $procurement['date']        ?? ''],
                ['label' => 'REQUEST BY',   'value' => $procurement['request_by']  ?? ''],
                ['label' => 'DIVISION',     'value' => $procurement['division']    ?? ''],
                ['label' => 'PREPARED BY',  'value' => $procurement['prepared_by'] ?? ''],
                ['label' => 'DESCRIPTIONS', 'value' => $procurement['description'] ?? ''],
            ];
        @endphp

        @foreach($basicInfo as $row)
            <tr>
                <td class="label-col">{{ $row['label'] }}</td>
                <td colspan="4">{{ $row['value'] }}</td>
            </tr>
        @endforeach

        {{-- ORDER TYPE --}}
        <tr>
            <td class="label-col">ORDER TYPE</td>
            @foreach($orderTypeCells as $cell)
                <td style="width: {{ $cell['width'] }};">
                    <span class="chk">{!! pr_form_checkbox($orderType[$cell['key']] ?? false) !!}</span>
                    {{ $cell['label'] }}
                </td>
            @endforeach
        </tr>

        {{-- TEXT SECTIONS --}}
        @foreach($textSections as $section)
            <tr>
                <td class="section-label">{{ $section['label'] }}</td>
                <td colspan="4" class="section-hint">{{ $section['hint'] }}</td>
            </tr>
            <tr>
                @if($section['label'] === 'Required spec' && empty($section['value']) && count($items) > 0)
                    {{-- TAMPILAN TABEL DETAIL BARANG (SESUAI GAMBAR 4) --}}
                    <td colspan="5" style="padding: 0; border: 1px solid #000;">
                        <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                            <tr>
                                <th style="width: 5%; text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                <th style="width: 45%; text-align: left; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail & Reason</th>
                                <th style="width: 5%; text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                <th style="width: 45%; text-align: left; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail & Reason</th>
                            </tr>
                            @for($i = 0; $i < $rowCount; $i++)
                                @php
                                    // Proses Data Kiri
                                    $left = $leftItems[$i] ?? null;
                                    $leftDetails = '';
                                    if ($left) {
                                        $d = [];
                                        if (!empty($left['brand'])) $d[] = 'Brand: ' . $left['brand'];
                                        if (!empty($left['type'])) $d[] = 'Type: ' . $left['type'];
                                        if (!empty($left['model'])) $d[] = 'Model: ' . $left['model'];
                                        if (!empty($left['capacity'])) $d[] = 'Capacity: ' . $left['capacity'];
                                        if (!empty($left['specs'])) $d[] = trim($left['specs']);
                                        if (!empty($left['requirement'])) $d[] = $left['requirement'];
                                        
                                        $leftDetails = ($left['item'] ?? $left['item_name'] ?? '');
                                        if (count($d) > 0) {
                                            $leftDetails .= ' (' . implode(' - ', array_filter($d)) . ')';
                                        }
                                    }

                                    // Proses Data Kanan
                                    $right = $rightItems[$i] ?? null;
                                    $rightDetails = '';
                                    if ($right) {
                                        $d = [];
                                        if (!empty($right['brand'])) $d[] = 'Brand: ' . $right['brand'];
                                        if (!empty($right['type'])) $d[] = 'Type: ' . $right['type'];
                                        if (!empty($right['model'])) $d[] = 'Model: ' . $right['model'];
                                        if (!empty($right['capacity'])) $d[] = 'Capacity: ' . $right['capacity'];
                                        if (!empty($right['specs'])) $d[] = trim($right['specs']);
                                        if (!empty($right['requirement'])) $d[] = $right['requirement'];
                                        
                                        $rightDetails = ($right['item'] ?? $right['item_name'] ?? '');
                                        if (count($d) > 0) {
                                            $rightDetails .= ' (' . implode(' - ', array_filter($d)) . ')';
                                        }
                                    }
                                @endphp
                                <tr>
                                    <td style="text-align: center; border-right: 1px solid #000; {{ $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '' }} padding: 4px; font-size: 10px;">{{ $left ? $i + 1 : '' }}</td>
                                    <td style="border-right: 1px solid #000; {{ $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '' }} padding: 4px 6px; font-size: 10px; vertical-align: top;">{{ $leftDetails }}</td>
                                    <td style="text-align: center; border-right: 1px solid #000; {{ $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '' }} padding: 4px; font-size: 10px;">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                    <td style="{{ $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '' }} padding: 4px 6px; font-size: 10px; vertical-align: top;">{{ $rightDetails }}</td>
                                </tr>
                            @endfor
                        </table>
                    </td>
                @else
                    {{-- TAMPILAN TEXT BOX BIASA (JIKA DIISI MANUAL / KOSONG) --}}
                    <td colspan="5" class="section-body">{!! pr_form_nl2p($section['value']) !!}</td>
                @endif
            </tr>
        @endforeach

        {{-- ─── PURCHASE ITEMS (2 COLUMNS: TOP-TO-BOTTOM LEFT, THEN RIGHT) ─── --}}
        <tr>
            <td colspan="5" style="padding: 0; border: 1px solid #000;">
                <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                    <tr>
                        <td colspan="6" style="text-align: center; font-style: italic; font-size: 9px; border: none; border-bottom: 1px solid #000; padding: 3px 6px;">
                            (Is it match to our requirement?)
                        </td>
                    </tr>
                    <tr>
                        {{-- Kolom Kiri --}}
                        <th style="width: 5%; text-align: center; font-weight: normal; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                        <th style="width: 35%; text-align: center; font-weight: normal; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                        <th style="width: 10%; text-align: center; font-weight: normal; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Quantity</th>
                        
                        {{-- Kolom Kanan --}}
                        <th style="width: 5%; text-align: center; font-weight: normal; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                        <th style="width: 35%; text-align: center; font-weight: normal; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                        <th style="width: 10%; text-align: center; font-weight: normal; border: none; border-bottom: 1px solid #000; padding: 4px 6px;">Quantity</th>
                    </tr>
                    @for($i = 0; $i < $rowCount; $i++)
                        @php
                            $left  = $leftItems[$i] ?? null;
                            $right = $rightItems[$i] ?? null;
                            $isLastRow = ($i === $rowCount - 1);
                            $bottomBorder = $isLastRow ? 'border-bottom: none;' : 'border-bottom: 1px solid #000;';
                            
                            // HANYA TAMPILKAN NAMA BARANG
                            $leftText = $left ? ($left['item'] ?? $left['item_name'] ?? '') : '';
                            $rightText = $right ? ($right['item'] ?? $right['item_name'] ?? '') : '';
                        @endphp
                        <tr>
                            {{-- Data Kiri --}}
                            <td class="qty" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                {{ $left ? $i + 1 : '' }}
                            </td>
                            <td class="item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                {{ $leftText }}
                            </td>
                            <td class="qty" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                {{ $left !== null ? (int) ($left['quantity'] ?? 0) : '' }}
                            </td>

                            {{-- Data Kanan --}}
                            <td class="qty" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                {{ $right ? $i + $rowCount + 1 : '' }}
                            </td>
                            <td class="item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                {{ $rightText }}
                            </td>
                            <td class="qty" style="border: none; {{ $bottomBorder }}">
                                {{ $right !== null ? (int) ($right['quantity'] ?? 0) : '' }}
                            </td>
                        </tr>
                    @endfor
                </table>
            </td>
        </tr>

        {{-- TARGET PURCHASE --}}
        <tr>
            <td class="section-label">Target to purchase</td>
            <td colspan="4" class="section-hint">(Consider the install schedule)</td>
        </tr>
        <tr>
            <td colspan="5" class="target-body">{!! pr_form_nl2p($procurement['target_purchase'] ?? '') !!}</td>
        </tr>
    </table>

    {{-- SIGNATURES --}}
    <table class="sign-table">
        <tr>
            @foreach ($signatures as $sign)
                @php
                    $role = is_array($sign) ? ($sign['role'] ?? '') : $sign;
                    $name = is_array($sign) ? ($sign['name'] ?? '') : '';
                    $isApproved = is_array($sign) ? ($sign['approved'] ?? false) : false;
                @endphp
                <td class="sig-col">
                    <div class="sig-box">
                        <div class="sig-space" style="position: relative;">
                            {{ $name }}

                            {{-- TAMPILKAN STEMPEL APPROVED JIKA SUDAH VALIDASI --}}
                            @if($isApproved)
                                <div style="margin-top: 6px; font-size: 8.5px; color: #15803d; font-weight: bold; letter-spacing: 0.5px;">
                                    [ APPROVED ]
                                </div>
                            @endif
                        </div>
                        <div class="sig-label">{{ $role }}</div>
                    </div>
                </td>
                @if(!$loop->last)
                    <td class="sig-gap"></td>
                @endif
            @endforeach
        </tr>
    </table>
</div>

{{-- AUTO PRINT --}}
<script>
    (function () {
        const returnUrl = document.referrer || null;

        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 300);
        });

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