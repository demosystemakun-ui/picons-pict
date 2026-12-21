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
                    onclick="openManualModal()"
                    class="rounded-lg bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white shadow-sm">
                + Add Manual Data
            </button>
            <button type="button"
                    onclick="window.print()"
                    class="rounded-lg bg-teal-600 hover:bg-teal-700 px-4 py-2 text-xs font-semibold text-white shadow-sm">
                Print Rekap (Landscape)
            </button>
        </div>
    </div>

    {{-- NOTIFIKASI --}}
    @if(session('success'))
        <div class="no-print rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="no-print rounded-xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm">
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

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
                                    @if(!empty($group->is_manual))
                                        <div class="mt-1 flex items-center gap-2 no-print font-sans">
                                            <span class="inline-block rounded bg-indigo-100 text-indigo-700 px-1.5 py-0.5 text-[9px] font-semibold">Manual</span>
                                            <form method="POST" action="{{ route('reports.consumable-summary.manual.destroy', $group->manual_id) }}"
                                                  onsubmit="return confirm('Hapus data manual ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[10px] text-rose-600 hover:underline font-semibold">Hapus</button>
                                            </form>
                                        </div>
                                    @endif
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

{{-- MODAL INPUT DATA MANUAL --}}
<div id="manualModal" class="no-print fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4 overflow-y-auto">
    <div class="w-full max-w-3xl rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xl overflow-hidden my-8">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700">
            <div>
                <h2 class="text-base font-bold text-gray-900 dark:text-white">Tambah Data Manual (Historis / Non-Sistem)</h2>
                <p class="text-xs text-gray-500">Data akan digabung ke rekap &amp; ikut tercetak di laporan.</p>
            </div>
            <button type="button" onclick="closeManualModal()" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>

        <form method="POST" action="{{ route('reports.consumable-summary.manual.store') }}" class="p-5 space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Number PR *</label>
                    <input type="text" name="pr_no" required placeholder="Contoh: 342/PR/OPS/PICT-..."
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Request Date *</label>
                    <input type="date" name="pr_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Divisi *</label>
                    <select name="division" required class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="Office">Office</option>
                        <option value="Exim">Exim</option>
                        <option value="Domestic">Domestic</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">PIC *</label>
                    <input type="text" name="pic" required placeholder="Nama PIC"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Procurement Date *</label>
                    <input type="date" name="procurement_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Date of Order *</label>
                    <input type="date" name="order_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Vendor (Opsional)</label>
                    <input type="text" name="vendor_name" placeholder="Nama vendor / toko"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Delivery Date (Kosong = Pending)</label>
                    <input type="date" name="delivery_date"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                </div>
            </div>

            <div class="border-t border-gray-200 dark:border-gray-700 pt-4">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-gray-800 dark:text-gray-200 uppercase">Daftar Item</label>
                    <button type="button" onclick="addManualItemRow()"
                            class="rounded-md bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 px-2.5 py-1 text-xs font-semibold text-gray-800 dark:text-gray-100">
                        + Tambah Baris
                    </button>
                </div>

                <div id="manualItemsWrapper" class="space-y-2">
                    <div class="grid grid-cols-12 gap-2 items-center manual-item-row">
                        <input type="text" name="items[0][item_name]" required placeholder="Nama item..."
                               class="col-span-6 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
                        <input type="number" step="0.01" min="0.01" name="items[0][qty]" required placeholder="Qty" value="1"
                               class="col-span-2 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
                        <input type="text" name="items[0][unit]" required placeholder="Satuan" value="Pcs"
                               class="col-span-3 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
                        <button type="button" onclick="removeManualItemRow(this)" class="col-span-1 text-rose-500 hover:text-rose-700 text-sm font-bold text-center">&times;</button>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-200 dark:border-gray-700">
                <button type="button" onclick="closeManualModal()" class="rounded-lg border border-gray-300 px-4 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200">
                    Batal
                </button>
                <button type="submit" class="rounded-lg bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white">
                    Simpan Data Manual
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let manualItemIndex = 1;

    function openManualModal() {
        const modal = document.getElementById('manualModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeManualModal() {
        const modal = document.getElementById('manualModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function addManualItemRow() {
        const wrapper = document.getElementById('manualItemsWrapper');
        const row = document.createElement('div');
        row.className = 'grid grid-cols-12 gap-2 items-center manual-item-row';
        row.innerHTML = `
            <input type="text" name="items[${manualItemIndex}][item_name]" required placeholder="Nama item..."
                   class="col-span-6 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
            <input type="number" step="0.01" min="0.01" name="items[${manualItemIndex}][qty]" required placeholder="Qty" value="1"
                   class="col-span-2 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
            <input type="text" name="items[${manualItemIndex}][unit]" required placeholder="Satuan" value="Pcs"
                   class="col-span-3 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 py-1.5">
            <button type="button" onclick="removeManualItemRow(this)" class="col-span-1 text-rose-500 hover:text-rose-700 text-sm font-bold text-center">&times;</button>
        `;
        wrapper.appendChild(row);
        manualItemIndex++;
    }

    function removeManualItemRow(btn) {
        const rows = document.querySelectorAll('.manual-item-row');
        if (rows.length > 1) {
            btn.closest('.manual-item-row').remove();
        }
    }
</script>
@endsection
