@extends('layouts.app')

@section('title', 'Create Liquidation Form')
@section('page-title', 'Create Liquidation Form')

@section('content')
@php
    $user = auth()->user();
    $romans = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII'];
    $fallbackNumber = '01/OPS-PICT/LQF/' . $romans[(int) now()->format('n')] . '/' . now()->format('Y');
@endphp

<div class="max-w-6xl mx-auto pb-12 space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Create Liquidation Form</h1>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                Pertanggungjawaban realisasi dana Cash Advance — PT Patimban International Car Terminal
            </p>
        </div>
        <a href="{{ route('liquidations.index') }}"
           class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Kembali</span>
        </a>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-800 p-4 text-xs text-red-700 dark:text-red-300">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('liquidations.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf

        {{-- CARD 1: HEADER & REFERENSI CASH ADVANCE --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-purple-900 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold tracking-wider uppercase">LIQUIDATION FORM</h2>
                    <p class="text-[11px] text-purple-200">PT PATIMBAN INTERNATIONAL CAR TERMINAL</p>
                </div>
                <div class="sm:w-64">
                    <input type="text"
                           name="number"
                           value="{{ old('number', $defaultNumber ?? $fallbackNumber) }}"
                           required
                           placeholder="03/OPS-PICT/LQF/IV/2026"
                           class="w-full rounded-lg bg-white/10 border border-white/25 px-3 py-1.5 text-xs font-bold text-white placeholder-purple-200 focus:outline-none focus:ring-2 focus:ring-white/50">
                </div>
            </div>

            <div class="p-6 space-y-6">
                @if(isset($cashAdvances) && $cashAdvances->count() > 0)
                    <div class="rounded-xl bg-purple-50/70 dark:bg-purple-950/30 border border-purple-200 dark:border-purple-800/60 p-4">
                        <label class="block text-xs font-semibold text-purple-900 dark:text-purple-300 mb-1.5">
                            Ambil Data dari Cash Advance (Opsional)
                        </label>
                        <select id="caSelector" name="cash_advance_id"
                                class="w-full rounded-lg border-purple-300 dark:border-purple-700 dark:bg-gray-800 dark:text-white text-xs">
                            <option value="">-- Input Manual / Pilih Cash Advance --</option>
                            @foreach($cashAdvances as $ca)
                                <option value="{{ $ca['id'] }}"
                                        data-date="{{ $ca['date'] ?? '' }}"
                                        data-by="{{ $ca['by'] ?? '' }}"
                                        data-dept="{{ $ca['department'] ?? 'Ops' }}"
                                        data-amount="{{ $ca['amount'] ?? 0 }}">
                                    {{ $ca['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                    {{-- KOLOM KIRI --}}
                    <div class="space-y-4">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 border-b border-gray-100 dark:border-gray-700 pb-1.5">
                            Informasi Pelapor (Liquidation)
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">DATE <span class="text-red-500">*</span></label>
                            <input type="date" id="liquidationDate" name="request_date"
                                   value="{{ old('request_date', now()->format('Y-m-d')) }}" required
                                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">CREATED By <span class="text-red-500">*</span></label>
                            <input type="text" id="createdByName" name="created_by_name"
                                   value="{{ old('created_by_name', $user->name ?? '') }}" required
                                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">DEPARTMENT</label>
                                <input type="text" name="department"
                                       value="{{ old('department', $user->department->name ?? 'Operation') }}"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </div>
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">POSITION</label>
                                <input type="text" name="position"
                                       value="{{ old('position', 'Operator') }}"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Attachment</label>
                                <input type="text" name="attachment"
                                       value="{{ old('attachment', 'Cash Advance') }}"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </div>
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Upload Nota / Bukti</label>
                                <input type="file" name="attachment_file" accept=".pdf,.jpg,.jpeg,.png"
                                       class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100">
                            </div>
                        </div>
                    </div>

                    {{-- KOLOM KANAN --}}
                    <div class="space-y-4">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 border-b border-gray-100 dark:border-gray-700 pb-1.5">
                            Referensi Request Cash Advance
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">REQUEST CA Date</label>
                            <input type="date" id="requestCaDate" name="request_ca_date"
                                   value="{{ old('request_ca_date') }}"
                                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">REQUEST CA By</label>
                            <input type="text" id="requestCaBy" name="request_ca_by"
                                   value="{{ old('request_ca_by', $user->name ?? '') }}"
                                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">DEPARTMENT (CA)</label>
                                <input type="text" id="caDepartment" name="ca_department"
                                       value="{{ old('ca_department', 'Ops') }}"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </div>
                            <div>
                                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">Cost Department</label>
                                <input type="text" id="costDepartment" name="cost_department"
                                       value="{{ old('cost_department', 'Ops') }}"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 dark:text-gray-300 mb-1">
                                Nominal Cash Advance (DEBIT — Rp) <span class="text-red-500">*</span>
                            </label>
                            <input type="number" step="1" min="0" id="totalDebitInput" name="total_debit"
                                   value="{{ old('total_debit', 0) }}" required
                                   oninput="recalculateLiquidation()"
                                   class="w-full rounded-lg border-purple-300 dark:border-purple-700 dark:bg-gray-700 dark:text-white text-sm font-bold">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- CARD 2: TABEL RINCIAN DEBIT & KREDIT --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Rincian Transaksi (Debit &amp; Kredit)</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Baris 1 menampilkan Cash Advance (Debit), baris 2 (a, b, c...) untuk rincian pengeluaran (Kredit)</p>
                </div>
                <button type="button" onclick="addLiquidationRow()"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-purple-800 hover:bg-purple-700 text-white px-3.5 py-2 text-xs font-semibold transition">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Item</span>
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="bg-purple-900 text-white uppercase text-[11px]">
                            <th class="py-2.5 px-3 text-center w-12 border border-purple-800">NO</th>
                            <th class="py-2.5 px-3 text-left min-w-[230px] border border-purple-800">ITEM DESCRIPTION</th>
                            <th class="py-2.5 px-3 text-center w-40 border border-purple-800">DATE</th>
                            <th class="py-2.5 px-3 text-center w-24 border border-purple-800">QTY</th>
                            <th class="py-2.5 px-3 text-center w-28 border border-purple-800">UNIT</th>
                            <th class="py-2.5 px-3 text-right w-40 border border-purple-800">DEBIT</th>
                            <th class="py-2.5 px-3 text-right w-44 border border-purple-800">KREDIT (Rp)</th>
                            <th class="py-2.5 px-2 text-center w-12 border border-purple-800"></th>
                        </tr>
                    </thead>
                    <tbody id="liquidationTableBody" class="divide-y divide-gray-200 dark:divide-gray-700">
                        {{-- Baris 1: Cash Advance --}}
                        <tr class="bg-gray-50/80 dark:bg-gray-900/40 font-semibold">
                            <td class="py-2.5 px-3 text-center">1</td>
                            <td class="py-2.5 px-3">Cash Advance</td>
                            <td id="previewCaDate" class="py-2.5 px-3 text-center text-gray-600 dark:text-gray-300">-</td>
                            <td class="py-2.5 px-3 text-center"></td>
                            <td class="py-2.5 px-3 text-center"></td>
                            <td id="previewDebitCell" class="py-2.5 px-3 text-right font-bold text-gray-900 dark:text-white">Rp 0</td>
                            <td class="py-2.5 px-3 text-right"></td>
                            <td class="py-2.5 px-2 text-center"></td>
                        </tr>

                        {{-- Baris 2: Likuidasi --}}
                        <tr class="bg-gray-50/80 dark:bg-gray-900/40 font-semibold">
                            <td class="py-2.5 px-3 text-center">2</td>
                            <td class="py-2.5 px-3">Likuidasi</td>
                            <td id="previewLiqDate" class="py-2.5 px-3 text-center text-gray-600 dark:text-gray-300">-</td>
                            <td class="py-2.5 px-3 text-center"></td>
                            <td class="py-2.5 px-3 text-center"></td>
                            <td class="py-2.5 px-3 text-right"></td>
                            <td class="py-2.5 px-3 text-right"></td>
                            <td class="py-2.5 px-2 text-center"></td>
                        </tr>

                        {{-- Baris Item Pengeluaran (a, b, c...) --}}
                        <tr class="liq-item-row">
                            <td class="py-2 px-3 text-center font-semibold row-letter">a</td>
                            <td class="py-2 px-3">
                                <input type="text" name="items[0][description]" required
                                       placeholder="Contoh: SpeedGun Bushnell"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </td>
                            <td class="py-2 px-3">
                                <input type="date" name="items[0][date]"
                                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </td>
                            <td class="py-2 px-3">
                                <input type="number" step="0.01" min="0.01" name="items[0][qty]" value="1" required
                                       class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </td>
                            <td class="py-2 px-3">
                                <input type="text" name="items[0][unit]" value="Pcs" list="unitOptions"
                                       class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                            </td>
                            <td class="py-2 px-3"></td>
                            <td class="py-2 px-3">
                                <input type="number" step="1" min="0" name="items[0][price]" value="0" required
                                       oninput="recalculateLiquidation()"
                                       class="w-full text-right rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-semibold credit-input">
                            </td>
                            <td class="py-2 px-2 text-center">
                                <button type="button" onclick="removeLiquidationRow(this)"
                                        class="text-red-500 hover:text-red-700 p-1" title="Hapus baris">
                                    ✕
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="text-xs font-bold">
                        <tr class="border-t-2 border-gray-300 dark:border-gray-600">
                            <td colspan="4"></td>
                            <td class="py-2 px-3 text-right border border-gray-200 dark:border-gray-700">Total Debit</td>
                            <td id="summaryTotalDebit" class="py-2 px-3 text-right border border-gray-200 dark:border-gray-700">Rp 0</td>
                            <td class="py-2 px-3 border border-gray-200 dark:border-gray-700"></td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="4"></td>
                            <td class="py-2 px-3 text-right border border-gray-200 dark:border-gray-700">Total Credit</td>
                            <td class="py-2 px-3 border border-gray-200 dark:border-gray-700"></td>
                            <td id="summaryTotalCredit" class="py-2 px-3 text-right border border-gray-200 dark:border-gray-700">Rp 0</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="4"></td>
                            <td id="summaryDiffLabel" class="py-2 px-3 text-right bg-yellow-300 text-gray-900 border border-gray-400">
                                Debt to PICT
                            </td>
                            <td class="py-2 px-3 border border-gray-200 dark:border-gray-700"></td>
                            <td id="summaryDiffAmount" class="py-2 px-3 text-right bg-yellow-300 text-gray-900 border border-gray-400">
                                Rp 0
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <datalist id="unitOptions">
                <option value="Pcs">
                <option value="Unit">
                <option value="Pack">
                <option value="Box">
                <option value="Set">
                <option value="Rim">
                <option value="Roll">
                <option value="Liter">
                @foreach($units ?? [] as $u)
                    <option value="{{ $u->name }}">
                @endforeach
            </datalist>
        </div>

        {{-- CARD 3: 5 KOTAK PENGESAHAN / TANDA TANGAN --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 space-y-4">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Pengesahan Dokumen (5 Kolom Tanda Tangan)</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 text-xs">
                <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                    <div class="font-bold text-center text-gray-700 dark:text-gray-200">Requested By</div>
                    <input type="text" id="requestedByInput" name="requested_by"
                           value="{{ old('requested_by', $user->name ?? '') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                </div>

                <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                    <div class="font-bold text-center text-gray-700 dark:text-gray-200">Checked By</div>
                    <input type="text" name="checked_by" value="{{ old('checked_by', 'Fumiya Ota') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    <input type="text" name="checked_by_title" value="{{ old('checked_by_title', 'Operation Manager') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 text-[11px]">
                </div>

                <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                    <div class="font-bold text-center text-gray-700 dark:text-gray-200">Acknowledged By</div>
                    <input type="text" name="acknowledged_by" value="{{ old('acknowledged_by', 'Takumi Nibe') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                </div>

                <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                    <div class="font-bold text-center text-gray-700 dark:text-gray-200">Verified By</div>
                    <input type="text" name="verified_by" value="{{ old('verified_by', 'Ahmad Rizaldi') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    <input type="text" name="verified_by_title" value="{{ old('verified_by_title', 'CFO') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 text-[11px]">
                </div>

                <div class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2">
                    <div class="font-bold text-center text-gray-700 dark:text-gray-200">Approved By</div>
                    <input type="text" name="approved_by" value="{{ old('approved_by', 'Hiroyuki Yazawa') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
                    <input type="text" name="approved_by_title" value="{{ old('approved_by_title', 'President Director') }}"
                           class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 text-[11px]">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('liquidations.index') }}"
               class="px-4 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-900 hover:bg-purple-800 text-white text-xs font-semibold shadow-sm transition">
                <i data-lucide="save" class="w-4 h-4"></i>
                <span>Simpan Liquidation</span>
            </button>
        </div>
    </form>
</div>

<script>
    let liqRowIndex = 1;

    function formatRupiah(num) {
        const val = Math.round(Number(num) || 0);
        return 'Rp ' + val.toLocaleString('id-ID');
    }

    function formatLongDate(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr + 'T00:00:00');
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('en-US', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: '2-digit'
        });
    }

    function reindexRowLetters() {
        document.querySelectorAll('#liquidationTableBody .liq-item-row').forEach((row, idx) => {
            const cell = row.querySelector('.row-letter');
            if (cell) cell.textContent = String.fromCharCode(97 + idx);
        });
    }

    function addLiquidationRow() {
        const tbody = document.getElementById('liquidationTableBody');
        const tr = document.createElement('tr');
        tr.className = 'liq-item-row';
        tr.innerHTML = `
            <td class="py-2 px-3 text-center font-semibold row-letter"></td>
            <td class="py-2 px-3">
                <input type="text" name="items[${liqRowIndex}][description]" required
                       placeholder="Nama barang / pengeluaran..."
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </td>
            <td class="py-2 px-3">
                <input type="date" name="items[${liqRowIndex}][date]"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </td>
            <td class="py-2 px-3">
                <input type="number" step="0.01" min="0.01" name="items[${liqRowIndex}][qty]" value="1" required
                       class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </td>
            <td class="py-2 px-3">
                <input type="text" name="items[${liqRowIndex}][unit]" value="Pcs" list="unitOptions"
                       class="w-full text-center rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            </td>
            <td class="py-2 px-3"></td>
            <td class="py-2 px-3">
                <input type="number" step="1" min="0" name="items[${liqRowIndex}][price]" value="0" required
                       oninput="recalculateLiquidation()"
                       class="w-full text-right rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-semibold credit-input">
            </td>
            <td class="py-2 px-2 text-center">
                <button type="button" onclick="removeLiquidationRow(this)"
                        class="text-red-500 hover:text-red-700 p-1" title="Hapus baris">
                    ✕
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        liqRowIndex++;
        reindexRowLetters();
    }

    function removeLiquidationRow(btn) {
        const rows = document.querySelectorAll('#liquidationTableBody .liq-item-row');
        if (rows.length <= 1) return;
        btn.closest('tr').remove();
        reindexRowLetters();
        recalculateLiquidation();
    }

    function recalculateLiquidation() {
        const debit = parseFloat(document.getElementById('totalDebitInput').value) || 0;
        let credit = 0;

        document.querySelectorAll('.credit-input').forEach(inp => {
            credit += parseFloat(inp.value) || 0;
        });

        const diff = debit - credit;

        document.getElementById('previewDebitCell').textContent   = formatRupiah(debit);
        document.getElementById('summaryTotalDebit').textContent  = formatRupiah(debit);
        document.getElementById('summaryTotalCredit').textContent = formatRupiah(credit);

        const diffLabel  = document.getElementById('summaryDiffLabel');
        const diffAmount = document.getElementById('summaryDiffAmount');

        if (diff >= 0) {
            diffLabel.textContent  = 'Debt to PICT';
            diffAmount.textContent = formatRupiah(diff);
        } else {
            diffLabel.textContent  = 'Reimburse to Employee';
            diffAmount.textContent = formatRupiah(Math.abs(diff));
        }

        document.getElementById('previewCaDate').textContent  = formatLongDate(document.getElementById('requestCaDate').value);
        document.getElementById('previewLiqDate').textContent = formatLongDate(document.getElementById('liquidationDate').value);
    }

    document.addEventListener('DOMContentLoaded', () => {
        const caSelector = document.getElementById('caSelector');
        if (caSelector) {
            caSelector.addEventListener('change', function () {
                const opt = this.options[this.selectedIndex];
                if (!opt || !opt.value) return;

                document.getElementById('requestCaDate').value   = opt.dataset.date || '';
                document.getElementById('requestCaBy').value     = opt.dataset.by || '';
                document.getElementById('caDepartment').value    = opt.dataset.dept || 'Ops';
                document.getElementById('costDepartment').value  = opt.dataset.dept || 'Ops';
                document.getElementById('totalDebitInput').value = opt.dataset.amount || 0;

                recalculateLiquidation();
            });
        }

        document.getElementById('requestCaDate').addEventListener('change', recalculateLiquidation);
        document.getElementById('liquidationDate').addEventListener('change', recalculateLiquidation);
        document.getElementById('createdByName').addEventListener('input', function () {
            document.getElementById('requestedByInput').value = this.value;
        });

        recalculateLiquidation();
    });
</script>
@endsection
