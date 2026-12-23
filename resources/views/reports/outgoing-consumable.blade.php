@extends('layouts.app')

@section('title', 'Outgoing Consumable')
@section('page-title', 'Outgoing Consumable')

@section('content')
<style>
    .outgoing-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
        color: #000;
        background: #fff;
    }
    .outgoing-table th,
    .outgoing-table td {
        border: 1px solid #111827;
        padding: 7px 9px;
        vertical-align: middle;
    }
    .outgoing-table thead th {
        background: #f3f4f6;
        font-weight: 700;
        text-align: center;
    }

    @page {
        size: A4 portrait;
        margin: 10mm;
    }

    @media print {
        .no-print { display: none !important; }
        body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        .outgoing-card { border: none !important; box-shadow: none !important; padding: 0 !important; }
        .outgoing-table { font-size: 10.5px; }
        .outgoing-table th, .outgoing-table td { padding: 5px 7px; }
        .outgoing-group { break-inside: avoid; page-break-inside: avoid; }
    }
</style>

<div class="max-w-5xl mx-auto space-y-5 pb-12">

    {{-- HEADER & ACTIONS --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 no-print">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                Outgoing Consumable
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Laporan pemakaian barang consumable per bulan lengkap dengan PIC dan status verifikasi sistem.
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
                Print Report (A4 Portrait)
            </button>
        </div>
    </div>

    {{-- FILTER --}}
    <form method="GET"
          action="{{ route('reports.outgoing-consumable') }}"
          class="no-print bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-4 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Bulan</label>
            <select name="month" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}" {{ (int)$month === $m ? 'selected' : '' }}>
                        {{ \Carbon\Carbon::create()->month($m)->format('F') }}
                    </option>
                @endfor
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Tahun</label>
            <input type="number" name="year" value="{{ $year }}" min="2020" max="2100"
                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Departemen</label>
            <select name="department" class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">Semua</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept->id }}" {{ (string)$department === (string)$dept->id ? 'selected' : '' }}>
                        {{ $dept->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">PIC</label>
            <input type="text" name="pic" value="{{ $pic }}" placeholder="Cari nama PIC..."
                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white">
                Terapkan
            </button>
            <a href="{{ route('reports.outgoing-consumable') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200">
                Reset
            </a>
        </div>
    </form>

    {{-- TABEL OUTGOING CONSUMABLE --}}
    <section class="outgoing-card bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
        <div class="text-center mb-4">
            <h2 class="font-bold text-base uppercase tracking-wide text-gray-900">
                Outgoing Consumable
            </h2>
            <p class="text-xs font-medium text-gray-600 mt-0.5">{{ $monthTitle }}</p>
        </div>

        <table class="outgoing-table">
            <thead>
                <tr>
                    <th style="width: 6%;">No</th>
                    <th style="width: 14%;">Date</th>
                    <th style="width: 39%;">Purpose</th>
                    <th style="width: 10%;">Qty</th>
                    <th style="width: 14%;">PIC</th>
                    <th style="width: 17%;">Verified / Log</th>
                </tr>
            </thead>
            @forelse($groups as $group)
                @php $rowspan = $group->items->count(); @endphp
                <tbody class="outgoing-group">
                    @foreach($group->items as $i => $item)
                        <tr>
                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" class="text-center font-medium">{{ $group->no }}</td>
                                <td rowspan="{{ $rowspan }}" class="text-center whitespace-nowrap">{{ $group->date }}</td>
                            @endif

                            <td>{{ $item->purpose }}</td>
                            <td class="text-center whitespace-nowrap font-medium">{{ $item->qty }}</td>

                            @if($i === 0)
                                <td rowspan="{{ $rowspan }}" class="text-center">{{ $group->pic }}</td>
                                <td rowspan="{{ $rowspan }}" class="text-center text-[10.5px] leading-tight">
                                    <div class="inline-block rounded bg-emerald-50 border border-emerald-200 text-emerald-700 px-1.5 py-0.5 font-semibold">
                                        &#10003; Verified
                                    </div>
                                    <div class="text-gray-600 mt-0.5">{{ $group->verified_at }}</div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="6" class="text-center py-8 text-gray-500">
                            Belum ada data pemakaian consumable pada periode ini.
                        </td>
                    </tr>
                </tbody>
            @endforelse
        </table>

        <div class="mt-3 text-[11px] font-semibold text-gray-700">
            {{ $formCode }}
        </div>
    </section>
</div>
@endsection
