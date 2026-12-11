@extends('layouts.app')

@section('title', 'Procurement Requests')
@section('page-title', 'Procurement Requests')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 pb-12">
    {{-- Flash Message --}}
    @if(session('success'))
        <div class="flex items-center gap-3 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 dark:bg-emerald-950/30 dark:border-emerald-800/50 dark:text-emerald-300 shadow-sm transition">
            <div class="p-1 rounded-md bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
            </div>
            <p class="text-sm font-medium">{{ session('success') }}</p>
        </div>
    @endif

    @if(session('error'))
        <div class="flex items-center gap-3 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 dark:bg-rose-950/30 dark:border-rose-800/50 dark:text-rose-300 shadow-sm transition">
            <div class="p-1 rounded-md bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-400">
                <i data-lucide="alert-circle" class="w-5 h-5"></i>
            </div>
            <p class="text-sm font-medium">{{ session('error') }}</p>
        </div>
    @endif

    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">Procurement Request</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Manage approvals and track the status of goods &amp; services procurement documents.</p>
        </div>
        <a href="{{ route('procurement.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-white bg-slate-900 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-gray-100 rounded-md shadow-sm transition-all">
            <i data-lucide="plus" class="w-4 h-4"></i> Create New PR
        </a>
    </div>

    {{-- TAB FILTER --}}
    <div class="border-b border-gray-200 dark:border-gray-700">
        <nav class="-mb-px flex space-x-6 overflow-x-auto" aria-label="Tabs">
            <a href="{{ route('procurement.index') }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors
                      {{ !request('stage') ? 'border-slate-900 text-slate-900 dark:border-white dark:text-white' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                All PRs
            </a>

            <a href="{{ route('procurement.index', ['stage' => 'tahap1']) }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors flex items-center gap-2
                      {{ request('stage') == 'tahap1' ? 'border-blue-600 text-blue-600 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                PR Tahap 1
            </a>

            <a href="{{ route('procurement.index', ['stage' => 'final']) }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors flex items-center gap-2
                      {{ request('stage') == 'final' ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                Vendor Comparison (Tahap 2)
                <span class="bg-indigo-100 text-indigo-700 text-[10px] px-2 py-0.5 rounded-full dark:bg-indigo-900/50 dark:text-indigo-300">Vendor</span>
            </a>
        </nav>
    </div>

    {{-- Data Table --}}
    <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Document No.</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Method</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Date</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Request By</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Division</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">Description</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center">Qty</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider text-center">Status</th>
                        <th class="px-4 py-3 text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse ($requests as $r)
                        @php
                            $currStatus = $r->status ?? 'pending';

                            // Resolve custom signatures tanpa bergantung pada kolom is_*_approved yang sudah dihapus
                            $resolvedSigs = [];
                            if (method_exists($r, 'resolvedSignatures')) {
                                $resolvedSigs = $r->resolvedSignatures();
                            } elseif (!empty($r->custom_signatures)) {
                                $decoded = is_string($r->custom_signatures)
                                    ? json_decode($r->custom_signatures, true)
                                    : $r->custom_signatures;
                                $resolvedSigs = is_array($decoded) ? $decoded : [];
                            }

                            $activeSigners = collect($resolvedSigs)
                                ->filter(fn ($s) => is_array($s) && filled(trim((string) ($s['name'] ?? ''))))
                                ->values();

                            $hasActiveSigners = $activeSigners->isNotEmpty();
                            $signerRolesLabel = $activeSigners->pluck('role')->filter()->implode(', ');

                            // Di alur baru: dianggap siap vendor jika sudah approved & memiliki minimal 1 signer terpasang
                            // (atau sudah melewati tahap approved ke processed/final)
                            $isAllSigned = in_array($currStatus, [
                                'processed', 'pending_review_final', 'pending_final_sign', 'final_approved', 'received', 'completed'
                            ]) || ($currStatus === 'approved' && $hasActiveSigners && (bool) ($r->signatures_validated_at ?? $r->ttd_approved_at ?? false));

                            $isAdmin = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);
                            $isOwner = auth()->id() === $r->user_id
                                || (filled(auth()->user()->name) && mb_strtolower(trim((string) auth()->user()->name)) === mb_strtolower(trim((string) $r->request_by)));
                            $canAccessDoc = $isAdmin || ($currStatus === 'pending' && $isOwner);

                            $displayStatus = $currStatus;
                            if ($currStatus === 'approved' && $isAllSigned) {
                                $displayStatus = 'ready_for_vendor';
                            }

                            $statusColors = [
                                'pending'              => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800/50',
                                'approved'             => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800/50',
                                'ready_for_vendor'     => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'rejected'             => 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-900/30 dark:text-rose-400 dark:border-rose-800/50',
                                'revision'             => 'bg-orange-100 text-orange-800 border-orange-200 dark:bg-orange-900/30 dark:text-orange-400 dark:border-orange-800/50',
                                'processed'            => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800/50',
                                'pending_review_final' => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'pending_final_sign'   => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'final_approved'       => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'received'             => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-900/30 dark:text-purple-400 dark:border-purple-800/50',
                                'completed'            => 'bg-slate-100 text-slate-800 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                            ];

                            $statusLabels = [
                                'pending'              => 'Pending Review',
                                'approved'             => 'Pending TTD',
                                'ready_for_vendor'     => 'Ready for Vendor',
                                'rejected'             => 'Rejected',
                                'revision'             => 'Needs Revision',
                                'processed'            => 'Processed (Purchased)',
                                'pending_review_final' => 'Pending Review Final',
                                'pending_final_sign'   => 'Pending Final Sign',
                                'final_approved'       => 'Final Approved',
                                'received'             => 'Received',
                                'completed'            => 'Completed',
                            ];

                            $statusLabel = $statusLabels[$displayStatus] ?? ucwords(str_replace('_', ' ', $displayStatus));

                            $methodColors = [
                                'po'            => 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-900/20 dark:text-blue-400 dark:border-blue-800/50',
                                'cash_advance'  => 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-900/20 dark:text-purple-400 dark:border-purple-800/50',
                                'reimbursement' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-900/20 dark:text-indigo-400 dark:border-indigo-800/50',
                            ];
                            $methodLabels = [
                                'po'            => 'PO',
                                'cash_advance'  => 'Cash Advance',
                                'reimbursement' => 'Reimbursement',
                            ];
                            $currMethod = $r->procurement_method ?? 'po';

                            $isFinalPR = $r->final_number && in_array($currStatus, ['processed', 'pending_review_final', 'pending_final_sign', 'final_approved', 'received', 'completed']);
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex flex-col gap-1">
                                    <div class="font-medium text-gray-900 dark:text-white font-mono">
                                        {{ $r->final_number ?? $r->no }}
                                    </div>

                                    @if($r->final_number)
                                        <div class="text-[10px] text-gray-500 dark:text-gray-400">
                                            Initial PR: {{ $r->no }}
                                        </div>
                                    @endif

                                    <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        @if($r->source === 'consumable')
                                            <span class="inline-flex items-center rounded border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800/50">
                                                CONSUMABLE
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700">
                                                MANUAL
                                            </span>
                                        @endif

                                        @if($signerRolesLabel)
                                            <span class="text-[10px] text-gray-400 dark:text-gray-500" title="TTD: {{ $signerRolesLabel }}">
                                                {{ \Illuminate\Support\Str::limit($signerRolesLabel, 24) }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded border px-2 py-0.5 text-xs font-medium {{ $methodColors[$currMethod] ?? $methodColors['po'] }}">
                                    {{ $methodLabels[$currMethod] ?? 'PO' }}
                                </span>
                            </td>

                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $r->date->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $r->request_by }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300 border border-gray-200 dark:border-gray-700">
                                    {{ $r->division }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300 max-w-xs truncate" title="{{ $r->description }}">{{ $r->description }}</td>
                            <td class="px-4 py-3 text-center font-medium text-gray-900 dark:text-white">{{ $r->quantity + 0 }}</td>

                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-xs font-semibold cursor-help {{ $statusColors[$displayStatus] ?? $statusColors['pending'] }}"
                                      @if($currStatus === 'revision' && $r->review_notes) title="Revision Note: {{ $r->review_notes }}" @endif>
                                    {{ $statusLabel }}
                                    @if($currStatus === 'revision')
                                        <i data-lucide="info" class="w-3 h-3 ml-1"></i>
                                    @endif
                                </span>
                            </td>

                            {{-- KOLOM ACTIONS --}}
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-1">

                                    {{-- ═══ TAB VENDOR COMPARISON (TAHAP 2) ═══ --}}
                                    @if(request('stage') == 'final')
                                        <a href="{{ route('procurement.pdf.final', $r) }}" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded border border-teal-600 bg-white text-teal-700 hover:bg-teal-50 transition" title="View PDF Document">
                                            <i data-lucide="file-text" class="w-3.5 h-3.5"></i> View Document
                                        </a>

                                        @if($isAdmin)
                                            @if($currStatus === 'pending_review_final')
                                                <button type="button"
                                                        data-confirm-url="{{ route('procurement.approve-final-format', $r) }}"
                                                        data-doc-no="{{ $r->final_number ?? $r->no }}"
                                                        data-modal-title="Approve Final PR Format"
                                                        data-modal-message="Are you sure this Final PR format is accurate and ready to proceed?"
                                                        data-modal-btn="Approve"
                                                        data-modal-theme="emerald"
                                                        onclick="openConfirmModal(this.dataset)"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition">
                                                    <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Approve
                                                </button>
                                            @elseif($currStatus === 'pending_final_sign')
                                                <button type="button"
                                                        data-confirm-url="{{ route('procurement.validate-final-signature', $r) }}"
                                                        data-final-number="{{ $r->final_number }}"
                                                        data-doc-no="{{ $r->final_number ?? $r->no }}"
                                                        data-modal-title="Validate Final PR Signature"
                                                        data-modal-message="Has the Manager signed this Final PR document?"
                                                        data-modal-btn="Validate"
                                                        data-modal-theme="indigo"
                                                        onclick="openConfirmModal(this.dataset)"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition">
                                                    <i data-lucide="pen-tool" class="w-3.5 h-3.5"></i> Validate
                                                </button>
                                            @endif
                                        @endif

                                        @if(in_array($currStatus, ['final_approved', 'received', 'completed']))
                                            <a href="{{ route('procurement.comparisons.index', $r) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded bg-slate-600 hover:bg-slate-700 text-white shadow-sm transition">
                                                <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Detail
                                            </a>
                                        @endif

                                    {{-- ═══ TAB ALL PR & TAHAP 1 ═══ --}}
                                    @else
                                        @if($currStatus === 'revision' && $isOwner)
                                            <a href="{{ route('procurement.edit', $r) }}" class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-bold rounded-md bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition animate-pulse" title="Fix Data Based on Admin Notes">
                                                <i data-lucide="edit" class="w-3.5 h-3.5"></i> Fix Revision
                                            </a>
                                        @else
                                            <a href="{{ route('procurement.show', $r) }}" class="p-1.5 text-gray-400 hover:text-slate-900 dark:hover:text-white rounded transition" title="View Details">
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                            </a>
                                        @endif

                                        @if($currStatus === 'pending' && $isAdmin)
                                            <button type="button" data-action-url="{{ route('procurement.status', $r) }}" data-action-type="approved" data-doc-no="{{ $r->no }}" onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)" class="px-2 py-1 text-[11px] font-semibold rounded bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800/50 transition" title="Approve Request">
                                                Approve
                                            </button>
                                        @endif

                                        {{-- Dropdown Menu --}}
                                        <div class="inline-block">
                                            <button type="button" onclick="toggleDropdown('dropdown-{{ $r->id }}', this)" class="p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 rounded transition" title="More Actions">
                                                <i data-lucide="more-vertical" class="w-4 h-4"></i>
                                            </button>

                                            <div id="dropdown-{{ $r->id }}" class="hidden fixed w-48 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-xl z-[100] py-1 text-left">
                                                @if($currStatus === 'pending' && $isAdmin)
                                                    <button type="button"
                                                            data-action-url="{{ route('procurement.status', $r) }}"
                                                            data-action-type="revision"
                                                            data-doc-no="{{ $r->no }}"
                                                            onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)"
                                                            class="w-full flex items-center gap-2 px-4 py-2 text-xs text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition">
                                                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Request Revision
                                                    </button>
                                                    <button type="button"
                                                            data-action-url="{{ route('procurement.status', $r) }}"
                                                            data-action-type="rejected"
                                                            data-doc-no="{{ $r->no }}"
                                                            onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)"
                                                            class="w-full flex items-center gap-2 px-4 py-2 text-xs text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 transition">
                                                        <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Reject Request
                                                    </button>
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                @endif

                                                @if($currStatus === 'approved' && !$isAllSigned && $isAdmin)
                                                    <button type="button"
                                                            data-signature-url="{{ route('procurement.approve-all-signatures', $r) }}"
                                                            data-doc-no="{{ $r->no }}"
                                                            onclick="openSignatureModal(this.dataset.signatureUrl, this.dataset.docNo)"
                                                            class="w-full flex items-center gap-2 px-4 py-2 text-xs text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-900/20 transition">
                                                        <i data-lucide="pen-tool" class="w-3.5 h-3.5"></i> Approve TTD
                                                    </button>
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                @endif

                                                @if(in_array($currStatus, ['processed', 'pending_review_final', 'pending_final_sign', 'final_approved', 'received', 'completed']) || ($currStatus === 'approved' && $isAllSigned))
                                                    <a href="{{ route('procurement.comparisons.index', $r) }}" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Vendor Comparison
                                                    </a>
                                                @endif

                                                {{-- PRINT & PDF: Admin semua status; User saat Pending Review (Draft) atau Pending TTD (Approved) --}}
                                                @if($canAccessDoc || ($currStatus === 'approved' && $isOwner))
                                                    @php
                                                        $isDraftDoc = (!$isAdmin && $currStatus === 'pending');
                                                        $printRoute = $isFinalPR ? route('procurement.print.final', $r) : route('procurement.print', $r);
                                                        $pdfRoute = $isFinalPR ? route('procurement.pdf.final', $r) : route('procurement.pdf', $r);
                                                    @endphp
                                                    <button type="button" data-print-url="{{ $printRoute }}" onclick="printDirect(this.dataset.printUrl)" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i> {{ $isDraftDoc ? 'Print Draft' : 'Print Form' }}
                                                    </button>
                                                    <a href="{{ $pdfRoute }}" target="_blank" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="file-down" class="w-3.5 h-3.5"></i> {{ $isDraftDoc ? 'Download PDF Draft' : 'Download PDF' }}
                                                    </a>
                                                @endif

                                                @if(in_array($currStatus, ['pending', 'revision']) && $isAdmin)
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                    <a href="{{ route('procurement.edit', $r) }}" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition">
                                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit Data
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">
                                <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 text-gray-300 dark:text-gray-600"></i>
                                <p class="text-sm">No Procurement Request data yet.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
            <div class="px-4 py-3 border-t border-gray-200 dark:border-gray-700">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
</div>

{{-- Approval & Review Modal --}}
<div id="actionModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeActionModal()"></div>
        <div class="relative inline-block align-bottom bg-white dark:bg-gray-800 rounded-xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-gray-200 dark:border-gray-700">
            <form id="actionModalForm" action="" method="POST" class="p-6">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" id="modalStatusInput" value="">

                <div class="flex items-start gap-4">
                    <div id="modalIconContainer" class="flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full">
                        <i id="modalIcon" data-lucide="help-circle" class="w-5 h-5"></i>
                    </div>
                    <div class="flex-1 mt-1">
                        <h3 id="modalTitle" class="text-base font-semibold text-gray-900 dark:text-white leading-6"></h3>
                        <p id="modalDocNumber" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                    </div>
                </div>

                <div id="notesContainer" class="mt-5 space-y-1.5">
                    <label for="review_notes" id="notesLabel" class="block text-xs font-medium text-gray-700 dark:text-gray-300">
                        Notes &amp; Reason <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="review_notes" id="review_notes" rows="3"
                        class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white p-3 focus:ring-2 focus:ring-slate-500 focus:border-slate-500 focus:outline-none transition"
                        placeholder="Provide a clear reason or instruction..."></textarea>
                </div>

                <div class="mt-6 flex items-center justify-end gap-3">
                    <button type="button" onclick="closeActionModal()" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancel
                    </button>
                    <button type="submit" id="modalSubmitBtn" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white shadow-sm transition">
                        Confirm
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Generic Confirmation Modal --}}
<div id="confirmModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="confirm-modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeConfirmModal()"></div>
        <div class="relative inline-block align-bottom bg-white dark:bg-gray-800 rounded-xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-gray-200 dark:border-gray-700">
            <form id="confirmModalForm" action="" method="POST" class="p-6">
                @csrf
                @method('PATCH')
                <input type="hidden" name="final_number" id="confirmFinalNumberInput" value="">

                <div class="flex items-start gap-4">
                    <div id="confirmModalIconWrap" class="flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400">
                        <i id="confirmModalIcon" data-lucide="check-check" class="w-5 h-5"></i>
                    </div>
                    <div class="flex-1 mt-0.5">
                        <h3 id="confirm-modal-title" class="text-base font-semibold text-gray-900 dark:text-white leading-6">Confirm Action</h3>
                        <p id="confirmModalDocNumber" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                    </div>
                </div>

                <p id="confirmModalMessage" class="mt-4 text-sm text-gray-600 dark:text-gray-300 leading-relaxed"></p>

                <div class="mt-6 flex items-center justify-end gap-3">
                    <button type="button" onclick="closeConfirmModal()" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancel
                    </button>
                    <button type="submit" id="confirmModalSubmitBtn" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition">
                        Confirm
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Validate All Signatures Modal --}}
<div id="signatureModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="signature-modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeSignatureModal()"></div>
        <div class="relative inline-block align-bottom bg-white dark:bg-gray-800 rounded-xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-gray-200 dark:border-gray-700">
            <form id="signatureModalForm" action="" method="POST" class="p-6">
                @csrf
                @method('PATCH')

                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400">
                        <i data-lucide="pen-tool" class="w-5 h-5"></i>
                    </div>
                    <div class="flex-1 mt-0.5">
                        <h3 id="signature-modal-title" class="text-base font-semibold text-gray-900 dark:text-white leading-6">
                            Validate All Signatures
                        </h3>
                        <p id="signatureDocNumber" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                    </div>
                </div>

                <p class="mt-4 text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                    Are you sure all signatures on this document have been validated and are ready to proceed to the next stage?
                </p>

                <div class="mt-6 flex items-center justify-end gap-3">
                    <button type="button" onclick="closeSignatureModal()" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition">
                        <i data-lucide="check" class="w-4 h-4"></i> Yes, Validate Signatures
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleDropdown(id, btnElement) {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => {
        if (el.id !== id) el.classList.add('hidden');
    });

    const dropdown = document.getElementById(id);
    if (!dropdown) return;

    if (!dropdown.classList.contains('hidden')) {
        dropdown.classList.add('hidden');
        return;
    }

    const rect = btnElement.getBoundingClientRect();
    dropdown.classList.remove('hidden');
    const dropdownRect = dropdown.getBoundingClientRect();

    let top = rect.bottom + 4;
    let left = rect.right - dropdownRect.width;

    if (top + dropdownRect.height > window.innerHeight) {
        top = rect.top - dropdownRect.height - 4;
    }

    if (left < 10) {
        left = rect.left;
    }

    dropdown.style.top = `${top}px`;
    dropdown.style.left = `${left}px`;
}

