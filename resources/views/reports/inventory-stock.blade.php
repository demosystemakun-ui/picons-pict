@extends('layouts.app')

@section('title', 'Inventory Stock Report')
@section('page-title', 'Inventory Stock Report')

@section('content')
<style>
    .report-paper {
        font-family: Arial, Helvetica, sans-serif;
        color: #111827;
    }
    .report-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
    }
    .report-table th,
    .report-table td {
        border: 1px solid #4b5563;
        padding: 4px 7px;
        line-height: 1.3;
    }
    .report-table thead th {
        background-color: #d1d5db;
        font-weight: 700;
        text-align: center;
        color: #111827;
    }
    .report-section-row td {
        background-color: #e5e7eb;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .remark-input {
        width: 100%;
        border: none;
        background: transparent;
        text-align: center;
        font-size: 11px;
        color: #111827;
        padding: 0;
    }
    .remark-input:focus {
        outline: 1px dashed #2563eb;
        background: #eff6ff;
    }
    .sign-table {
        border-collapse: collapse;
        font-size: 11px;
    }
    .sign-table th,
    .sign-table td {
        border: 1px solid #4b5563;
        text-align: center;
        width: 135px;
    }
    .sign-table th {
        background-color: #e5e7eb;
        padding: 4px 6px;
        font-weight: 700;
    }
    .sign-table td.sign-space {
        height: 62px;
    }
    .sign-table td.sign-name {
        padding: 4px 6px;
        font-weight: 600;
    }

    @media print {
        body * {
            visibility: hidden;
        }
        #printable-report,
        #printable-report * {
            visibility: visible;
        }
        #printable-report {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            box-shadow: none !important;
            border: none !important;
            padding: 0 !important;
            margin: 0 !important;
            background: #ffffff !important;
        }
        .no-print {
            display: none !important;
        }
        .report-table thead th,
        .report-section-row td,
        .sign-table th {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    }
</style>

<div class="space-y-5 pb-12">

    {{-- PANEL FILTER & PENGATURAN CETAK (TIDAK IKUT TERCETAK) --}}
    <form method="GET" action="{{ route('reports.inventory-stock') }}"
          class="no-print bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-5 shadow-sm space-y-4">
        <input type="hidden" name="filter_applied" value="1">

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-gray-100 dark:border-gray-700 pb-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Filter &amp; Pengaturan Laporan</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Pilih bulan, divisi, dan penanda tangan sebelum mencetak PDF</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white px-3.5 py-2 text-xs font-semibold transition">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    <span>Terapkan Filter</span>
                </button>
                <button type="button" onclick="window.print()"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 text-xs font-semibold transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    <span>Print / Save PDF</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Bulan</label>
                <select name="month" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>
                            {{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}
                        </option>
                    @endfor
                </select>
            </div>

            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Tahun</label>
                <select name="year" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    @for($y = now()->year - 2; $y <= now()->year + 1; $y++)
                        <option value="{{ $y }}" {{ $year === $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>

            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Tanggal Tanda Tangan</label>
                <input type="date" name="sign_date" value="{{ $signDate }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </div>

            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Divisi yang Ditampilkan</label>
                <div class="flex flex-wrap items-center gap-3 pt-1.5">
                    @foreach(['exim' => 'Exim', 'domestic' => 'Domestic', 'office' => 'Office'] as $key => $label)
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-gray-700 dark:text-gray-200">
                            <input type="checkbox" name="divisions[]" value="{{ $key }}"
                                   {{ in_array($key, $selectedDivisions, true) ? 'checked' : '' }}
                                   class="rounded border-gray-300 text-blue-600">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs pt-1">
            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Prepared By</label>
                <input type="text" name="prepared_by" value="{{ $preparedBy }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </div>
            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Checked By</label>
                <input type="text" name="checked_by" value="{{ $checkedBy }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </div>
            <div>
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Approved By</label>
                <input type="text" name="approved_by" value="{{ $approvedBy }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </div>
        </div>
    </form>

    {{-- DOKUMEN KERTAS LAPORAN --}}
    <div id="printable-report" class="report-paper bg-white rounded-2xl border border-gray-200 shadow-sm p-8 overflow-x-auto">

        <div class="text-center mb-4">
            <h1 class="text-base font-bold uppercase tracking-wide text-gray-900">
                INVENTORY STOCK CONSUMABLE OPS {{ $monthTitle }}
            </h1>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 36px;">No</th>
                    <th style="min-width: 220px;">Item</th>
                    <th style="width: 72px;">Month</th>
                    <th style="width: 125px;">Arrival Stock Date</th>
                    <th style="width: 65px;">Stock In</th>
                    <th style="width: 55px;">Qty</th>
                    <th style="width: 65px;">Stock Out</th>
                    <th style="width: 72px;">Remaining</th>
                    <th style="width: 55px;">Qty</th>
                    <th style="width: 115px;">Remark</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sections as $section)
                    {{-- Sub-header Divisi (EXIM / DOMESTIC / OFFICE) --}}
                    <tr class="report-section-row">
                        <td colspan="10">{{ $section['label'] }}</td>
                    </tr>

                    @forelse($section['rows'] as $idx => $row)
                        <tr>
                            <td class="text-center">{{ $row['no'] }}</td>
                            <td>{{ $row['item_name'] }}</td>

                            @if($idx === 0)
                                <td rowspan="{{ count($section['rows']) }}" class="text-center font-semibold align-middle">
                                    {{ $monthCellLabel }}
                                </td>
                            @endif

                            <td class="text-center">{{ $row['arrival_date'] }}</td>
                            <td class="text-center">
                                {{ rtrim(rtrim(number_format($row['stock_in'], 2, '.', ''), '0'), '.') }}
                            </td>
                            <td class="text-center">{{ $row['unit'] }}</td>
                            <td class="text-center">
                                {{ rtrim(rtrim(number_format($row['stock_out'], 2, '.', ''), '0'), '.') }}
                            </td>
                            <td class="text-center font-semibold">
                                {{ rtrim(rtrim(number_format($row['remaining'], 2, '.', ''), '0'), '.') }}
                            </td>
                            <td class="text-center">{{ $row['unit'] }}</td>
                            <td class="text-center">
                                <input type="text" value="{{ $row['remark'] }}" class="remark-input" placeholder="-">
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-gray-500 py-3">
                                Tidak ada data stok untuk divisi {{ $section['label'] }}.
                            </td>
                        </tr>
                    @endforelse
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-gray-500 py-6">
                            Silakan pilih minimal satu divisi pada filter di atas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- BLOK TANDA TANGAN KANAN BAWAH --}}
        <div class="mt-6 flex justify-end">
            <div>
                <div class="text-right text-[11px] font-medium mb-1.5">
                    Patimban, {{ $signDateFormatted }}
                </div>
                <table class="sign-table">
                    <thead>
                        <tr>
                            <th>Prepared By,</th>
                            <th>Checked By,</th>
                            <th>Approved By,</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="sign-space"></td>
                            <td class="sign-space"></td>
                            <td class="sign-space"></td>
                        </tr>
                        <tr>
                            <td class="sign-name">{{ $preparedBy }}</td>
                            <td class="sign-name">{{ $checkedBy }}</td>
                            <td class="sign-name">{{ $approvedBy }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
@endsection
