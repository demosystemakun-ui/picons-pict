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

    /**
     * Format teks menjadi: Nama Barang (Brand: X, Type: Y, Reason: Z)
     * Mengabaikan field yang kosong atau berisi '-'
     */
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

    /* ═══════════════════════════════════════════════════════════════
       DATA NORMALIZATION & FILTERING SIGNATURES
    ═══════════════════════════════════════════════════════════════ */
    $orderType = $procurement['order_type'] ?? [
        'new_order'    => false,
        'repeat_order' => false,
        'goods'        => false,
        'services'     => false,
    ];

    $items      = array_values($procurement['purchase_items'] ?? []);
    $itemCount  = count($items);
    $rowCount   = max((int) ceil($itemCount / 2), 4);
    $leftItems  = array_slice($items, 0, $rowCount);
    $rightItems = array_slice($items, $rowCount);

    // Mendukung array dari 'signatures' atau 'custom_signatures'
    $rawSignatures = $procurement['signatures'] ?? $procurement['custom_signatures'] ?? [
        ['role' => 'Request By',  'name' => $procurement['request_by'] ?? ''],
        ['role' => 'Ops Manager', 'name' => ''],
        ['role' => 'FEM Manager', 'name' => ''],
        ['role' => 'COO',         'name' => ''],
    ];

    if (is_string($rawSignatures)) {
        $rawSignatures = json_decode($rawSignatures, true) ?? [];
    }

    // Pastikan kolom TTD ke-1 berlabel "Request By" (bukan "PIC") dan terisi nama pemohon
    if (isset($rawSignatures[0]) && is_array($rawSignatures[0])) {
        $firstRole = trim((string) ($rawSignatures[0]['role'] ?? ''));
        if ($firstRole === '' || strcasecmp($firstRole, 'PIC') === 0) {
            $rawSignatures[0]['role'] = 'Request By';
        }
        if (empty(trim((string) ($rawSignatures[0]['name'] ?? ''))) && !empty(trim((string) ($procurement['request_by'] ?? '')))) {
            $rawSignatures[0]['name'] = trim((string) $procurement['request_by']);
        }
    }

    // Filter array untuk membuang slot tanda tangan yang namanya dikosongkan
    $signatures = array_values(array_filter($rawSignatures, function ($sig) {
        return is_array($sig) && !empty(trim((string) ($sig['name'] ?? '')));
    }));
    
    // Hitung jumlah TTD yang valid untuk pembagian lebar kotak otomatis
    $sigCount = count($signatures);
    $sigWidth = $sigCount > 0 ? (100 / $sigCount) : 100;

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
    .single-item-body {
        height: 72px;
        vertical-align: middle !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.3;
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
        table-layout: fixed;
    }
    .sign-table td {
        border: none !important;
        vertical-align: top;
        padding: 0 6px;
    }
    .sign-table td:first-child {
        padding-left: 0;
    }
    .sign-table td:last-child {
        padding-right: 0;
    }
    
    .sig-box {
        border: 1px solid #000;
        background-color: #fff;
    }
    .sig-space {
        display: table;
        width: 100%;
        height: 54px;
    }
    .sig-name {
        display: table-cell;
        vertical-align: bottom;
        text-align: center;
        font-size: 9.5px;
        font-weight: bold;
        padding: 0 4px 4px 4px;
    }
    .sig-label {
        border-top: 1px solid #000;
        text-align: center;
        font-size: 9.5px;
        padding: 4px 2px;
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

{{-- ═══ WATERMARK DRAFT ═══ --}}
@if(isset($isDraft) && $isDraft)
    <div class="watermark">DRAFT</div>
@endif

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
                {{-- JIKA BARANG LEBIH DARI 1, TAMPILKAN TABEL DETAIL & REASON --}}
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
                    {{-- KOTAK TEKS BIASA (UNTUK BACKGROUND, PURPOSE, ATAU JIKA BARANG HANYA 1) --}}
                    <td colspan="5" class="section-body">{!! pr_form_nl2p($section['value']) !!}</td>
                @endif
            </tr>
        @endforeach

        {{-- ─── PURCHASE ITEMS ─── --}}
        <tr>
            <td colspan="5" style="padding: 0; border: 1px solid #000;">
                @if($itemCount <= 1)
                    {{-- TAMPILAN JIKA BARANG HANYA 1 --}}
                    @php
                        $singleItem = $items[0] ?? null;
                        $singleText = $singleItem ? ($singleItem['item'] ?? $singleItem['item_name'] ?? '') : '';
                        $singleQty  = $singleItem !== null ? (int) ($singleItem['quantity'] ?? 0) : '';
                    @endphp
                    <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                        <colgroup>
                            <col style="width: 40%;">
                            <col style="width: 48%;">
                            <col style="width: 12%;">
                        </colgroup>
                        <tr>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">
                                Request purchase item
                            </th>
                            <td style="text-align: center; font-style: italic; font-size: 9px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">
                                (Is it match to our requirement?)
                            </td>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-bottom: 1px solid #000; padding: 4px 2px;">
                                Quantity
                            </th>
                        </tr>
                        <tr>
                            <td colspan="2" class="single-item-body" style="border: none; border-right: 1px solid #000;">
                                {{ $singleText }}
                            </td>
                            <td class="qty" style="height: 72px; border: none; padding: 4px 2px;">
                                {{ $singleQty }}
                            </td>
                        </tr>
                    </table>
                @else
                    {{-- TAMPILAN TABEL 2 KOLOM JIKA BARANG LEBIH DARI 1 --}}
                    <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                        <colgroup>
                            {{-- Sisi Kiri (Total 50%) --}}
                            <col style="width: 5%;">
                            <col style="width: 35%;">
                            <col style="width: 10%;">
                            {{-- Sisi Kanan (Total 50%) --}}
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
                            {{-- Kolom Kiri --}}
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                            
                            {{-- Kolom Kanan --}}
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                            <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                        </tr>
                        @for($i = 0; $i < $rowCount; $i++)
                            @php
                                $left  = $leftItems[$i] ?? null;
                                $right = $rightItems[$i] ?? null;
                                $isLastRow = ($i === $rowCount - 1);
                                $bottomBorder = $isLastRow ? 'border-bottom: none;' : 'border-bottom: 1px solid #000;';
                                
                                $leftText  = $left ? ($left['item'] ?? $left['item_name'] ?? '') : '';
                                $rightText = $right ? ($right['item'] ?? $right['item_name'] ?? '') : '';
                            @endphp
                            <tr>
                                {{-- Data Kiri --}}
                                <td class="qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                    {{ $left ? $i + 1 : '' }}
                                </td>
                                <td class="item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                    {{ $leftText }}
                                </td>
                                <td class="qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                    {{ $left !== null ? (int) ($left['quantity'] ?? 0) : '' }}
                                </td>

                                {{-- Data Kanan --}}
                                <td class="qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                    {{ $right ? $i + $rowCount + 1 : '' }}
                                </td>
                                <td class="item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                    {{ $rightText }}
                                </td>
                                <td class="qty" style="border: none; padding: 4px 2px; {{ $bottomBorder }}">
                                    {{ $right !== null ? (int) ($right['quantity'] ?? 0) : '' }}
                                </td>
                            </tr>
                        @endfor
                    </table>
                @endif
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

    {{-- ═══ SIGNATURES (DINAMIS SESUAI PILIHAN) ═══ --}}
    @if($sigCount > 0)
    <table class="sign-table">
        <tr>
            @foreach ($signatures as $sign)
                @php
                    $role = trim((string) ($sign['role'] ?? ''));
                    $name = trim((string) ($sign['name'] ?? ''));
                @endphp
                <td style="width: {{ $sigWidth }}%;">
                    <div class="sig-box">
                        <div class="sig-space">
                            <div class="sig-name">{{ $name }}</div>
                        </div>
                        <div class="sig-label">{{ $role }}</div>
                    </div>
                </td>
            @endforeach
        </tr>
    </table>
    @endif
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