document.addEventListener('click', function(event) {
    if (!event.target.closest('.inline-block') && !event.target.closest('[id^="dropdown-"]')) {
        document.querySelectorAll('[id^="dropdown-"]').forEach(el => {
            el.classList.add('hidden');
        });
    }
});

window.addEventListener('scroll', function() {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => {
        el.classList.add('hidden');
    });
}, true);

function printDirect(url) {
    let iframe = document.getElementById('printFrame');

    if (iframe) {
        iframe.remove();
    }

    iframe = document.createElement('iframe');
    iframe.id = 'printFrame';
    iframe.style.position = 'fixed';
    iframe.style.right = '0';
    iframe.style.bottom = '0';
    iframe.style.width = '0';
    iframe.style.height = '0';
    iframe.style.border = '0';
    document.body.appendChild(iframe);

    iframe.src = url;
    iframe.onload = function() {
        setTimeout(function() {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();

            setTimeout(() => {
                if (document.getElementById('printFrame')) {
                    document.getElementById('printFrame').remove();
                }
            }, 1000);
        }, 300);
    };
}

function openActionModal(actionUrl, actionType, docNo) {
    const modal      = document.getElementById('actionModal');
    const form       = document.getElementById('actionModalForm');
    const title      = document.getElementById('modalTitle');
    const docText    = document.getElementById('modalDocNumber');
    const input      = document.getElementById('modalStatusInput');
    const btn        = document.getElementById('modalSubmitBtn');
    const iconCont   = document.getElementById('modalIconContainer');
    const icon       = document.getElementById('modalIcon');
    const notesInput = document.getElementById('review_notes');
    const notesLabel = document.getElementById('notesLabel');

    form.action = actionUrl;
    input.value = actionType;
    docText.innerText = 'Document: ' + docNo;
    modal.classList.remove('hidden');

    if (actionType === 'approved') {
        title.innerText = 'Approve Request';
        iconCont.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400';
        icon.setAttribute('data-lucide', 'check');
        btn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition';
        btn.innerText = 'Approve';
        notesLabel.innerHTML = 'Additional Notes <span class="text-xs text-gray-400 font-normal">(Optional)</span>';
        notesInput.required = false;
        notesInput.placeholder = 'Add a note if necessary...';
    } else if (actionType === 'revision') {
        title.innerText = 'Request Revision';
        iconCont.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-amber-100 dark:bg-amber-900/50 text-amber-600 dark:text-amber-400';
        icon.setAttribute('data-lucide', 'rotate-ccw');
        btn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-amber-600 hover:bg-amber-700 shadow-sm transition';
        btn.innerText = 'Send Revision';
        notesLabel.innerHTML = 'Revision Instructions <span class="text-rose-500">*</span>';
        notesInput.required = true;
        notesInput.placeholder = 'Explain which parts need to be fixed...';
    } else if (actionType === 'rejected') {
        title.innerText = 'Reject Request';
        iconCont.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-400';
        icon.setAttribute('data-lucide', 'x');
        btn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition';
        btn.innerText = 'Reject';
        notesLabel.innerHTML = 'Rejection Reason <span class="text-rose-500">*</span>';
        notesInput.required = true;
        notesInput.placeholder = 'Explain why this request is rejected...';
    }

    if (window.lucide) lucide.createIcons();
}

