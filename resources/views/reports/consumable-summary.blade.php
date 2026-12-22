@extends('layouts.app')

@section('title', 'Summary Purchase Consumable Operation')

@push('styles')
<style>
    @media print {
        .no-print { display: none !important; }
        body { background: #fff !important; }
        .print-container { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
        table { font-size: 11px !important; }
        th, td { border: 1px solid #000 !important; padding: 4px 6px !important; }
    }
</style>
@endpush

@section('content')
<div class="mx-auto max-w-full px-4 py-6 sm:px-6 lg:px-8 print-container">

    {{-- Header & Action Buttons --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between no-print">
        <div>
            <nav class="mb-1 text-xs text-slate-500">
                <a href="{{ url('/') }}" class="hover:text-indigo-600">Home</a>
                <span class="mx-1">/</span>
                <a href="{{ route('reports.index') }}" class="hover:text-indigo-600">Reports</a>
                <span class="mx-1">/</span>
                <span class="text-slate-700 font-medium">Summary Purchase Consumable</span>
            </nav>
            <h1 class="text-xl font-bold text-slate-900">Summary Purchase Consumable Operation</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="openAddManualModal()"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">
                + Add Manual Data
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
                Cetak Laporan
            </button>
        </div>
    </div>

    {{-- Flash Messages --}}
    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 no-print">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 no-print">
            <p class="font-semibold mb-1">Terjadi kesalahan input:</p>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Filter Form --}}
    <form method="GET" action="{{ route('reports.consumable-summary') }}"
          class="mb-6 rounded-xl border border-slate-200 bg-white p-4 shadow-sm no-print">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-6">
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">Divisi</label>
                <select name="division"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                    <option value="">Semua Divisi</option>
                    @foreach ($divisions as $div)
                        <option value="{{ $div }}" {{ $division === $div ? 'selected' : '' }}>{{ $div }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">PIC</label>
                <input type="text" name="pic" value="{{ $pic }}" placeholder="Cari nama PIC..."
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">Status</label>
                <select name="status"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                    <option value="">Semua Status</option>
                    <option value="delivered" {{ $status === 'delivered' ? 'selected' : '' }}>Delivered</option>
                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending</option>
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">Dari Tanggal PR</label>
                <input type="date" name="start_date" value="{{ $startDate }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">Sampai Tanggal PR</label>
                <input type="date" name="end_date" value="{{ $endDate }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    Terapkan
                </button>
                <a href="{{ route('reports.consumable-summary') }}"
                   class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- KPI Cards --}}
    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4 no-print">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-slate-500">Total PR</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $totalGroups }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-slate-500">Total Item</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $totalItems }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-slate-500">Pending Delivery</p>
            <p class="mt-1 text-2xl font-bold text-amber-600">{{ $pendingCount }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium text-slate-500">Rata-rata Lead Time</p>
            <p class="mt-1 text-2xl font-bold text-indigo-600">
                {{ !is_null($avgLeadTime) ? $avgLeadTime . ' hari' : '-' }}
            </p>
        </div>
    </div>

    {{-- Print Header --}}
    <div class="mb-4 hidden print:block text-center">
        <h2 class="text-lg font-bold uppercase tracking-wide">Summary Purchase Consumable Operation</h2>
        @if($startDate || $endDate)
            <p class="text-xs text-slate-600">Periode: {{ $startDate ?: '-' }} s/d {{ $endDate ?: '-' }}</p>
        @endif
    </div>

    {{-- Main Table --}}
    <div class="overflow-x-auto rounded-xl border border-slate-300 bg-white shadow-sm">
        <table class="min-w-full border-collapse text-sm">
            <thead>
                <tr class="bg-slate-100 text-center text-xs font-bold uppercase tracking-wider text-slate-700">
                    <th class="border border-slate-300 px-3 py-2.5">Number PR</th>
                    <th class="border border-slate-300 px-3 py-2.5">Item</th>
                    <th class="border border-slate-300 px-3 py-2.5">Divisi</th>
                    <th class="border border-slate-300 px-3 py-2.5">Qty</th>
                    <th class="border border-slate-300 px-3 py-2.5">PIC</th>
                    <th class="border border-slate-300 px-3 py-2.5">Vendor</th>
                    <th class="border border-slate-300 px-3 py-2.5">Procurement Date</th>
                    <th class="border border-slate-300 px-3 py-2.5">Date of Order</th>
                    <th class="border border-slate-300 px-3 py-2.5">Delivery Date</th>
                    <th class="border border-slate-300 px-3 py-2.5">Lead Time (Days)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($groups as $group)
                    @php $rowspan = max(1, $group->items->count()); @endphp
                    @foreach ($group->items as $index => $item)
                        <tr class="hover:bg-slate-50/70">
                            @if ($index === 0)
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle">
                                    <div class="font-bold text-slate-900">{{ $group->pr_no }}</div>
                                    <div class="text-xs text-slate-500">{{ $group->pr_date }}</div>

                                    @if ($group->is_manual)
                                        <span class="mt-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 no-print">
                                            Manual
                                        </span>
                                        <div class="mt-1.5 flex items-center justify-center gap-2 no-print">
                                            <button type="button"
                                                    onclick='openEditManualModal(@json($group))'
                                                    class="text-xs font-medium text-indigo-600 hover:text-indigo-800 hover:underline">
                                                Edit
                                            </button>
                                            <form action="{{ route('reports.consumable-summary.manual.destroy', $group->manual_id) }}"
                                                  method="POST"
                                                  onsubmit="return confirm('Hapus data manual ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="text-xs font-medium text-rose-600 hover:text-rose-800 hover:underline">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            @endif

                            <td class="border border-slate-300 px-3 py-1.5 text-slate-800">
                                {{ $item->item_name }}
                            </td>

                            @if ($index === 0)
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle font-semibold text-slate-800">
                                    {{ $group->division }}
                                </td>
                            @endif

                            <td class="border border-slate-300 px-3 py-1.5 text-center whitespace-nowrap text-slate-800">
                                {{ $item->qty }} {{ $item->unit }}
                            </td>

                            @if ($index === 0)
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle text-slate-800">
                                    {{ $group->pic }}
                                </td>
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle text-slate-700">
                                    {{ $group->vendor_name }}
                                </td>
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle whitespace-nowrap text-slate-800">
                                    {{ $group->procurement_date }}
                                </td>
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle whitespace-nowrap text-slate-800">
                                    {{ $group->order_date }}
                                </td>
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle whitespace-nowrap">
                                    @if ($group->is_delivered)
                                        <span class="text-slate-800">{{ $group->delivery_date }}</span>
                                    @else
                                        <span class="inline-block rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                            Pending
                                        </span>
                                    @endif
                                </td>
                                <td rowspan="{{ $rowspan }}" class="border border-slate-300 px-3 py-2 text-center align-middle font-bold text-slate-900">
                                    {{ !is_null($group->lead_time_days) ? $group->lead_time_days : '-' }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="10" class="border border-slate-300 px-4 py-8 text-center text-sm text-slate-500">
                            Belum ada data transaksi consumable pada filter ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Modal Tambah Data Manual --}}
<div id="addManualModal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 no-print">
    <div class="w-full max-w-3xl rounded-2xl bg-white shadow-xl">
        <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">Tambah Data Manual (Historis / Non-Sistem)</h3>
                <p class="text-xs text-slate-500">Data akan digabung ke rekap &amp; ikut tercetak di laporan.</p>
            </div>
            <button type="button" onclick="closeAddManualModal()"
                    class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                ✕
            </button>
        </div>

        <form method="POST" action="{{ route('reports.consumable-summary.manual.store') }}" class="p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Number PR *</label>
                    <input type="text" name="pr_no" required placeholder="Contoh: 342/PR/OPS/PICT-..."
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Request Date *</label>
                    <input type="date" name="pr_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Divisi *</label>
                    <select name="division" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                        <option value="Office">Office</option>
                        <option value="Exim">Exim</option>
                        <option value="Domestic">Domestic</option>
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">PIC *</label>
                    <input type="text" name="pic" required placeholder="Nama PIC"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Procurement Date *</label>
                    <input type="date" name="procurement_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Date of Order *</label>
                    <input type="date" name="order_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>

                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Vendor (Opsional)</label>
                    <input type="text" name="vendor_name" placeholder="Nama vendor / toko"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Delivery Date (Kosong = Pending)</label>
                    <input type="date" name="delivery_date"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
            </div>

            <div class="pt-2">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-700">Daftar Item</span>
                    <button type="button" onclick="addManualItemRow()"
                            class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        + Tambah Baris
                    </button>
                </div>

                <div id="addItemsContainer" class="max-h-60 space-y-2 overflow-y-auto pr-1">
                    <div class="flex items-center gap-2">
                        <input type="text" name="items[0][item_name]" placeholder="Nama item..." required
                               class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
                        <input type="number" step="0.01" min="0.01" name="items[0][qty]" value="1" required
                               class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
                        <input type="text" name="items[0][unit]" value="Pcs" placeholder="Pcs" required
                               class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
                        <button type="button" onclick="this.parentElement.remove()"
                                class="rounded-lg px-2 py-1 text-rose-500 hover:bg-rose-50">
                            ✕
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" onclick="closeAddManualModal()"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    Simpan Data Manual
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Data Manual --}}
<div id="editManualModal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 no-print">
    <div class="w-full max-w-3xl rounded-2xl bg-white shadow-xl">
        <div class="flex items-start justify-between border-b border-slate-100 px-6 py-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">Edit Data Manual (Historis / Non-Sistem)</h3>
                <p class="text-xs text-slate-500">Perubahan akan langsung memperbarui rekap &amp; laporan cetak.</p>
            </div>
            <button type="button" onclick="closeEditManualModal()"
                    class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                ✕
            </button>
        </div>

        <form id="editManualForm" method="POST" action="" class="p-6 space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Number PR *</label>
                    <input type="text" name="pr_no" id="edit_pr_no" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Request Date *</label>
                    <input type="date" name="pr_date" id="edit_pr_date" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Divisi *</label>
                    <select name="division" id="edit_division" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                        <option value="Office">Office</option>
                        <option value="Exim">Exim</option>
                        <option value="Domestic">Domestic</option>
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">PIC *</label>
                    <input type="text" name="pic" id="edit_pic" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Procurement Date *</label>
                    <input type="date" name="procurement_date" id="edit_procurement_date" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Date of Order *</label>
                    <input type="date" name="order_date" id="edit_order_date" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>

                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Vendor (Opsional)</label>
                    <input type="text" name="vendor_name" id="edit_vendor_name"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Delivery Date (Kosong = Pending)</label>
                    <input type="date" name="delivery_date" id="edit_delivery_date"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                </div>
            </div>

            <div class="pt-2">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wide text-slate-700">Daftar Item</span>
                    <button type="button" onclick="addEditItemRow()"
                            class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        + Tambah Baris
                    </button>
                </div>

                <div id="editItemsContainer" class="max-h-60 space-y-2 overflow-y-auto pr-1"></div>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" onclick="closeEditManualModal()"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Batal
                </button>
                <button type="submit"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let addItemIndex = 1;
    let editItemIndex = 0;

    function openAddManualModal() {
        const modal = document.getElementById('addManualModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeAddManualModal() {
        const modal = document.getElementById('addManualModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function addManualItemRow() {
        const container = document.getElementById('addItemsContainer');
        const idx = addItemIndex++;

        const row = document.createElement('div');
        row.className = 'flex items-center gap-2';
        row.innerHTML = `
            <input type="text" name="items[${idx}][item_name]" placeholder="Nama item..." required
                   class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <input type="number" step="0.01" min="0.01" name="items[${idx}][qty]" value="1" required
                   class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <input type="text" name="items[${idx}][unit]" value="Pcs" placeholder="Pcs" required
                   class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <button type="button" onclick="this.parentElement.remove()"
                    class="rounded-lg px-2 py-1 text-rose-500 hover:bg-rose-50">
                ✕
            </button>
        `;
        container.appendChild(row);
    }

    function openEditManualModal(group) {
        const modal = document.getElementById('editManualModal');
        const form = document.getElementById('editManualForm');

        form.action = `{{ url('/reports/consumable-summary/manual') }}/${group.manual_id}`;

        document.getElementById('edit_pr_no').value = group.pr_no ?? '';
        document.getElementById('edit_pr_date').value = group.pr_date_raw ?? '';
        document.getElementById('edit_division').value = group.division ?? 'Office';
        document.getElementById('edit_pic').value = group.pic ?? '';
        document.getElementById('edit_vendor_name').value = group.vendor_name_raw ?? '';
        document.getElementById('edit_procurement_date').value = group.procurement_date_raw ?? '';
        document.getElementById('edit_order_date').value = group.order_date_raw ?? '';
        document.getElementById('edit_delivery_date').value = group.delivery_date_raw ?? '';

        const container = document.getElementById('editItemsContainer');
        container.innerHTML = '';
        editItemIndex = 0;

        if (Array.isArray(group.items) && group.items.length > 0) {
            group.items.forEach(item => addEditItemRow(item.item_name, item.qty, item.unit));
        } else {
            addEditItemRow();
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeEditManualModal() {
        const modal = document.getElementById('editManualModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function addEditItemRow(name = '', qty = '1', unit = 'Pcs') {
        const container = document.getElementById('editItemsContainer');
        const idx = editItemIndex++;

        const row = document.createElement('div');
        row.className = 'flex items-center gap-2';
        row.innerHTML = `
            <input type="text" name="items[${idx}][item_name]" value="${escapeHtml(name)}" placeholder="Nama item..." required
                   class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <input type="number" step="0.01" min="0.01" name="items[${idx}][qty]" value="${qty}" required
                   class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <input type="text" name="items[${idx}][unit]" value="${escapeHtml(unit)}" placeholder="Pcs" required
                   class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
            <button type="button" onclick="this.parentElement.remove()"
                    class="rounded-lg px-2 py-1 text-rose-500 hover:bg-rose-50">
                ✕
            </button>
        `;
        container.appendChild(row);
    }

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }
</script>
@endsection
