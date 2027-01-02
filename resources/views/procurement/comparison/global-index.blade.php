@extends('layouts.app')

@section('title', 'All Vendor Comparisons')
@section('page-title', 'All Vendor Comparisons')

@section('content')
@php
    $isAdmin = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']) ?? false;
    $highlightId = session('highlight_procurement_id');

    $poCreateRouteName = \Illuminate\Support\Facades\Route::has('procurement.po.create')
        ? 'procurement.po.create'
        : (\Illuminate\Support\Facades\Route::has('procurement.purchase-orders.create')
            ? 'procurement.purchase-orders.create'
            : null);

    $poStoreRouteName = \Illuminate\Support\Facades\Route::has('procurement.po.store')
        ? 'procurement.po.store'
        : (\Illuminate\Support\Facades\Route::has('procurement.purchase-orders.store')
            ? 'procurement.purchase-orders.store'
            : null);

    $pdfFinalRouteName = collect([
        'procurement.pdf.final',
        'procurement.print.final.pdf',
        'procurement.comparisons.pdf.final',
        'procurement.final.pdf',
    ])->first(fn ($name) => \Illuminate\Support\Facades\Route::has($name));

    $fixErrorsActive = $isAdmin && ($errors->has('pr1_number') || $errors->has('final_number'));
    $highlightedProcurement = $highlightId
        ? $procurements->firstWhere('id', $highlightId)
        : null;

    // ===== FILTER STATE =====
    $filterSearch   = trim((string) request('search', ''));
    $filterStatus   = (string) request('status', '');
    $filterDivision = trim((string) request('division', ''));
    $filterWinner   = (string) request('winner', '');

    $hasActiveFilters = $filterSearch !== ''
        || $filterStatus !== ''
        || $filterDivision !== ''
        || $filterWinner !== '';

    $statusOptions = [
        'draft'                => 'Draft',
        'approved'             => 'PR Awal Approved',
        'ready_to_print'       => 'Ready for Vendor',
        'ready_for_vendor'     => 'Ready for Vendor',
        'processed'            => 'PR Awal Validated',
        'pending_review_final' => 'Pending Review Final',
        'pending_final_sign'   => 'Pending Final Sign',
        'final_approved'       => 'Final Approved',
        'po_created'           => 'PO / Belanja',
        'received'             => 'Received',
        'completed'            => 'Completed',
        'revision'             => 'Needs Revision',
        'rejected'             => 'Rejected',
    ];

    $quickChips = [
        'all'                  => ['label' => 'Semua',            'params' => []],
        'draft'                => ['label' => 'Draft',            'params' => ['status' => 'draft']],
        'pending_review_final' => ['label' => 'Pending Review',   'params' => ['status' => 'pending_review_final']],
        'final_approved'       => ['label' => 'Final Approved',   'params' => ['status' => 'final_approved']],
        'po_created'           => ['label' => 'PO / Belanja',     'params' => ['status' => 'po_created']],
        'completed'            => ['label' => 'Completed',        'params' => ['status' => 'completed']],
        'has_winner'           => ['label' => 'Ada Winner',       'params' => ['winner' => 'has']],
    ];
@endphp

