@extends('layouts.app')

@section('title', 'Procurement Request Detail')
@section('page-title', 'Procurement Request Detail')

@php
    /* ═══ STATUS CONFIG ═══ */
    $statusMeta = [
        'pending'              => ['label' => 'Pending Review',        'color' => 'bg-amber-500'],
        'approved'             => ['label' => 'Pending TTD',           'color' => 'bg-blue-500'],
        'rejected'             => ['label' => 'Rejected',              'color' => 'bg-red-500'],
        'revision'             => ['label' => 'Needs Revision',        'color' => 'bg-orange-500'],
        'processed'            => ['label' => 'Processed (Purchased)', 'color' => 'bg-indigo-500'],
        'pending_review_final' => ['label' => 'Pending Review Final',  'color' => 'bg-indigo-500'],
        'pending_final_sign'   => ['label' => 'Pending Final Sign',    'color' => 'bg-indigo-500'],
        'final_approved'       => ['label' => 'Final Approved',        'color' => 'bg-indigo-500'],
        'received'             => ['label' => 'Received',              'color' => 'bg-purple-500'],
        'completed'            => ['label' => 'Completed',             'color' => 'bg-slate-500'],
    ];
    $currStatus = $procurementRequest->status ?? 'pending';
    $meta       = $statusMeta[$currStatus] ?? [
        'label' => ucwords(str_replace('_', ' ', $currStatus)),
        'color' => 'bg-gray-500',
    ];

    /* ═══ ORDER TYPES ═══ */
    $orderTypes = array_filter([
        $procurementRequest->is_new_order    ? 'New Order'    : null,
        $procurementRequest->is_repeat_order ? 'Repeat Order' : null,
        $procurementRequest->is_goods        ? 'Goods'        : null,
        $procurementRequest->is_services     ? 'Services'     : null,
    ]);

    /* ═══ APPROVAL CHAIN ═══ */
    $approvals = [
        ['label' => 'PIC',         'value' => $procurementRequest->pic_name],
        ['label' => 'Ops Manager', 'value' => $procurementRequest->ops_manager_name],
        ['label' => 'FEM Manager', 'value' => $procurementRequest->fem_manager_name],
        ['label' => 'COO',         'value' => $procurementRequest->coo_name],
    ];

    $canCreateCA = auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']);
    $isAdmin = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);

    $isAllSigned = $procurementRequest->is_pic_approved
                && $procurementRequest->is_ops_approved
                && $procurementRequest->is_fem_approved
                && $procurementRequest->is_coo_approved;

    if ($currStatus === 'approved' && $isAllSigned) {
        $meta = ['label' => 'Ready for Vendor Selection', 'color' => 'bg-indigo-500'];
    }

    $isFinalStage = in_array($currStatus, ['processed', 'final_approved', 'received', 'completed']);
    $isDraftNumber = str_starts_with($procurementRequest->no, 'DRAFT-');
    $method = $procurementRequest->procurement_method ?? 'po';
@endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-6 pb-12 pt-6 px-4">

    {{-- SESSION & VALIDATION ALERTS --}}
    @if(session('success'))
        <div class="flex items-start gap-3 rounded-lg border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-900/20 px-4 py-3 text-emerald-800 dark:text-emerald-300 shadow-sm">
            <svg class="h-4 w-4 flex-shrink-0 text-emerald-500 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="text-sm">
                <p class="font-semibold">Success</p>
                <p class="mt-0.5 text-xs opacity-95">{{ session('success') }}</p>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="flex items-start gap-3 rounded-lg border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-red-800 dark:text-red-300 shadow-sm">
            <svg class="h-4 w-4 flex-shrink-0 text-red-500 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/>
            </svg>
            <div class="text-sm">
                <p class="font-semibold">Error</p>
                <p class="mt-0.5 text-xs opacity-95">{{ session('error') }}</p>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-lg border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-red-800 dark:text-red-300 shadow-sm">
            <div class="flex items-start gap-2.5">
                <svg class="h-4 w-4 flex-shrink-0 text-red-500 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/>
                </svg>
                <div class="text-xs">
                    <p class="font-semibold">{{ $errors->count() }} validation {{ $errors->count() === 1 ? 'error' : 'errors' }}</p>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 opacity-95">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- HEADER --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div class="flex items-start gap-3">
            <a href="{{ route('procurement.index') }}" class="mt-0.5 inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 transition shrink-0">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div class="min-w-0">
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-gray-900 dark:text-white font-mono">
                        {{ $procurementRequest->finalComparison?->final_number ?? $procurementRequest->no }}
                    </h1>
                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 px-2.5 py-1 rounded-md border border-gray-200 dark:border-gray-700">
                        <span class="h-1.5 w-1.5 rounded-full {{ $meta['color'] }} {{ $currStatus === 'pending' ? 'animate-pulse' : '' }}"></span>
                        {{ $meta['label'] }}
                    </span>
                </div>
                @if($procurementRequest->finalComparison?->final_number)
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Initial PR: <span class="font-mono">{{ $procurementRequest->no }}</span></p>
                @endif
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Created on {{ $procurementRequest->created_at->format('d M Y, H:i') }} WIB</p>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="flex flex-wrap items-center gap-2">
            @if($currStatus === 'pending' && $isAdmin && !$isDraftNumber)
                <a href="{{ route('procurement.pdf', $procurementRequest) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i> Preview PDF (Draft)
                </a>
                <a href="{{ route('procurement.print', $procurementRequest) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print (Draft)
                </a>
            @endif

            @if($isAdmin)
                @if($currStatus === 'pending')
                    @if(!$isDraftNumber)
                        <button type="button" onclick="openActionModal('approved')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition">
                            <i data-lucide="check-circle" class="w-3.5 h-3.5"></i> Approve Format
                        </button>
                        <button type="button" onclick="openActionModal('revision')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition">
                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Revision
                        </button>
                        <button type="button" onclick="openActionModal('rejected')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-rose-600 hover:bg-rose-700 text-white shadow-sm transition">
                            <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Reject
                        </button>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-amber-50 text-amber-700 border border-amber-200">
                            <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i> Save PR Number First
                        </span>
                    @endif
                @endif

                @if($currStatus === 'approved' && $isAllSigned)
                    <a href="{{ route('procurement.comparisons.index', $procurementRequest) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition">
                        <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Select Vendor &amp; Comparison
                    </a>
                @endif

                @if($currStatus === 'received')
                    <button type="button" onclick="openActionModal('completed')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-slate-700 hover:bg-slate-800 text-white shadow-sm transition">
                        <i data-lucide="badge-check" class="w-3.5 h-3.5"></i> Complete
                    </button>
                @endif

                @if(in_array($currStatus, ['pending', 'revision']))
                    <a href="{{ route('procurement.edit', $procurementRequest) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
                    </a>
                    <button type="button" onclick="openDeleteModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-red-200 dark:border-red-800/60 bg-white dark:bg-gray-800 text-red-600 dark:text-red-400 hover:bg-red-50 transition">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Delete
                    </button>
                @endif
            @endif

            {{-- Cash Advance & Liquidation only when method = 'cash_advance' --}}
            @if($canCreateCA && $method === 'cash_advance' && (in_array($currStatus, ['processed', 'pending_review_final', 'pending_final_sign', 'final_approved', 'received']) || ($currStatus === 'approved' && $isAllSigned)))
                <a href="{{ route('cash-advances.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-purple-200 dark:border-purple-800/60 bg-purple-50 dark:bg-purple-900/20 text-purple-700 dark:text-purple-300 hover:bg-purple-100 transition">
                    <i data-lucide="banknote" class="w-3.5 h-3.5"></i> Cash Advance
                </a>
                <a href="{{ route('liquidations.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50 dark:bg-indigo-900/20 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 transition">
                    <i data-lucide="file-check-2" class="w-3.5 h-3.5"></i> Liquidation
                </a>
            @endif

            {{-- Reimbursement only when method = 'reimbursement' --}}
            @if($method === 'reimbursement' && ($currStatus === 'approved' && $isAllSigned))
                <a href="{{ route('reimbursement.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-teal-200 dark:border-teal-800/60 bg-teal-50 dark:bg-teal-900/20 text-teal-700 dark:text-teal-300 hover:bg-teal-100 transition">
                    <i data-lucide="receipt" class="w-3.5 h-3.5"></i> Reimbursement
                </a>
            @endif

            @if($currStatus !== 'pending' && $isAdmin && !$isDraftNumber)
                <span class="hidden sm:inline-block w-px h-5 bg-gray-300 dark:bg-gray-700 mx-1"></span>
                <a href="{{ $isFinalStage ? route('procurement.print.final', $procurementRequest) : route('procurement.print', $procurementRequest) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print
                </a>
                <a href="{{ $isFinalStage ? route('procurement.pdf.final', $procurementRequest) : route('procurement.pdf', $procurementRequest) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> PDF
                </a>
            @endif
        </div>
    </div>

    {{-- FORM EDIT NOMOR PR --}}
    @if($isAdmin && $currStatus === 'pending' && $isDraftNumber)
        <div class="p-4 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800/60 rounded-lg">
            <h3 class="text-sm font-semibold text-blue-800 dark:text-blue-300 mb-2">Input Official PR Number</h3>
            @php
                if (str_starts_with($procurementRequest->no, 'DRAFT-')) {
                    $romanMonths = ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'];
                    $suffix = 'OPS/PICT-' . $romanMonths[(int)date('n') - 1] . '-' . date('Y');
                    $prefix = '';
                } else {
                    $parts  = explode('/PR/', $procurementRequest->no);
                    $prefix = $parts[0] ?? '';
                    $suffix = $parts[1] ?? 'OPS/PICT-' . date('m') . '-' . date('Y');
                }
            @endphp
            <form action="{{ route('procurement.update-number', $procurementRequest) }}" method="POST" class="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                @csrf @method('PATCH')
                <div class="flex items-center w-full sm:max-w-md rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden focus-within:ring-2 focus-within:ring-blue-500">
                    <input type="text" name="no_prefix" value="{{ old('no_prefix', $prefix) }}" required placeholder="e.g. 15" class="w-20 text-center border-none text-sm px-3 py-2 font-mono focus:ring-0 focus:outline-none">
                    <span class="text-sm font-mono text-gray-500 bg-gray-50 dark:bg-gray-800 px-3 py-2 border-l border-gray-200 dark:border-gray-700 w-full">/PR/{{ $suffix }}</span>
                </div>
                <input type="hidden" name="no_suffix" value="{{ $suffix }}">
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-md transition shadow-sm whitespace-nowrap">Save Number</button>
            </form>
            <p class="text-xs text-blue-600 dark:text-blue-400 mt-1.5">Enter the sequence number only (e.g. 15). The rest of the format follows automatically.</p>
        </div>
    @endif

    {{-- REVIEW NOTES ALERT --}}
    @if(!empty($procurementRequest->review_notes))
        @php
            $isRevision = $currStatus === 'revision';
            $alertStyle = $isRevision ? 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800/60' : 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800/60';
            $alertText  = $isRevision ? 'text-amber-800 dark:text-amber-300' : 'text-red-800 dark:text-red-300';
            $alertIcon  = $isRevision ? 'text-amber-500' : 'text-red-500';
        @endphp
        <div class="rounded-lg {{ $alertStyle }} border px-4 py-3">
            <div class="flex gap-2.5">
                <svg class="h-4 w-4 flex-shrink-0 {{ $alertIcon }} mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <div class="text-sm">
                    <p class="font-semibold {{ $alertText }}">{{ $isRevision ? 'Revision' : 'Rejection' }} Note</p>
                    <p class="mt-0.5 {{ $alertText }} opacity-90 whitespace-pre-line">{{ $procurementRequest->review_notes }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- MAIN CONTENT CARD --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 divide-y divide-gray-200 dark:divide-gray-700 overflow-hidden">
        <section class="p-6">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-4">General Information</h2>
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-6 text-sm">
                <div class="sm:col-span-3">
                    <span class="text-xs text-gray-500 block mb-1">Request Date</span>
                    <span class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->date->format('d F Y') }}</span>
                </div>
                <div class="sm:col-span-3">
                    <span class="text-xs text-gray-500 block mb-1">Division</span>
                    <span class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->division }}</span>
                </div>
                <div class="sm:col-span-3">
                    <span class="text-xs text-gray-500 block mb-1">Requested By</span>
                    <span class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->request_by }}</span>
                </div>
                <div class="sm:col-span-3">
                    <span class="text-xs text-gray-500 block mb-1">Prepared By</span>
                    <span class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->prepared_by }}</span>
                </div>
                <div class="sm:col-span-12">
                    <span class="text-xs text-gray-500 block mb-1">Procurement Description</span>
                    <p class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->description }}</p>
                </div>
                <div class="sm:col-span-12">
                    <span class="text-xs text-gray-500 block mb-2">Order Type</span>
                    <div class="flex flex-wrap gap-2">
                        @forelse($orderTypes as $type)
                            <span class="inline-flex items-center rounded bg-gray-100 dark:bg-gray-700 px-2 py-0.5 text-xs font-medium text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-600">{{ $type }}</span>
                        @empty
                            <span class="text-xs text-gray-400 italic">— No order type —</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="p-6">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-4">Requirement Details &amp; Justification</h2>
            <div class="space-y-4 text-sm">
                @php
                    $justifications = [
                        ['label' => 'Background',             'value' => $procurementRequest->background,    'pre' => false],
                        ['label' => 'Purpose',                'value' => $procurementRequest->purpose,       'pre' => false],
                        ['label' => 'Required Specification', 'value' => $procurementRequest->required_spec, 'pre' => true],
                    ];
                @endphp
                @foreach($justifications as $j)
                    <div>
                        <span class="text-xs text-gray-500 block mb-1">{{ $j['label'] }}</span>
                        <p class="text-gray-900 dark:text-gray-200 leading-relaxed {{ $j['pre'] ? 'whitespace-pre-line' : '' }}">{{ $j['value'] ?: '—' }}</p>
                    </div>
                @endforeach
                @if($procurementRequest->vendor_suggestion)
                    <div class="mt-4 p-4 rounded-lg bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800/60">
                        <span class="flex items-center gap-1.5 text-xs font-semibold text-blue-800 dark:text-blue-300 mb-1.5">
                            <i data-lucide="lightbulb" class="w-4 h-4"></i> Vendor Suggestion / User Reference
                        </span>
                        <p class="text-sm text-blue-900 dark:text-blue-100 whitespace-pre-line leading-relaxed">{{ $procurementRequest->vendor_suggestion }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="p-6">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-4">Requested Items</h2>
            @if($procurementRequest->items->isNotEmpty())
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide w-12">No.</th>
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide">Item</th>
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide w-2/5">Requirement Note</th>
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide w-20 text-center">Qty</th>
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide w-20 text-center">Unit</th>
                                <th class="py-3 px-4 text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide w-28">Picture</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($procurementRequest->items as $item)
                                <tr class="align-top hover:bg-gray-50/50 dark:hover:bg-gray-800/20">
                                    <td class="py-3 px-4 text-gray-500 dark:text-gray-400">{{ $loop->iteration }}</td>
                                    <td class="py-3 px-4">
                                        @php
                                            $lines = [];
                                            if (!empty($item->item_name)) $lines[] = $item->item_name;
                                            if (!empty($item->brand))     $lines[] = 'Brand : ' . $item->brand;
                                            if (!empty($item->type))      $lines[] = 'Type : ' . $item->type;
                                            if (!empty($item->model))     $lines[] = 'Model : ' . $item->model;
                                            if (!empty($item->capacity))  $lines[] = 'Capacity : ' . $item->capacity;
                                            if (!empty($item->specs)) {
                                                $specsLines = array_filter(array_map('trim', explode("\n", $item->specs)));
                                                $lines = array_merge($lines, $specsLines);
                                            }
                                            if (empty($lines) && !empty($item->item_details)) $lines[] = $item->item_details;
                                        @endphp
                                        <div class="text-sm font-medium text-gray-900 dark:text-white leading-relaxed space-y-0.5">
                                            @forelse($lines as $line)
                                                <p>{{ $line }}</p>
                                            @empty
                                                <span class="text-gray-400 italic">—</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $item->item_requirement_note ?: '—' }}</td>
                                    <td class="py-3 px-4 text-center font-semibold text-gray-900 dark:text-white">{{ $item->quantity + 0 }}</td>
                                    <td class="py-3 px-4 text-center text-gray-600 dark:text-gray-300">{{ $item->unit ?: '—' }}</td>
                                    <td class="py-3 px-4">
                                        @if($item->picture)
                                            <a href="{{ Storage::url($item->picture) }}" target="_blank" rel="noopener">
                                                <img src="{{ Storage::url($item->picture) }}" alt="Item picture" class="h-10 w-10 object-cover rounded border border-gray-200 dark:border-gray-700">
                                            </a>
                                        @else
                                            <span class="text-gray-400 dark:text-gray-500 text-xs">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50/70 dark:bg-gray-900/40">
                            <tr>
                                <td colspan="3" class="py-3 px-4 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Total Qty</td>
                                <td class="py-3 px-4 text-center font-bold text-gray-900 dark:text-white">{{ $procurementRequest->items->sum('quantity') + 0 }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @if($procurementRequest->target_purchase)
                    <div class="mt-4 text-sm">
                        <span class="text-xs text-gray-500 block mb-1">Target Purchase</span>
                        <span class="text-gray-800 dark:text-gray-200">{{ $procurementRequest->target_purchase }}</span>
                    </div>
                @endif
            @else
                <div class="bg-gray-50 dark:bg-gray-900/40 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-sm grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div class="sm:col-span-3">
                        <span class="text-xs text-gray-500 block mb-1">Item Name</span>
                        <div class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->item_name ?: '—' }}</div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-500 block mb-1">Quantity</span>
                        <span class="font-medium text-gray-900 dark:text-white">{{ $procurementRequest->quantity + 0 }}</span>
                    </div>
                    <div class="sm:col-span-4">
                        <span class="text-xs text-gray-500 block mb-1">Requirement Note</span>
                        <span class="text-gray-800 dark:text-gray-200">{{ $procurementRequest->item_requirement_note ?: '—' }}</span>
                    </div>
                    <div class="sm:col-span-4">
                        <span class="text-xs text-gray-500 block mb-1">Target Purchase</span>
                        <span class="text-gray-800 dark:text-gray-200">{{ $procurementRequest->target_purchase ?: '—' }}</span>
                    </div>
                </div>
            @endif
        </section>

        <section class="p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Approval &amp; Signatures</h2>
                @if($isAdmin && !$isAllSigned && in_array($currStatus, ['approved', 'processed']))
                    <button type="button" onclick="openApproveAllModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition">
                        <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Approve All Signatures
                    </button>
                @endif
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                @php
                    $signatures = [
                        ['label' => 'PIC',         'value' => $procurementRequest->pic_name,         'field' => 'pic_name',         'approved' => $procurementRequest->is_pic_approved],
                        ['label' => 'Ops Manager', 'value' => $procurementRequest->ops_manager_name, 'field' => 'ops_manager_name', 'approved' => $procurementRequest->is_ops_approved],
                        ['label' => 'FEM Manager', 'value' => $procurementRequest->fem_manager_name, 'field' => 'fem_manager_name', 'approved' => $procurementRequest->is_fem_approved],
                        ['label' => 'COO',         'value' => $procurementRequest->coo_name,         'field' => 'coo_name',         'approved' => $procurementRequest->is_coo_approved],
                    ];
                @endphp
                @foreach($signatures as $sig)
                    <div class="rounded-lg border {{ $sig['approved'] ? 'border-emerald-300 dark:border-emerald-700 bg-emerald-50/30 dark:bg-emerald-900/10' : 'border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30' }} p-3 text-center flex flex-col justify-between transition-colors">
                        <div>
                            <span class="text-[10px] font-semibold uppercase tracking-wider {{ $sig['approved'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400 dark:text-gray-500' }} block mb-2">{{ $sig['label'] }}</span>
                            <p class="font-medium text-sm text-gray-800 dark:text-gray-200 truncate">{{ $sig['value'] ?: '—' }}</p>
                        </div>
                        <div class="mt-3 pt-3 border-t {{ $sig['approved'] ? 'border-emerald-200 dark:border-emerald-800/50' : 'border-gray-200 dark:border-gray-700' }}">
                            @if($sig['approved'])
                                <span class="inline-flex items-center justify-center gap-1 w-full text-[10px] font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    Approved
                                </span>
                            @else
                                @if($isAdmin)
                                    <button type="button" onclick="openSignatureModal('{{ $sig['field'] }}', '{{ addslashes($sig['label']) }}', this)" class="w-full inline-flex items-center justify-center gap-1 px-2 py-1 text-[10px] font-semibold rounded bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                        Validate Signature
                                    </button>
                                @else
                                    <span class="text-[10px] text-gray-400 italic">Waiting for Admin</span>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-[11px] text-gray-500 mt-4 text-center">*Please validate each column after the wet signature is affixed to the printed document.</p>
        </section>
    </div>
