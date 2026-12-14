@extends('layouts.app')

@section('title', 'Summary Purchase Consumable Operation')
@section('page-title', 'Summary Purchase Consumable Operation')

@section('content')
<style>
    .summary-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11.5px;
        color: #000;
        background: #fff;
    }
    .summary-table th,
    .summary-table td {
        border: 1px solid #111827;
        padding: 5px 7px;
        vertical-align: middle;
    }
    .summary-table thead th {
        background: #f3f4f6;
        font-weight: 700;
        text-align: center;
    }

    @page {
        size: A4 landscape;
        margin: 8mm;
    }

    @media print {
        .no-print { display: none !important; }
        body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        .summary-card { border: none !important; box-shadow: none !important; padding: 0 !important; overflow: visible !important; }
        .summary-table { font-size: 10px; }
        .summary-table th, .summary-table td { padding: 4px 6px; }
        .summary-group { break-inside: avoid; page-break-inside: avoid; }
    }
</style>

<div class="max-w-7xl mx-auto space-y-5 pb-12">

    {{-- HEADER & ACTIONS --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 no-print">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                Summary Purchase Consumable Operation
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Rekap barang lolos vendor comparison &amp; PO, lengkap dengan PIC, tanggal checkout, tanggal diterima, dan durasi lead time.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('reports.index') }}"
               class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50">
                Kembali
            </a>
            <button type="button"
                    onclick="window.print()"
                    class="rounded-lg bg-teal-600 hover:bg-teal-700 px-4 py-2 text-xs font-semibold text-white shadow-sm">
                Print Rekap (Landscape)
            </button>
        </div>
    </div>

    {{-- FILTER --}}
    <form method="GET"
          action="{{ route('reports.consumable-summary') }}"
          class="no-print bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Divisi</label>
            <select name="division" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">Semua Divisi</option>
                @foreach($divisions as $div)
                    <option value="{{ $div }}" {{ $division === $div ? 'selected' : '' }}>{{ $div }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">PIC</label>
            <input type="text" name="pic" value="{{ $pic }}" placeholder="Cari nama PIC..."
                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status Pengiriman</label>
            <select name="status" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">Semua</option>
                <option value="delivered" {{ $status === 'delivered' ? 'selected' : '' }}>Sudah Diterima</option>
                <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Menunggu Barang Sampai</option>
            </select>
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white">
                Terapkan
            </button>
            <a href="{{ route('reports.consumable-summary') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200">
                Reset
            </a>
        </div>
    </form>

    {{-- KPI RINGKAS --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 no-print">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500">Total PR / Batch</div>
            <div class="text-xl font-bold text-gray-900 dark:text-white mt-0.5">{{ $totalGroups }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500">Total Baris Item</div>
            <div class="text-xl font-bold text-teal-600 mt-0.5">{{ $totalItems }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500">Pending Delivery</div>
            <div class="text-xl font-bold text-amber-600 mt-0.5">{{ $pendingCount }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500">Rata-rata Lead Time</div>
            <div class="text-xl font-bold text-indigo-600 mt-0.5">{{ $avgLeadTime !== null ? $avgLeadTime . ' hari' : '-' }}</div>
        </div>
    </div>

    {{-- TABEL REKAP --}}
    <section class="summary-card bg-white rounded-2xl border border-gray-200 shadow-sm p-5 overflow-x-auto">
        <div class="text-center font-bold text-sm uppercase tracking-wide text-gray-900 mb-3">
            Summary Purchase Consumable Operation
        </div>

        <table class="summary-table">
            <thead>
                <tr>
                    <th style="width: 11%;">Number PR / Request Date</th>
                    <th style="width: 28%;">Item</th>
                    <th style="width: 10%;">Divisi</th>
                    <th style="width: 8%;">Qty</th>
                    <th style="width: 11%;">PIC</th>
                    <th style="width: 8%;">Procurement Date</th>
                    <th style="width: 8%;">Date of Order</th>
                    <th style="width: 8%;">Delivery Date</th>
                    <th style="width: 7%;">Order to Delivery (Days)</th>
                </tr>
            </thead>
            @forelse($groups as $group)
                @php $rowspan = $group->items->count(); @endphp
                <tbody class="summary-group">
                    @foreach($group->items as $i => $item)
                        <tr>
                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" class="font-mono text-[10.5px] align-top">
                                    <div class="font-bold">{{ $group->pr_no }}</div>
                                    <div class="text-gray-600">{{ $group->pr_date }}</div>
                                </td>
                            @endif

                            <td>{{ $item->item_name }}</td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" class="text-center font-medium">{{ $group->division }}</td>
                            @endif

                            <td class="text-center whitespace-nowrap">
                                {{ $item->qty }} {{ $item->unit }}
                            </td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" class="text-center">{{ $group->pic }}</td>
                                <td rowspan="{{ $rowspan }}" class="text-center whitespace-nowrap">{{ $group->procurement_date }}</td>
                                <td rowspan="{{ $rowspan }}" class="text-center whitespace-nowrap">{{ $group->order_date }}</td>
                                <td rowspan="{{ $rowspan }}" class="text-center whitespace-nowrap">
                                    @if($group->is_delivered)
                                        {{ $group->delivery_date }}
                                    @else
                                        <span class="text-amber-700 font-semibold">Pending</span>
                                    @endif
                                </td>
                                <td rowspan="{{ $rowspan }}" class="text-center font-bold whitespace-nowrap">
                                    {{ $group->lead_time_days !== null ? $group->lead_time_days : '-' }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="9" class="text-center py-8 text-gray-500">
                            Belum ada data procurement yang lolos vendor comparison.
                        </td>
                    </tr>
                </tbody>
            @endforelse
        </table>
    </section>
</div>
@endsection