function closeActionModal() {
    document.getElementById('actionModal').classList.add('hidden');
    document.getElementById('review_notes').value = '';
}

function openConfirmModal(dataset) {
    const modal = document.getElementById('confirmModal');
    const form = document.getElementById('confirmModalForm');
    const finalNumberInput = document.getElementById('confirmFinalNumberInput');
    const title = document.getElementById('confirm-modal-title');
    const docText = document.getElementById('confirmModalDocNumber');
    const msg = document.getElementById('confirmModalMessage');
    const submitBtn = document.getElementById('confirmModalSubmitBtn');
    const iconWrap = document.getElementById('confirmModalIconWrap');
    const icon = document.getElementById('confirmModalIcon');

    form.action = dataset.confirmUrl;
    finalNumberInput.value = dataset.finalNumber || '';
    title.innerText = dataset.modalTitle || 'Confirm Action';
    docText.innerText = 'Document: ' + (dataset.docNo || '');
    msg.innerText = dataset.modalMessage || 'Are you sure you want to proceed?';
    submitBtn.innerText = dataset.modalBtn || 'Confirm';

    if (dataset.modalTheme === 'indigo') {
        iconWrap.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400';
        icon.setAttribute('data-lucide', 'pen-tool');
        submitBtn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition';
    } else {
        iconWrap.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400';
        icon.setAttribute('data-lucide', 'check-check');
        submitBtn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition';
    }

    modal.classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
}

function closeConfirmModal() {
    document.getElementById('confirmModal').classList.add('hidden');
    document.getElementById('confirmFinalNumberInput').value = '';
}

function openSignatureModal(actionUrl, docNo) {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => el.classList.add('hidden'));

    const modal = document.getElementById('signatureModal');
    const form = document.getElementById('signatureModalForm');
    const docText = document.getElementById('signatureDocNumber');

    form.action = actionUrl;
    docText.innerText = 'Document: ' + docNo;
    modal.classList.remove('hidden');

    if (window.lucide) lucide.createIcons();
}

function closeSignatureModal() {
    document.getElementById('signatureModal').classList.add('hidden');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeActionModal();
        closeConfirmModal();
        closeSignatureModal();
    }
});
</script>
@endpush