</div>

{{-- STATUS ACTION MODAL (Approve Format / Complete / Revision / Reject) --}}
<div id="actionModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeActionModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-start gap-3 mb-4">
                <div id="modalIconWrap" class="flex h-9 w-9 items-center justify-center rounded-full shrink-0"></div>
                <div class="min-w-0">
                    <h3 id="modalTitle" class="text-base font-bold text-gray-900 dark:text-white">Confirm Action</h3>
                    <p id="modalSubtitle" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Please confirm this action.</p>
                </div>
            </div>
            <form action="{{ route('procurement.status', $procurementRequest) }}" method="POST">
                @csrf @method('PATCH')
                <input type="hidden" name="status" id="modalStatusInput" value="">
                <div id="modalNotesGroup" class="mb-4">
                    <label for="review_notes" id="modalNotesLabel" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1.5">Note / Reason</label>
                    <textarea name="review_notes" id="review_notes" rows="3" placeholder="Write a note..." class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white p-2.5 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 resize-none"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="closeActionModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                    <button type="submit" id="modalSubmitBtn" class="px-3 py-1.5 text-sm font-medium rounded-md text-white shadow-sm transition">Submit</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- DELETE CONFIRMATION MODAL --}}
<div id="deleteModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeDeleteModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-red-100 dark:bg-red-900/40 text-red-600 dark:text-red-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Delete Procurement Request</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Are you sure you want to delete this request? This action cannot be undone.</p>
                </div>
            </div>
            <form action="{{ route('procurement.destroy', $procurementRequest) }}" method="POST">
                @csrf @method('DELETE')
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeDeleteModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                    <button type="submit" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition">Delete Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- APPROVE ALL SIGNATURES MODAL --}}
<div id="approveAllModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeApproveAllModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-indigo-100 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Approve All Signatures</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Are you sure you want to validate all signatures for this request?</p>
                </div>
            </div>
            <form action="{{ route('procurement.approve-all-signatures', $procurementRequest) }}" method="POST">
                @csrf @method('PATCH')
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeApproveAllModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                    <button type="submit" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition">Approve All</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- SINGLE SIGNATURE VALIDATION MODAL --}}
<div id="signatureModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeSignatureModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Validate Signature</h3>
                    <p id="signatureModalSubtitle" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Are you sure you want to validate the signature in this column?</p>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeSignatureModal()" class="px-3 py-1.5 text-sm font-medium rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">Cancel</button>
                <button type="button" id="confirmSignatureBtn" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition">Validate</button>
            </div>
        </div>
    </div>
