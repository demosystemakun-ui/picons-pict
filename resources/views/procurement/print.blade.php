{{--
    resources/views/procurement/print.blade.php
    Print-optimized A4 PORTRAIT Procurement Request form (PR 1) — 1 lembar penuh.
    Bisa dipakai standalone atau di-include dari print-final.blade.php (embeddedInFinal = true).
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

    $embedded = !empty($embeddedInFinal);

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
        ['role' => 'Request By',  'name' => ''],
        ['role' => 'Ops Manager', 'name' => ''],
        ['role' => 'FEM Manager', 'name' => ''],
        ['role' => 'COO',         'name' => ''],
    ];

    if (is_string($rawSignatures)) {
        $rawSignatures = json_decode($rawSignatures, true) ?? [];
    }

    // Pastikan kolom TTD ke-1 berlabel "Request By" (bukan "PIC")
    if (isset($rawSignatures[0]) && is_array($rawSignatures[0])) {
        $firstRole = trim((string) ($rawSignatures[0]['role'] ?? ''));
        if ($firstRole === '' || strcasecmp($firstRole, 'PIC') === 0) {
            $rawSignatures[0]['role'] = 'Request By';
        }
    }

    $hasNamedSlots = false;
    foreach ($rawSignatures as $sig) {
        if (is_array($sig) && !empty(trim((string) ($sig['name'] ?? '')))) {
            $hasNamedSlots = true;
            break;
        }
    }

    // Filter slot tanda tangan yang aktif
    $signatures = array_values(array_filter($rawSignatures, function ($sig) use ($hasNamedSlots) {
        if (!is_array($sig)) return false;
        if ($hasNamedSlots) {
            return !empty(trim((string) ($sig['name'] ?? '')));
        }
        return !empty(trim((string) ($sig['role'] ?? '')));
    }));

    $sigCount = count($signatures);

    $orderTypeCells = [
        ['key' => 'new_order',    'label' => 'New Order'],
        ['key' => 'repeat_order', 'label' => 'Repeat Order'],
        ['key' => 'goods',        'label' => 'Goods'],
        ['key' => 'services',     'label' => 'Services'],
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
@if(!$embedded)
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Procurement Request Form — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: A4 portrait;
        margin: 9mm 10mm;
    }
    html, body {
        margin: 0;
        padding: 0;
        background: #fff;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    @media screen {
        body { background-color: #f1f5f9; padding: 20px 0; }
        .pr1-standalone .pr1-sheet {
            padding: 9mm 10mm;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
    }
</style>
@endif

<style>
    /* Semua style di-scope ke .pr1-sheet supaya aman waktu di-include ke print-final */
    .pr1-sheet {
        --bw: 1.5px;      /* tebal garis dalam  */
        --bw-out: 2px;    /* tebal garis luar   */
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 12.5px;
        color: #000;
        width: 100%;
        max-width: 190mm;
        margin: 0 auto;
        background: #fff;
        padding: 0.6mm;   /* ruang aman supaya garis kanan tidak terpotong saat print */
        position: relative;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .pr1-sheet *, .pr1-sheet *::before, .pr1-sheet *::after { box-sizing: border-box; }
    .pr1-sheet table { width: 100%; border-collapse: collapse; }

    /* Watermark DRAFT (hanya standalone) */
    .pr1-sheet .watermark {
        position: fixed;
        top: 50%; left: 50%;
        transform: translate(-50%, -50%) rotate(-45deg);
        font-size: 150px;
        font-weight: 900;
        color: rgba(200, 200, 200, 0.35);
        z-index: 9999;
        white-space: nowrap;
        pointer-events: none;
        letter-spacing: 5px;
    }

    .pr1-sheet .main-table {
        table-layout: fixed;
        border: var(--bw-out) solid #000;
    }
    .pr1-sheet .main-table td,
    .pr1-sheet .main-table th {
        border: var(--bw) solid #000;
        padding: 1.2mm 2mm;
        vertical-align: middle;
        word-wrap: break-word;
    }

    .pr1-sheet .title-cell { text-align: center; padding: 1.5mm 0 1mm 0 !important; height: 13mm; }
    .pr1-sheet .bold-underline-title {
        font-size: 27px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2.5px solid #000;
        padding-bottom: 1px;
        line-height: 1.1;
    }
    .pr1-sheet .no-cell { text-align: center; padding: 1mm 0 !important; font-size: 13px; height: 8mm; }

    .pr1-sheet .label-col { font-weight: bold; font-size: 11.5px; height: 8mm; }
    .pr1-sheet .section-label { font-weight: normal; font-size: 11.5px; height: 7.5mm; }
    .pr1-sheet .section-hint { text-align: center; font-style: italic; font-size: 10.5px; }
    .pr1-sheet .info-val { font-size: 12.5px; }

    .pr1-sheet .main-table td.nest-cell { padding: 0 !important; }

    .pr1-sheet .section-body {
        height: 22mm;
        vertical-align: top !important;
        padding: 1.5mm 2mm !important;
        font-size: 12px;
        line-height: 1.3;
    }
    .pr1-sheet .section-body.spec { height: 36mm; }
    .pr1-sheet .target-body {
        height: 20mm;
        vertical-align: top !important;
        padding: 1.5mm 2mm !important;
        font-size: 12px;
        line-height: 1.3;
    }

    .pr1-sheet .chk {
        font-family: 'DejaVu Sans', 'Segoe UI Symbol', sans-serif;
        font-size: 15px;
        margin-right: 2px;
        line-height: 1;
    }
    .pr1-sheet .order-cell { font-size: 12px; height: 8.5mm; }

    /* ── Tabel di dalam sel (detail spec & daftar barang) ── */
    .pr1-sheet .main-table .nest-table { table-layout: fixed; width: 100%; }
    .pr1-sheet .main-table .nest-table td,
    .pr1-sheet .main-table .nest-table th {
        border: none;
        padding: 1.2mm 1.6mm;
        font-weight: normal;
        font-size: 11.5px;
        line-height: 1.3;
        vertical-align: top;
    }
    .pr1-sheet .main-table .nest-table .c { text-align: center; }
    .pr1-sheet .main-table .nest-table .mid { vertical-align: middle; }
    .pr1-sheet .main-table .nest-table .hint { font-style: italic; font-size: 10.5px; }
    .pr1-sheet .nest-table .bR { border-right: var(--bw) solid #000 !important; }
    .pr1-sheet .nest-table .bB { border-bottom: var(--bw) solid #000 !important; }
    .pr1-sheet .nest-table tr.nest-row td { height: 8mm; }
    .pr1-sheet .nest-table tr.nest-row td.item-cell { vertical-align: middle; font-size: 12px; }
    .pr1-sheet .nest-table td.single-body { height: 30mm; vertical-align: middle; font-size: 12px; line-height: 1.3; padding: 1.5mm 2mm !important; }
    .pr1-sheet .nest-table td.qty { text-align: center; vertical-align: middle; font-size: 12.5px; }

    /* ── TTD: kotak kecil seperti layout Excel (kotak biru), tersebar rata ── */
    .pr1-sheet .sig-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-start;
        gap: 4mm 5mm;
        margin-top: 5mm;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .pr1-sheet .sig-box {
        width: 38mm;
        border: var(--bw-out) solid #000;
        background-color: #fff;
    }
    .pr1-sheet .sig-space { height: 20mm; }
    .pr1-sheet .sig-label {
        border-top: var(--bw) solid #000;
        text-align: center;
        font-size: 11.5px;
        font-weight: bold;
        padding: 1.2mm 1mm;
        background-color: #fff;
    }

    @media print {
        .pr1-sheet { break-inside: avoid; page-break-inside: avoid; }
    }
</style>
@if(!$embedded)
</head>
<body class="pr1-standalone">
@endif

<div class="pr1-sheet">

    {{-- ═══ WATERMARK DRAFT (standalone saja; di final dipasang oleh print-final) ═══ --}}
    @if(!$embedded && isset($isDraft) && $isDraft)
        <div class="watermark">DRAFT</div>
    @endif

    <table class="main-table">
        <colgroup>
            <col style="width: 24%;">
            <col style="width: 19%;">
            <col style="width: 20%;">
            <col style="width: 17%;">
            <col style="width: 20%;">
        </colgroup>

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
                <td colspan="4" class="info-val">{{ $row['value'] }}</td>
            </tr>
        @endforeach

        {{-- ORDER TYPE --}}
        <tr>
            <td class="label-col">ORDER TYPE</td>
            @foreach($orderTypeCells as $cell)
                <td class="order-cell">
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
                    <td colspan="5" class="nest-cell">
                        <table class="nest-table">
                            <colgroup>
                                <col style="width: 5%;">
                                <col style="width: 45%;">
                                <col style="width: 5%;">
                                <col style="width: 45%;">
                            </colgroup>
                            <tr>
                                <th class="c bR bB">No</th>
                                <th class="bR bB">Detail &amp; Reason</th>
                                <th class="c bR bB">No</th>
                                <th class="bB">Detail &amp; Reason</th>
                            </tr>
                            @for($i = 0; $i < $rowCount; $i++)
                                @php
                                    $left         = $leftItems[$i] ?? null;
                                    $right        = $rightItems[$i] ?? null;
                                    $leftDetails  = pr_form_detail_text($left);
                                    $rightDetails = pr_form_detail_text($right);
                                    $bb           = $i < $rowCount - 1 ? 'bB' : '';
                                @endphp
                                <tr class="nest-row">
                                    <td class="c bR {{ $bb }}">{{ $left ? $i + 1 : '' }}</td>
                                    <td class="bR {{ $bb }}">{{ $leftDetails }}</td>
                                    <td class="c bR {{ $bb }}">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                    <td class="{{ $bb }}">{{ $rightDetails }}</td>
                                </tr>
                            @endfor
                        </table>
                    </td>
                @else
                    {{-- KOTAK TEKS BIASA --}}
                    <td colspan="5" class="section-body {{ $section['label'] === 'Required spec' ? 'spec' : '' }}">{!! pr_form_nl2p($section['value']) !!}</td>
                @endif
            </tr>
        @endforeach

        {{-- ─── PURCHASE ITEMS ─── --}}
        <tr>
            <td colspan="5" class="nest-cell">
                @if($itemCount <= 1)
                    @php
                        $singleItem = $items[0] ?? null;
                        $singleText = $singleItem ? ($singleItem['item'] ?? $singleItem['item_name'] ?? '') : '';
                        $singleQty  = $singleItem !== null ? (int) ($singleItem['quantity'] ?? 0) : '';
                    @endphp
                    <table class="nest-table">
                        <colgroup>
                            <col style="width: 40%;">
                            <col style="width: 48%;">
                            <col style="width: 12%;">
                        </colgroup>
                        <tr>
                            <th class="c bR bB mid">Request purchase item</th>
                            <th class="c bR bB mid hint">(Is it match to our requirement?)</th>
                            <th class="c bB mid">Quantity</th>
                        </tr>
                        <tr>
                            <td colspan="2" class="single-body bR">{{ $singleText }}</td>
                            <td class="qty" style="height: 30mm;">{{ $singleQty }}</td>
                        </tr>
                    </table>
                @else
                    <table class="nest-table">
                        <colgroup>
                            <col style="width: 5%;">
                            <col style="width: 35%;">
                            <col style="width: 10%;">
                            <col style="width: 5%;">
                            <col style="width: 35%;">
                            <col style="width: 10%;">
                        </colgroup>
                        <tr>
                            <td colspan="6" class="c bB hint">(Is it match to our requirement?)</td>
                        </tr>
                        <tr>
                            <th class="c bR bB mid">No.</th>
                            <th class="c bR bB mid">Request purchase item</th>
                            <th class="c bR bB mid">Quantity</th>
                            <th class="c bR bB mid">No.</th>
                            <th class="c bR bB mid">Request purchase item</th>
                            <th class="c bB mid">Quantity</th>
                        </tr>
                        @for($i = 0; $i < $rowCount; $i++)
                            @php
                                $left  = $leftItems[$i] ?? null;
                                $right = $rightItems[$i] ?? null;
                                $bb    = ($i === $rowCount - 1) ? '' : 'bB';

                                $leftText  = $left ? ($left['item'] ?? $left['item_name'] ?? '') : '';
                                $rightText = $right ? ($right['item'] ?? $right['item_name'] ?? '') : '';
                            @endphp
                            <tr class="nest-row">
                                <td class="qty bR {{ $bb }}">{{ $left ? $i + 1 : '' }}</td>
                                <td class="item-cell bR {{ $bb }}">{{ $leftText }}</td>
                                <td class="qty bR {{ $bb }}">{{ $left !== null ? (int) ($left['quantity'] ?? 0) : '' }}</td>

                                <td class="qty bR {{ $bb }}">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                <td class="item-cell bR {{ $bb }}">{{ $rightText }}</td>
                                <td class="qty {{ $bb }}">{{ $right !== null ? (int) ($right['quantity'] ?? 0) : '' }}</td>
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

    {{-- ═══ SIGNATURES: kotak kecil ukuran tetap (seperti kotak biru di Excel) ═══ --}}
    @if($sigCount > 0)
        <div class="sig-row">
            @foreach ($signatures as $sign)
                @php $role = trim((string) ($sign['role'] ?? '')); @endphp
                <div class="sig-box">
                    <div class="sig-space"></div>
                    <div class="sig-label">{{ $role }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@if(!$embedded)
{{-- AUTO PRINT (standalone saja) --}}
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
@endif