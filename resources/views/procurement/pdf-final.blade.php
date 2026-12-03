{{-- resources/views/procurement/print-final.blade.php --}}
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

    $orderType = $procurement['order_type'] ?? [
        'new_order'    => false,
        'repeat_order' => false,
        'goods'        => false,
        'services'     => false,
    ];

    $orderTypeCells = [
        ['key' => 'new_order',    'label' => 'New Order',    'width' => '19%'],
        ['key' => 'repeat_order', 'label' => 'Repeat Order', 'width' => '20%'],
        ['key' => 'goods',        'label' => 'Goods',        'width' => '17%'],
        ['key' => 'services',     'label' => 'Services',     'width' => '20%'],
    ];

    $budgetType       = $procurement['budget_type'] ?? '';
    $winner           = $procurement['winner'] ?? null;
    $vendors          = $procurement['vendors'] ?? [];
    $winnerItems      = $winner['items'] ?? [];
    $topSignatures    = $procurement['signatures'] ?? [];
    $bottomSignatures = $procurement['bottom_signatures'] ?? [];

    $basicInfo = [
        ['label' => 'DATE',         'value' => $procurement['date']        ?? ''],
        ['label' => 'REQUEST BY',   'value' => $procurement['request_by']  ?? ''],
        ['label' => 'DIVISION',     'value' => $procurement['division']    ?? ''],
        ['label' => 'PREPARED BY',  'value' => $procurement['prepared_by'] ?? ''],
        ['label' => 'DESCRIPTIONS', 'value' => $procurement['description'] ?? ''],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Final Procurement Request Form — {{ $procurement['no'] ?? '' }}</title>
<style>
    @page {
        size: a4 portrait;
        margin: 10mm 12mm 8mm 12mm;
    }

    * { box-sizing: border-box; -webkit-box-sizing: border-box; }

    html, body {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 10.5px;
        color: #000;
        margin: 0;
        padding: 0;
        background: #fff;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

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
    }
    .bold-underline-title {
        font-size: 21px;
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
    }

    .label-col {
        width: 24%;
        font-weight: bold;
        font-size: 9.5px;
    }

    .sub-header {
        background-color: #f1f5f9;
        font-weight: bold;
        font-size: 9.5px;
    }

    .section-body {
        height: 58px;
        vertical-align: top !important;
        padding: 5px 6px !important;
        font-size: 9.5px;
        line-height: 1.3;
    }

    .chk {
        font-family: 'DejaVu Sans', sans-serif;
        font-size: 12px;
        margin-right: 2px;
    }

    .text-center { text-align: center; }
    .text-right  { text-align: right; }
    .font-bold   { font-weight: bold; }

    .sign-table {
        width: 100%;
        margin-top: 9px;
        border-collapse: collapse;
        border: none !important;
        page-break-inside: avoid;
    }
    .sign-table td {
        border: none !important;
        vertical-align: top;
        padding: 0;
    }
    .sig-col { width: 31%; }
    .sig-gap { width: 3.5%; }
    .sig-box {
        border: 1px solid #000;
        background-color: #fff;
    }
    .sig-space {
        height: 44px;
        text-align: center;
        vertical-align: top;
        font-size: 9px;
        padding-top: 4px;
    }
    .sig-label {
        border-top: 1px solid #000;
        text-align: center;
        font-size: 9px;
        padding: 3.5px 0;
        background-color: #f8fafc;
        font-weight: bold;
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

@if(isset($isDraft) && $isDraft)
    <div class="watermark">DRAFT</div>
@endif

<div class="sheet">
    <table class="main-table">
        <tr>
            <td colspan="5" class="title-cell">
                <span class="bold-underline-title">Final Procurement Request Form</span>
            </td>
        </tr>
        <tr>
            <td colspan="5" class="no-cell">
                <strong>No.</strong> &nbsp;&nbsp; <strong>{{ $procurement['no'] ?? '' }}</strong>
                @if(!empty($procurement['pr_awal_no']) && $procurement['pr_awal_no'] !== ($procurement['no'] ?? ''))
                    <span style="font-size: 9px; color: #334155;">&nbsp;(Ref. PR 1: {{ $procurement['pr_awal_no'] }})</span>
                @endif
            </td>
        </tr>

        @foreach($basicInfo as $row)
            <tr>
                <td class="label-col">{{ $row['label'] }}</td>
                <td colspan="4">{{ $row['value'] }}</td>
            </tr>
        @endforeach

        <tr>
            <td class="label-col">ORDER TYPE</td>
            @foreach($orderTypeCells as $cell)
                <td style="width: {{ $cell['width'] }};">
                    <span class="chk">{!! pr_form_checkbox($orderType[$cell['key']] ?? false) !!}</span>
                    {{ $cell['label'] }}
                </td>
            @endforeach
        </tr>

        <tr>
            <td class="label-col">BUDGET TYPE</td>
            <td colspan="2">
                <span class="chk">{!! pr_form_checkbox($budgetType === 'Budgeted') !!}</span> Budgeted
            </td>
            <td colspan="2">
                <span class="chk">{!! pr_form_checkbox($budgetType === 'Non Budgeted') !!}</span> Non Budgeted
            </td>
        </tr>

        <tr>
            <td class="label-col">SELECTED VENDOR</td>
            <td colspan="4">
                <strong>{{ $winner['vendor_name'] ?? '-' }}</strong>
                @if(!empty($winner['marketplace']))
                    ({{ $winner['marketplace'] }})
                @endif
                @if(!empty($winner['payment_method']))
                    &nbsp;|&nbsp; Payment: {{ $winner['payment_method'] }}
                    @if(!empty($winner['payment_bank'])) ({{ $winner['payment_bank'] }}) @endif
                @endif
            </td>
        </tr>

        @if(count($vendors) > 0)
            <tr>
                <td colspan="5" class="sub-header">Vendor Price Comparison</td>
            </tr>
            <tr>
                <th style="width: 24%; text-align: left; font-size: 9px;">Vendor Name</th>
                <th style="width: 19%; text-align: center; font-size: 9px;">Platform / Store</th>
                <th style="width: 20%; text-align: center; font-size: 9px;">Est. Delivery</th>
                <th style="width: 22%; text-align: right; font-size: 9px;">Total Price</th>
                <th style="width: 15%; text-align: center; font-size: 9px;">Status</th>
            </tr>
            @foreach($vendors as $v)
                <tr @if(!empty($v['is_winner'])) style="background-color: #f0fdf4;" @endif>
                    <td><strong>{{ $v['vendor_name'] }}</strong></td>
                    <td class="text-center">{{ $v['marketplace'] ?: '-' }}</td>
                    <td class="text-center">{{ $v['estimated_delivery'] ?: '-' }}</td>
                    <td class="text-right">Rp {{ number_format((float) ($v['total_price'] ?? 0), 0, ',', '.') }}</td>
                    <td class="text-center" style="font-size: 9px; font-weight: bold;">
                        {{ !empty($v['is_winner']) ? 'SELECTED' : '-' }}
                    </td>
                </tr>
            @endforeach
        @endif

        <tr>
            <td colspan="5" class="sub-header">Selected Vendor Item &amp; Cost Breakdown</td>
        </tr>
        <tr>
            <th style="width: 24%; text-align: center; font-size: 9px;">Item / Product Name</th>
            <th style="width: 19%; text-align: center; font-size: 9px;">Variant / SKU</th>
            <th style="width: 15%; text-align: center; font-size: 9px;">Qty</th>
            <th style="width: 20%; text-align: right; font-size: 9px;">Unit Price</th>
            <th style="width: 22%; text-align: right; font-size: 9px;">Subtotal</th>
        </tr>
        @forelse($winnerItems as $it)
            <tr>
                <td>{{ $it['product_name'] ?? '-' }}</td>
                <td class="text-center">
                    {{ trim(($it['variant'] ?? '') . (!empty($it['sku']) ? ' [' . $it['sku'] . ']' : '')) ?: '-' }}
                </td>
                <td class="text-center">{{ $it['quantity'] ?? 0 }}</td>
                <td class="text-right">Rp {{ number_format((float) ($it['unit_price'] ?? 0), 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format((float) ($it['subtotal'] ?? 0), 0, ',', '.') }}</td>
            </tr>
        @empty
            @foreach($procurement['purchase_items'] ?? [] as $pItem)
                <tr>
                    <td colspan="2">{{ $pItem['item'] ?? '-' }}</td>
                    <td class="text-center">{{ $pItem['quantity'] ?? 0 }}</td>
                    <td class="text-right">-</td>
                    <td class="text-right">-</td>
                </tr>
            @endforeach
        @endforelse

        @if($winner)
            <tr>
                <td colspan="4" class="text-right font-bold">Subtotal</td>
                <td class="text-right">Rp {{ number_format((float) ($winner['subtotal'] ?? 0), 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="4" class="text-right font-bold">Shipping Cost</td>
                <td class="text-right">Rp {{ number_format((float) ($winner['shipping_cost'] ?? 0), 0, ',', '.') }}</td>
            </tr>
            @if((float) ($winner['discount_voucher'] ?? 0) > 0)
                <tr>
                    <td colspan="4" class="text-right font-bold">Discount / Voucher</td>
                    <td class="text-right">- Rp {{ number_format((float) ($winner['discount_voucher'] ?? 0), 0, ',', '.') }}</td>
                </tr>
            @endif
            <tr>
                <td colspan="4" class="text-right font-bold">Tax (PPN)</td>
                <td class="text-right">Rp {{ number_format((float) ($winner['tax_ppn'] ?? 0), 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="4" class="text-right font-bold" style="background-color: #f1f5f9;">GRAND TOTAL</td>
                <td class="text-right font-bold" style="background-color: #f1f5f9;">Rp {{ number_format((float) ($winner['total_price'] ?? 0), 0, ',', '.') }}</td>
            </tr>
        @endif

        <tr>
            <td colspan="5" class="sub-header">Reason Choose Vendor</td>
        </tr>
        <tr>
            <td colspan="5" class="section-body">{!! pr_form_nl2p($procurement['reason_choose_vendor'] ?? '-') !!}</td>
        </tr>
    </table>

    @if(count($topSignatures) > 0)
        <table class="sign-table">
            <tr>
                @foreach ($topSignatures as $sign)
                    @php
                        $role = $sign['role'] ?? '';
                        $name = $sign['name'] ?? '';
                        $isApproved = $sign['approved'] ?? false;
                    @endphp
                    <td class="sig-col">
                        <div class="sig-box">
                            <div class="sig-space">
                                {{ $name }}
                                @if($isApproved)
                                    <div style="margin-top: 5px; font-size: 8px; color: #15803d; font-weight: bold;">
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
    @endif

    @if(count($bottomSignatures) > 0)
        <table class="sign-table">
            <tr>
                @foreach ($bottomSignatures as $sign)
                    @php
                        $role = $sign['role'] ?? '';
                        $name = $sign['name'] ?? '';
                        $isApproved = $sign['approved'] ?? false;
                    @endphp
                    <td class="sig-col">
                        <div class="sig-box">
                            <div class="sig-space">
                                {{ $name }}
                                @if($isApproved)
                                    <div style="margin-top: 5px; font-size: 8px; color: #15803d; font-weight: bold;">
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
    @endif
</div>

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