<div class="max-w-7xl mx-auto space-y-6 pb-12">

    {{-- ALERTS --}}
    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/60 px-5 py-3.5 text-sm font-medium text-emerald-800 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800/60 px-5 py-3.5 text-sm font-medium text-rose-800 dark:text-rose-300">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800/60 px-5 py-3.5 text-sm text-rose-800 dark:text-rose-300">
            <ul class="space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>• {{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- PAGE HEADER --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                All Vendor Comparisons
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Overview of all procurement requests with vendor comparisons, SAW recommendations, and consumable checkout winners.
            </p>
        </div>
    </div>

    {{-- ================= FILTER BAR ================= --}}
    <form method="GET" action="{{ url()->current() }}"
          class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm p-4 sm:p-5 space-y-4"
          id="prFilterForm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            {{-- SEARCH --}}
            <div class="lg:col-span-2">
                <label for="filterSearch" class="block text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                    Search
                </label>
                <div class="relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input type="text"
                           id="filterSearch"
                           name="search"
                           value="{{ $filterSearch }}"
                           placeholder="PR no, deskripsi, divisi, vendor..."
                           autocomplete="off"
                           class="w-full pl-9 pr-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500 placeholder-gray-400">
                </div>
            </div>

            {{-- STATUS --}}
            <div>
                <label for="filterStatus" class="block text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                    Status
                </label>
                <select id="filterStatus"
                        name="status"
                        class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                    <option value="">Semua Status</option>
                    @foreach($statusOptions as $k => $v)
                        <option value="{{ $k }}" @selected($filterStatus === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>

            {{-- DIVISION --}}
            <div>
                <label for="filterDivision" class="block text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                    Divisi
                </label>
                <input type="text"
                       id="filterDivision"
                       name="division"
                       value="{{ $filterDivision }}"
                       placeholder="Cari divisi..."
                       autocomplete="off"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500 placeholder-gray-400">
            </div>

            {{-- WINNER / TYPE --}}
            <div>
                <label for="filterWinner" class="block text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                    Winner
                </label>
                <select id="filterWinner"
                        name="winner"
                        class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                    <option value="">Semua</option>
                    <option value="has"        @selected($filterWinner === 'has')>Sudah ada winner</option>
                    <option value="none"       @selected($filterWinner === 'none')>Belum ada winner</option>
                    <option value="saw"        @selected($filterWinner === 'saw')>Metode SAW</option>
                    <option value="consumable" @selected($filterWinner === 'consumable')>Consumable / Checkout</option>
                </select>
            </div>
        </div>

        {{-- QUICK CHIPS + COUNTER --}}
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-[10px] uppercase font-semibold text-gray-400 tracking-wider mr-1">Quick:</span>
            @foreach($quickChips as $key => $chip)
                @php
                    if ($key === 'all') {
                        $isActive = !$hasActiveFilters;
                        $chipUrl = url()->current();
                    } else {
                        $isActive = collect($chip['params'])->every(fn($v, $k) => request($k) === $v);
                        $chipUrl = url()->current() . '?' . http_build_query(array_merge(
                            request()->only(['search', 'division']),
                            $chip['params']
                        ));
                    }
                @endphp
                <a href="{{ $chipUrl }}"
                   class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold transition {{ $isActive
                       ? 'bg-teal-600 text-white shadow-sm'
                       : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' }}">
                    {{ $chip['label'] }}
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-gray-100 dark:border-gray-700">
            <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                <span>
                    <span id="filterResultCount" class="font-semibold text-gray-700 dark:text-gray-200">{{ $procurements->count() }}</span>
                    <span id="filterResultTotal">dari {{ $procurements->total() }}</span>
                    ditampilkan
                </span>
                <span id="filterFallbackBadge" class="hidden rounded-full bg-amber-100 dark:bg-amber-900/40 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:text-amber-300">
                    filter halaman ini
                </span>
                @if($hasActiveFilters)
                    <a href="{{ url()->current() }}"
                       class="text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline">
                        ✕ Clear filters
                    </a>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 px-4 py-2 text-xs font-semibold text-white shadow-sm transition">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                    </svg>
                    Apply Filter
                </button>
            </div>
        </div>
    </form>

    {{-- TABLE --}}
    <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-visible">
        <header class="px-6 py-4 rounded-t-2xl border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Procurement Requests with Vendors</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $procurements->total() }} procurement requests found
                @if($hasActiveFilters)
                    <span class="ml-1 text-teal-600 dark:text-teal-400 font-semibold">· filtered</span>
                @endif
            </p>
        </header>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50">
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">PR No.</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Division</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Description</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Vendors</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Status</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Winner</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700" id="prTableBody">
                    @forelse($procurements as $procurement)
                        @php
                            $finalNo = $procurement->finalComparison?->final_number;
                            $isDraftPr1 = str_starts_with(strtoupper((string) $procurement->no), 'DRAFT-');
                            $isDraftPr2 = $finalNo && str_starts_with(strtoupper((string) $finalNo), 'DRAFT-');

                            $statusPR1 = $procurement->status;
                            $statusPR2 = $procurement->finalComparison?->status;
                            $currentStatus = (string) ($statusPR2 ?: $statusPR1 ?: 'draft');

                            $hasDraftNumber = $isDraftPr1 || $isDraftPr2 || $currentStatus === 'draft';
                            $canProcessPo   = !$hasDraftNumber && (bool) $procurement->winnerVendor;

                            $prefillPr1 = $isDraftPr1 ? '' : (string) $procurement->no;
                            $prefillPr2 = ($finalNo && !$isDraftPr2) ? (string) $finalNo : '';

                            $isConsumablePr = !empty($procurement->is_consumable)
                                || !empty($procurement->consumable_request_id)
                                || str_contains(strtoupper((string) $procurement->no), 'CONS')
                                || in_array(strtolower((string) ($procurement->procurement_method ?? '')), ['consumable', 'consumables'], true);

                            $detailUrl   = route('procurement.show', $procurement);
                            $editPr2Url  = route('procurement.comparisons.final-pr.create', $procurement);
                            $compUrl     = route('procurement.comparisons.index', $procurement);
                            $printUrl    = route('procurement.print.final', $procurement);
                            $pdfUrl      = $pdfFinalRouteName
                                ? route($pdfFinalRouteName, $procurement)
                                : route('procurement.print.final', array_merge($procurement->getRouteKey() ? ['procurement' => $procurement] : [], ['pdf' => 1, 'download' => 1]));
                            $fixUrl      = route('procurement.comparisons.fix-numbers', $procurement);
                            $poCreateUrl = $poCreateRouteName ? route($poCreateRouteName, $procurement) : null;
                            $poStoreUrl  = $poStoreRouteName ? route($poStoreRouteName, $procurement) : null;
                            $destroyUrl  = \Illuminate\Support\Facades\Route::has('procurement.destroy')
                                ? route('procurement.destroy', $procurement)
                                : null;
                            $menuId = 'pr-menu-' . $procurement->id;
                            $isHighlighted = (string) $highlightId === (string) $procurement->id;
                            $winnerName = $procurement->winnerVendor?->vendor_name ?? '-';

                            // ===== DATA UNTUK CLIENT-SIDE FILTER =====
                            $searchText = strtolower(implode(' ', array_filter([
                                (string) $procurement->no,
                                (string) ($finalNo ?? ''),
                                (string) $procurement->division,
                                (string) $procurement->description,
                                (string) $winnerName,
                                $procurement->vendors->pluck('vendor_name')->implode(' '),
                            ])));
                        @endphp
                        <tr data-pr-row
                            data-search-text="{{ $searchText }}"
                            data-status="{{ $currentStatus }}"
                            data-division="{{ strtolower((string) $procurement->division) }}"
                            data-winner="{{ $procurement->winnerVendor ? '1' : '0' }}"
                            data-type="{{ $isConsumablePr ? 'consumable' : 'saw' }}"
                            class="transition-colors {{ $isHighlighted ? 'bg-emerald-50 dark:bg-emerald-900/20 ring-2 ring-inset ring-emerald-300 dark:ring-emerald-700' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                            <td class="px-5 py-4 relative" data-pr-menu-root>
                                <div class="flex flex-col gap-1">
                                    {{-- PR 1 (klik untuk menu Detail / Edit / Hapus) --}}
                                    <button type="button"
                                            onclick="togglePrMenu('{{ $menuId }}', event)"
                                            class="group inline-flex flex-wrap items-center gap-1.5 text-left font-mono font-semibold text-gray-900 dark:text-white hover:text-teal-700 dark:hover:text-teal-400 focus:outline-none">
                                        <span class="underline decoration-dotted decoration-gray-400 group-hover:decoration-teal-500">
                                            {{ $procurement->no }}
                                        </span>
                                        @if($isDraftPr1)
                                            <span class="rounded bg-amber-200 px-1 text-[10px] font-bold text-amber-900">DRAFT</span>
                                        @endif
                                    </button>

                                    {{-- PR 2 (klik untuk langsung buka Edit Final PR / menu) --}}
                                    @if($finalNo)
                                        <button type="button"
                                                onclick="togglePrMenu('{{ $menuId }}', event)"
                                                class="inline-flex items-center gap-1 text-xs font-mono text-indigo-600 dark:text-indigo-400 font-semibold bg-indigo-50 dark:bg-indigo-900/30 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 px-1.5 py-0.5 rounded w-max transition">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                                            {{ $finalNo }}
                                            @if($isDraftPr2)
                                                <span class="ml-1 rounded bg-amber-200 px-1 text-[10px] font-bold text-amber-900">DRAFT</span>
                                            @endif
                                        </button>
                                    @else
                                        <span class="text-[10px] text-gray-400 italic">No Final PR yet</span>
                                    @endif
                                </div>

                                {{-- POPOVER MENU SAAT PR NO DIKLIK --}}
                                <div id="{{ $menuId }}"
                                     class="pr-action-menu hidden absolute left-5 top-full mt-1 z-40 w-56 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-xl py-1.5 text-xs">
                                    <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 border-b border-gray-100 dark:border-gray-700 mb-1">
                                        Aksi {{ $procurement->no }}
                                    </div>

                                    <a href="{{ $detailUrl }}"
                                       class="flex items-center gap-2 px-3 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700/60">
                                        <span>Detail PR 1</span>
                                    </a>

                                    <a href="{{ $editPr2Url }}"
                                       class="flex items-center gap-2 px-3 py-2 text-indigo-700 dark:text-indigo-300 font-medium hover:bg-indigo-50 dark:hover:bg-indigo-900/30">
                                        <span>Edit Final PR (PR 2)</span>
                                    </a>

                                    <a href="{{ $compUrl }}"
                                       class="flex items-center gap-2 px-3 py-2 text-teal-700 dark:text-teal-300 hover:bg-teal-50 dark:hover:bg-teal-900/30">
                                        <span>View Comparison</span>
                                    </a>

                                    <a href="{{ $printUrl }}" target="_blank" rel="noopener"
                                       class="flex items-center gap-2 px-3 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700/60">
                                        <span>Print Final</span>
                                    </a>

                                    <a href="{{ $pdfUrl }}" target="_blank" rel="noopener"
                                       class="flex items-center gap-2 px-3 py-2 text-rose-700 dark:text-rose-300 font-medium hover:bg-rose-50 dark:hover:bg-rose-900/30">
                                        <span>Download PDF</span>
                                    </a>

                                    @if($canProcessPo && $isAdmin)
                                        @if($poStoreUrl)
                                            <button type="button"
                                                    onclick="closeAllPrMenus(); openProcessPoModal(@js($poStoreUrl), @js($procurement->no), @js($finalNo ?? '-'), @js($winnerName))"
                                                    class="w-full flex items-center gap-2 px-3 py-2 text-amber-700 dark:text-amber-300 font-semibold hover:bg-amber-50 dark:hover:bg-amber-900/30 text-left">
                                                <span>Proses PO / Belanja</span>
                                            </button>
                                        @elseif($poCreateUrl)
                                            <a href="{{ $poCreateUrl }}"
                                               class="flex items-center gap-2 px-3 py-2 text-amber-700 dark:text-amber-300 font-semibold hover:bg-amber-50 dark:hover:bg-amber-900/30">
                                                <span>Proses PO / Belanja</span>
                                            </a>
                                        @endif
                                    @endif

                                    @if($hasDraftNumber && $isAdmin)
                                        <button type="button"
                                                onclick="closeAllPrMenus(); openFixPrNumberModal(@js($fixUrl), @js($procurement->no), @js($finalNo ?? '-'), @js($prefillPr1), @js($prefillPr2), @js($printUrl))"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-amber-800 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30 text-left">
                                            <span>Set No. Fix PR</span>
                                        </button>
                                    @endif

                                    @if($isAdmin && $destroyUrl)
                                        <div class="border-t border-gray-100 dark:border-gray-700 mt-1 pt-1">
                                            <form action="{{ $destroyUrl }}" method="POST"
                                                  onsubmit="return confirm('Hapus PR {{ $procurement->no }} beserta datanya?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="w-full flex items-center gap-2 px-3 py-2 text-rose-600 dark:text-rose-400 font-medium hover:bg-rose-50 dark:hover:bg-rose-900/30 text-left">
                                                    <span>Hapus PR</span>
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-4 text-gray-700 dark:text-gray-300">{{ $procurement->division }}</td>
                            <td class="px-5 py-4 text-gray-700 dark:text-gray-300 max-w-xs truncate">{{ $procurement->description }}</td>
                            <td class="px-5 py-4 text-center">
                                <span class="inline-flex items-center rounded-full bg-teal-50 dark:bg-teal-900/30 px-2.5 py-1 text-xs font-semibold text-teal-700 dark:text-teal-400">
                                    {{ $procurement->vendors->count() }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-center">
                                @php
                                    $statusColors = [
                                        'draft'                => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                        'approved'             => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
                                        'ready_to_print'       => 'bg-teal-50 text-teal-700 dark:bg-teal-900/30 dark:text-teal-400',
                                        'ready_for_vendor'     => 'bg-teal-50 text-teal-700 dark:bg-teal-900/30 dark:text-teal-400',
                                        'processed'            => 'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
                                        'pending_review_final' => 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
                                        'pending_final_sign'   => 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
                                        'final_approved'       => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400',
                                        'po_created'           => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                        'received'             => 'bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
                                        'completed'            => 'bg-slate-50 text-slate-700 dark:bg-slate-900/30 dark:text-slate-400',
                                        'revision'             => 'bg-orange-50 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400',
                                        'rejected'             => 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
                                    ];
                                    $statusLabels = [
                                        'draft'                => 'Draft',
                                        'approved'             => 'PR Awal Approved',
                                        'ready_to_print'       => 'Ready for Vendor',
                                        'ready_for_vendor'     => 'Ready for Vendor',
                                        'processed'            => 'PR Awal Validated',
                                        'pending_review_final' => 'Pending Review Final',
                                        'pending_final_sign'   => 'Pending Final Sign',
                                        'final_approved'       => 'Final Approved',
                                        'po_created'           => 'PO / Belanja',
                                        'received'             => 'Received',
                                        'completed'            => 'Completed',
                                        'revision'             => 'Needs Revision',
                                        'rejected'             => 'Rejected',
                                    ];
                                    $colorClass = $statusColors[$currentStatus] ?? 'bg-gray-50 text-gray-700 dark:bg-gray-800 dark:text-gray-300';
                                    $label = $statusLabels[$currentStatus] ?? ucfirst(str_replace('_', ' ', $currentStatus));
                                @endphp
                                <span class="inline-flex items-center rounded-md {{ $colorClass }} px-2.5 py-1 text-xs font-semibold">
                                    {{ $label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                @if($procurement->winnerVendor)
                                    @php
                                        $winnerRating = (float) ($procurement->winnerVendor->rating_star ?? $procurement->winnerVendor->saw_rating ?? 0);
                                        $winnerSaw    = (float) ($procurement->winnerVendor->saw_score ?? 0);
                                    @endphp
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-semibold text-emerald-700 dark:text-emerald-400">{{ $procurement->winnerVendor->vendor_name }}</span>
                                        @if($isConsumablePr)
                                            <span class="rounded bg-slate-100 dark:bg-slate-700 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700 dark:text-slate-200">Checkout</span>
                                        @else
                                            <span class="rounded bg-emerald-100 dark:bg-emerald-900/50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800 dark:text-emerald-300">SAW</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">
                                        Rp {{ number_format((float) $procurement->winnerVendor->total_price, 0, ',', '.') }}
                                        @if(!$isConsumablePr && $winnerRating > 0)
                                            <span class="ml-1 text-amber-600 dark:text-amber-400 font-medium">· ★ {{ number_format($winnerRating, 1) }}</span>
                                        @endif
                                        @if(!$isConsumablePr && $winnerSaw > 0)
                                            <span class="ml-1 text-teal-600 dark:text-teal-400 font-medium">· {{ number_format($winnerSaw, 2) }}</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-gray-400 italic">Not selected</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    @if($hasDraftNumber && $isAdmin)
                                        <button type="button"
                                                onclick="openFixPrNumberModal(@js($fixUrl), @js($procurement->no), @js($finalNo ?? '-'), @js($prefillPr1), @js($prefillPr2), @js($printUrl))"
                                                class="inline-flex items-center gap-1 rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/30 px-2.5 py-1.5 text-xs font-semibold text-amber-800 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition">
                                            Set No. Fix PR
                                        </button>
                                    @endif

                                    <a href="{{ $editPr2Url }}"
                                       class="inline-flex items-center gap-1 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700/60 px-2.5 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                        Edit Final PR
                                    </a>

                                    <a href="{{ $printUrl }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1 rounded-lg border border-indigo-300 dark:border-indigo-700 bg-indigo-50 dark:bg-indigo-900/30 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 transition">
                                        Print
                                    </a>

                                    <a href="{{ $pdfUrl }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-1 rounded-lg border border-rose-300 dark:border-rose-700 bg-rose-50 dark:bg-rose-900/30 px-2.5 py-1.5 text-xs font-semibold text-rose-700 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-900/50 transition">
                                        PDF
                                    </a>

                                    @if($canProcessPo && $isAdmin)
                                        @if($poStoreUrl)
                                            <button type="button"
                                                    onclick="openProcessPoModal(@js($poStoreUrl), @js($procurement->no), @js($finalNo ?? '-'), @js($winnerName))"
                                                    class="inline-flex items-center gap-1 rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700 transition">
                                                Proses PO / Belanja
                                            </button>
                                        @elseif($poCreateUrl)
                                            <a href="{{ $poCreateUrl }}"
                                               class="inline-flex items-center gap-1 rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700 transition">
                                                Proses PO / Belanja
                                            </a>
                                        @endif
                                    @endif

                                    <a href="{{ $compUrl }}"
                                       class="inline-flex items-center gap-1.5 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition">
                                        View Comparison
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="prEmptyRow">
                            <td colspan="7" class="px-6 py-16 text-center text-gray-500 dark:text-gray-400">
                                <div class="flex flex-col items-center justify-center">
                                    <p class="text-sm font-medium">No vendor comparisons yet</p>
                                    <p class="mt-1 text-xs">Start by creating a PR and performing vendor comparison.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse

                    {{-- Row untuk "no match" saat client-side filter tidak menemukan hasil --}}
                    <tr id="prFilterNoResults" style="display:none;">
                        <td colspan="7" class="px-6 py-14 text-center text-gray-500 dark:text-gray-400">
                            <div class="flex flex-col items-center justify-center">
                                <p class="text-sm font-medium">Tidak ada data yang cocok di halaman ini</p>
                                <p class="mt-1 text-xs">Coba ubah kata kunci atau reset filter.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if($procurements->hasPages())
            <div class="px-4 py-3 border-t border-gray-100 dark:border-gray-700">
                {{-- appends() agar query string filter terbawa saat pindah halaman --}}
                {{ $procurements->appends(request()->query())->links() }}
            </div>
        @endif
    </section>
</div>

{{-- MODAL PROSES PO / BELANJA --}}
@if($isAdmin && $poStoreRouteName)
<div id="processPoModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeProcessPoModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <form id="processPoForm" method="POST"
              class="bg-white dark:bg-gray-800 rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            @csrf

            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Proses PO / Belanja</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        PR: <span id="poModalPrInfo" class="font-mono font-semibold text-gray-700 dark:text-gray-300">-</span>
                        · Vendor: <span id="poModalVendorInfo" class="font-semibold text-emerald-700 dark:text-emerald-400">-</span>
                    </p>
                </div>
                <button type="button" onclick="closeProcessPoModal()" class="text-gray-400 hover:text-gray-600 text-lg font-bold leading-none">×</button>
            </div>

            <div>
                <label for="poNumberInput" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                    Nomor PO (Opsional jika auto-generate)
                </label>
                <input type="text" name="po_number" id="poNumberInput" maxlength="100"
                       placeholder="Contoh: 01/PO/OPS/PICT-XII-2026"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm font-mono px-3 py-2 focus:border-amber-500 focus:ring-amber-500">
            </div>

            <div>
                <label for="poNotesInput" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                    Catatan Belanja / Eksekusi
                </label>
                <textarea name="notes" id="poNotesInput" rows="3" maxlength="500"
                          placeholder="Mis. Checkout Shopee / kirim PO ke vendor..."
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm px-3 py-2 focus:border-amber-500 focus:ring-amber-500"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100 dark:border-gray-700">
                <button type="button" onclick="closeProcessPoModal()"
                        class="rounded-lg border border-gray-300 dark:border-gray-600 px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                    Batal
                </button>
                <button type="submit"
                        class="rounded-lg bg-amber-600 hover:bg-amber-700 px-4 py-2 text-xs font-semibold text-white shadow-sm">
                    Mulai Proses PO
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- MODAL INPUT FIX PR NUMBER (SINGLE INPUT) --}}
@if($isAdmin)
<div id="fixPrNumberModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeFixPrNumberModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <form id="fixPrNumberForm" method="POST"
              onsubmit="syncFixPrNumbers(document.getElementById('fixPrNumberInput')?.value || '')"
              class="bg-white dark:bg-gray-800 rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            @csrf
            @method('PATCH')

            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Enter Fix PR Number</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Current draft: <span id="fixPrCurrentDraftInfo" class="font-mono font-semibold text-gray-700 dark:text-gray-300">-</span>
                    </p>
                </div>
                <button type="button" onclick="closeFixPrNumberModal()" class="text-gray-400 hover:text-gray-600 text-lg font-bold leading-none">×</button>
            </div>

            <div>
                <label for="fixPrNumberInput" class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">
                    Fix PR Number (PR 1 &amp; PR 2) <span class="text-rose-500">*</span>
                </label>
                <input type="text" name="pr1_number" id="fixPrNumberInput" maxlength="100" required
                       oninput="syncFixPrNumbers(this.value)"
                       placeholder="e.g. 04/PR/OPS/PICT-XII-2026"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm font-mono px-3 py-2 focus:border-teal-500 focus:ring-teal-500">
                {{-- Hidden field so final_number is still submitted with the same value --}}
                <input type="hidden" name="final_number" id="fixPr2NumberInput">
                <p class="mt-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                    A single input is used for both Fix PR 1 (Initial PR) and PR 2 (Final PR).
                </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100 dark:border-gray-700">
                <a id="fixPrModalPrintBtn" href="#" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-300 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 transition">
                    Print Document
                </a>

                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeFixPrNumberModal()"
                            class="rounded-lg border border-gray-300 dark:border-gray-600 px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-xs font-semibold text-white shadow-sm">
                        Save Fix Number
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
@php
    $fixPrOldValues = $fixErrorsActive ? [
        'pr1_number'   => old('pr1_number', ''),
        'final_number' => old('final_number', ''),
    ] : null;
@endphp
<script>
    const FIX_PR_OLD_VALUES = {{ \Illuminate\Support\Js::from($fixPrOldValues) }};

    /* ============ PR MENU ============ */
    function closeAllPrMenus() {
        document.querySelectorAll('.pr-action-menu').forEach(el => el.classList.add('hidden'));
    }

    function togglePrMenu(menuId, event) {
        event?.stopPropagation();
        const target = document.getElementById(menuId);
        if (!target) return;
        const willOpen = target.classList.contains('hidden');
        closeAllPrMenus();
        if (willOpen) target.classList.remove('hidden');
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-pr-menu-root]')) {
            closeAllPrMenus();
        }
    });

    /* ============ MODAL PO ============ */
    function openProcessPoModal(actionUrl, prNo, finalNo, vendorName) {
        const form = document.getElementById('processPoForm');
        if (!form) return;

        form.action = actionUrl;
        document.getElementById('poModalPrInfo').textContent = finalNo && finalNo !== '-' ? `${prNo} → ${finalNo}` : prNo;
        document.getElementById('poModalVendorInfo').textContent = vendorName || '-';
        document.getElementById('poNumberInput').value = '';
        document.getElementById('poNotesInput').value = '';

        document.getElementById('processPoModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('poNumberInput')?.focus(), 50);
    }

    function closeProcessPoModal() {
        document.getElementById('processPoModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    /* ============ MODAL FIX PR ============ */
    function syncFixPrNumbers(value) {
        const input = document.getElementById('fixPrNumberInput');
        const hiddenFinal = document.getElementById('fixPr2NumberInput');

        if (input && typeof value !== 'undefined') {
            input.value = value;
        }
        if (hiddenFinal) {
            hiddenFinal.value = input ? input.value : (value || '');
        }
    }

    function openFixPrNumberModal(actionUrl, draftPr1, draftPr2, prefillPr1, prefillPr2, printUrl) {
        const form = document.getElementById('fixPrNumberForm');
        if (!form) return;

        const useOld = FIX_PR_OLD_VALUES && form.action === actionUrl;
        const initialValue = useOld
            ? (FIX_PR_OLD_VALUES.pr1_number || FIX_PR_OLD_VALUES.final_number || prefillPr1 || prefillPr2 || '')
            : (prefillPr1 || prefillPr2 || '');

        form.action = actionUrl;
        document.getElementById('fixPrCurrentDraftInfo').textContent = `${draftPr1} → ${draftPr2}`;

        const input = document.getElementById('fixPrNumberInput');
        if (input) input.value = initialValue;
        syncFixPrNumbers(initialValue);

        document.getElementById('fixPrModalPrintBtn').href = printUrl || '#';

        document.getElementById('fixPrNumberModal')?.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => input?.focus(), 50);
    }

    function closeFixPrNumberModal() {
        document.getElementById('fixPrNumberModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeAllPrMenus();
            closeProcessPoModal();
            closeFixPrNumberModal();
        }
    });

    @if($fixErrorsActive && $highlightedProcurement)
        document.addEventListener('DOMContentLoaded', () => {
            openFixPrNumberModal(
                {{ \Illuminate\Support\Js::from(route('procurement.comparisons.fix-numbers', $highlightedProcurement)) }},
                {{ \Illuminate\Support\Js::from($highlightedProcurement->no) }},
                {{ \Illuminate\Support\Js::from($highlightedProcurement->finalComparison?->final_number ?? '-') }},
                {{ \Illuminate\Support\Js::from(old('pr1_number', old('final_number', ''))) }},
                {{ \Illuminate\Support\Js::from(old('final_number', old('pr1_number', ''))) }},
                {{ \Illuminate\Support\Js::from(route('procurement.print.final', $highlightedProcurement)) }}
            );
        });
    @endif

    /* ============ CLIENT-SIDE FILTER FALLBACK ============ */
    (function () {
        function applyClientFilters() {
            const params = new URLSearchParams(window.location.search);
            const search   = (params.get('search') || '').toLowerCase().trim();
            const status   = params.get('status') || '';
            const division = (params.get('division') || '').toLowerCase().trim();
            const winner   = params.get('winner') || '';

            const rows = document.querySelectorAll('tr[data-pr-row]');
            const emptyRow = document.getElementById('prFilterNoResults');
            const badge = document.getElementById('filterFallbackBadge');
            const counter = document.getElementById('filterResultCount');
            const totalEl = document.getElementById('filterResultTotal');

            // If there is no filter, do nothing
            const hasAny = search || status || division || winner;
            if (!hasAny) {
                rows.forEach(r => r.style.display = '');
                if (emptyRow) emptyRow.style.display = 'none';
                if (badge) badge.classList.add('hidden');
                if (counter) counter.textContent = rows.length;
                if (totalEl) totalEl.textContent = '';
                return;
            }

            // Even if the server-side already filtered, keep client-side filtering as a safety net.
            let visible = 0;
            rows.forEach(row => {
                const text = (row.dataset.searchText || '').toLowerCase();
                const rowStatus = row.dataset.status || '';
                const rowDivision = (row.dataset.division || '').toLowerCase();
                const rowWinner = row.dataset.winner || '';
                const rowType = row.dataset.type || '';

                let ok = true;
                if (search && !text.includes(search)) ok = false;
                if (status && rowStatus !== status) ok = false;
                if (division && !rowDivision.includes(division)) ok = false;
                if (winner === 'has' && rowWinner !== '1') ok = false;
                if (winner === 'none' && rowWinner !== '0') ok = false;
                if (winner === 'saw' && rowType !== 'saw') ok = false;
                if (winner === 'consumable' && rowType !== 'consumable') ok = false;

                row.style.display = ok ? '' : 'none';
                if (ok) visible++;
            });

            if (counter) counter.textContent = visible;

            if (emptyRow) {
                emptyRow.style.display = (visible === 0 && rows.length > 0) ? '' : 'none';
            }

            // Badge: shown when client-side filtering hides rows
            // (indicates the controller does not yet fully support query params)
            if (badge) {
                if (visible > 0 && visible < rows.length && !document.querySelector('a[aria-current="page"]')) {
                    badge.classList.remove('hidden');
                } else if (visible === 0 && rows.length > 0) {
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            }
        }

        // Apply on page load
        document.addEventListener('DOMContentLoaded', applyClientFilters);

        // Debounced live filter (client-side) while typing in search/division
        let debounceTimer;
        function setupLiveFilter() {
            const searchInput = document.getElementById('filterSearch');
            const divisionInput = document.getElementById('filterDivision');

            [searchInput, divisionInput].forEach(inp => {
                if (!inp) return;
                inp.addEventListener('input', () => {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        // Update URL query without reload for client-side filter
                        const url = new URL(window.location.href);
                        if (searchInput?.value.trim()) url.searchParams.set('search', searchInput.value.trim());
                        else url.searchParams.delete('search');
                        if (divisionInput?.value.trim()) url.searchParams.set('division', divisionInput.value.trim());
                        else url.searchParams.delete('division');

                        window.history.replaceState({}, '', url);
                        applyClientFilters();
                    }, 200);
                });
            });
        }

        document.addEventListener('DOMContentLoaded', setupLiveFilter);
    })();
</script>
@endpush