</div>

{{-- FEEDBACK MODAL (Replacing native alert) --}}
<div id="feedbackModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeFeedbackModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-full p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl max-w-md w-full p-5 shadow-2xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex h-9 w-9 items-center justify-center rounded-full shrink-0 bg-red-100 dark:bg-red-900/40 text-red-600 dark:text-red-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 id="feedbackModalTitle" class="text-base font-bold text-gray-900 dark:text-white">Notice</h3>
                    <p id="feedbackModalMessage" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                </div>
            </div>
            <div class="flex justify-end pt-2">
                <button type="button" onclick="closeFeedbackModal()" class="px-3 py-1.5 text-sm font-medium rounded-md text-white bg-slate-800 hover:bg-slate-900 shadow-sm transition">OK</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    'use strict';

    const MODAL_CONFIG = {
        approved: {
            title: 'Approve PR Format',
            subtitle: 'Are you sure you want to approve this PR format?',
            btnText: 'Approve Format',
            btnClass: 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition',
            iconBg: 'bg-emerald-100 dark:bg-emerald-900/40',
            iconColor: 'text-emerald-600 dark:text-emerald-400',
            iconPath: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
            requireNotes: false,
        },
        completed: {
            title: 'Complete Procurement Request',
            subtitle: 'Mark this procurement request as completed?',
            btnText: 'Mark Completed',
            btnClass: 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-slate-700 hover:bg-slate-800 shadow-sm transition',
            iconBg: 'bg-slate-100 dark:bg-slate-700',
            iconColor: 'text-slate-700 dark:text-slate-200',
            iconPath: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
            requireNotes: false,
        },
        revision: {
            title: 'Request Revision',
            subtitle: 'Provide notes so the requester can make corrections.',
            btnText: 'Send Revision',
            btnClass: 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-amber-600 hover:bg-amber-700 shadow-sm transition',
            iconBg: 'bg-amber-100 dark:bg-amber-900/40',
            iconColor: 'text-amber-600 dark:text-amber-400',
            iconPath: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
            requireNotes: true,
        },
        rejected: {
            title: 'Reject Request',
            subtitle: 'Explain the reason for rejection so the requester has clarity.',
            btnText: 'Reject Request',
            btnClass: 'px-3 py-1.5 text-sm font-medium rounded-md text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition',
            iconBg: 'bg-red-100 dark:bg-red-900/40',
            iconColor: 'text-red-600 dark:text-red-400',
            iconPath: 'M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z',
            requireNotes: true,
        },
    };

    const modal = document.getElementById('actionModal');
    const titleEl = document.getElementById('modalTitle');
    const subtitleEl = document.getElementById('modalSubtitle');
    const statusInput = document.getElementById('modalStatusInput');
    const submitBtn = document.getElementById('modalSubmitBtn');
    const notesGroup = document.getElementById('modalNotesGroup');
    const notesLabel = document.getElementById('modalNotesLabel');
    const notesInput = document.getElementById('review_notes');
    const iconWrap = document.getElementById('modalIconWrap');

    const deleteModal = document.getElementById('deleteModal');
    const approveAllModal = document.getElementById('approveAllModal');
    const signatureModal = document.getElementById('signatureModal');
    const feedbackModal = document.getElementById('feedbackModal');

    let pendingSignatureField = null;
    let pendingSignatureBtn = null;
    let pendingSignatureOriginalHtml = '';

    function syncBodyScroll() {
        const anyOpen = [modal, deleteModal, approveAllModal, signatureModal, feedbackModal]
            .some(el => el && !el.classList.contains('hidden'));
        document.body.style.overflow = anyOpen ? 'hidden' : '';
    }

    function openActionModal(action) {
        const cfg = MODAL_CONFIG[action];
        if (!cfg || !modal) return;

        titleEl.textContent = cfg.title;
        subtitleEl.textContent = cfg.subtitle;
        statusInput.value = action;
        submitBtn.textContent = cfg.btnText;
        submitBtn.className = cfg.btnClass;
        iconWrap.className = `flex h-9 w-9 items-center justify-center rounded-full shrink-0 ${cfg.iconBg} ${cfg.iconColor}`;
        iconWrap.innerHTML = `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="${cfg.iconPath}"/></svg>`;

        notesInput.value = '';
        if (cfg.requireNotes) {
            notesGroup.classList.remove('hidden');
            notesLabel.innerHTML = 'Note / Reason <span class="text-red-500">*</span>';
            notesInput.required = true;
            notesInput.placeholder = 'Write a detailed note...';
        } else {
            notesGroup.classList.add('hidden');
            notesInput.required = false;
        }

        modal.classList.remove('hidden');
        syncBodyScroll();
        if (cfg.requireNotes) {
            setTimeout(() => notesInput?.focus(), 100);
        }
    }

    function closeActionModal() {
        if (!modal) return;
        modal.classList.add('hidden');
        syncBodyScroll();
    }

    function openDeleteModal() {
        deleteModal?.classList.remove('hidden');
        syncBodyScroll();
    }

    function closeDeleteModal() {
        deleteModal?.classList.add('hidden');
        syncBodyScroll();
    }

    function openApproveAllModal() {
        approveAllModal?.classList.remove('hidden');
        syncBodyScroll();
    }

    function closeApproveAllModal() {
        approveAllModal?.classList.add('hidden');
        syncBodyScroll();
    }

    function openSignatureModal(field, label, btnElement) {
        pendingSignatureField = field;
        pendingSignatureBtn = btnElement;
        pendingSignatureOriginalHtml = btnElement.innerHTML;

        const sub = document.getElementById('signatureModalSubtitle');
        if (sub) {
            sub.textContent = `Are you sure you want to validate the signature for ${label}?`;
        }
        signatureModal?.classList.remove('hidden');
        syncBodyScroll();
    }

    function closeSignatureModal() {
        signatureModal?.classList.add('hidden');
        syncBodyScroll();
    }

    function showFeedbackModal(title, message) {
        document.getElementById('feedbackModalTitle').textContent = title;
        document.getElementById('feedbackModalMessage').textContent = message;
        feedbackModal?.classList.remove('hidden');
        syncBodyScroll();
    }

    function closeFeedbackModal() {
        feedbackModal?.classList.add('hidden');
        syncBodyScroll();
    }

    document.getElementById('confirmSignatureBtn')?.addEventListener('click', function () {
        if (!pendingSignatureField || !pendingSignatureBtn) return;

        const field = pendingSignatureField;
        const btnElement = pendingSignatureBtn;
        const originalText = pendingSignatureOriginalHtml;
        const confirmBtn = this;

        closeSignatureModal();
        confirmBtn.disabled = true;
        btnElement.disabled = true;
        btnElement.innerHTML = 'Processing...';

        fetch(`{{ route('procurement.signature.update', $procurementRequest->id) }}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ signature_field: field })
        })
        .then(async res => {
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || data.error || 'Server Error');
            return data;
        })
        .then(data => {
            if (data.success) {
                window.location.reload();
            } else {
                showFeedbackModal('Validation Failed', data.error || 'An error occurred while validating signature.');
                btnElement.disabled = false;
                btnElement.innerHTML = originalText;
                confirmBtn.disabled = false;
            }
        })
        .catch(err => {
            showFeedbackModal('Validation Error', err.message || 'Failed to communicate with server.');
            btnElement.disabled = false;
            btnElement.innerHTML = originalText;
            confirmBtn.disabled = false;
        });
    });

    window.openActionModal = openActionModal;
    window.closeActionModal = closeActionModal;
    window.openDeleteModal = openDeleteModal;
    window.closeDeleteModal = closeDeleteModal;
    window.openApproveAllModal = openApproveAllModal;
    window.closeApproveAllModal = closeApproveAllModal;
    window.openSignatureModal = openSignatureModal;
    window.closeSignatureModal = closeSignatureModal;
    window.closeFeedbackModal = closeFeedbackModal;

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeActionModal();
            closeDeleteModal();
            closeApproveAllModal();
            closeSignatureModal();
            closeFeedbackModal();
        }
    });
})();
</script>
@endpush
@endsection