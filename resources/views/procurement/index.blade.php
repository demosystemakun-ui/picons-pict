@extends('layouts.app')

@section('title', 'Procurement Requests')
@section('page-title', 'Procurement Requests')

@section('content')
<div class="w-full px-4 sm:px-6 space-y-6 pb-12">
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

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">Procurement Request</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Manage format approvals, document numbers, and print status.</p>
        </div>
        <a href="{{ route('procurement.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-white bg-slate-900 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-gray-100 rounded-md shadow-sm transition-all">
            <i data-lucide="plus" class="w-4 h-4"></i> Create New PR
        </a>
    </div>

    <div class="border-b border-gray-200 dark:border-gray-700">
        <nav class="-mb-px flex space-x-6 overflow-x-auto" aria-label="Tabs">
            <a href="{{ route('procurement.index') }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors {{ !request('stage') ? 'border-slate-900 text-slate-900 dark:border-white dark:text-white' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                All PRs
            </a>
            <a href="{{ route('procurement.index', ['stage' => 'tahap1']) }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors flex items-center gap-2 {{ request('stage') == 'tahap1' ? 'border-blue-600 text-blue-600 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                PR Stage 1
            </a>
            <a href="{{ route('procurement.index', ['stage' => 'final']) }}"
               class="whitespace-nowrap pb-3 px-1 border-b-2 text-sm font-medium transition-colors flex items-center gap-2 {{ request('stage') == 'final' ? 'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' }}">
                Vendor Comparison (Stage 2)
                <span class="bg-indigo-100 text-indigo-700 text-[10px] px-2 py-0.5 rounded-full dark:bg-indigo-900/50 dark:text-indigo-300">Vendor</span>
            </a>
        </nav>
    </div>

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
                            $rawNo = strtoupper(trim((string) ($r->final_number ?: $r->no)));
                            $hasOfficialNumber = $rawNo !== '' && !str_starts_with($rawNo, 'DRAFT-');
                            $isDraftNumber = !$hasOfficialNumber;

                            $isReadyToPrint = in_array($currStatus, [
                                'ready_to_print', 'ready_for_vendor', 'processed',
                                'pending_review_final', 'pending_final_sign', 'final_approved',
                                'received', 'completed',
                            ], true) || ($currStatus === 'approved' && $hasOfficialNumber);

                            $canOpenComparison = $isReadyToPrint || in_array($currStatus, [
                                'approved', 'ready_to_print', 'processed',
                                'pending_review_final', 'pending_final_sign', 'final_approved',
                                'received', 'completed',
                            ], true);

                            $displayStatus = match (true) {
                                $currStatus === 'approved' && $hasOfficialNumber => 'ready_to_print',
                                $currStatus === 'ready_for_vendor'               => 'ready_to_print',
                                default                                          => $currStatus,
                            };

                            $isAdmin = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);
                            $isOwner = auth()->id() === $r->user_id
                                || (filled(auth()->user()->name) && mb_strtolower(trim((string) auth()->user()->name)) === mb_strtolower(trim((string) $r->request_by)));
                            $canAccessDoc = $isAdmin || ($currStatus === 'pending' && $isOwner);

                            $resolvedSigs = method_exists($r, 'resolvedSignatures') ? $r->resolvedSignatures() : ($r->custom_signatures ?? []);
                            $signerRolesLabel = collect(is_array($resolvedSigs) ? $resolvedSigs : [])
                                ->filter(fn ($s) => is_array($s) && filled(trim((string) ($s['name'] ?? ''))))
                                ->pluck('role')
                                ->implode(', ');

                            $statusColors = [
                                'pending'              => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800/50',
                                'approved'             => 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-900/30 dark:text-sky-400 dark:border-sky-800/50',
                                'ready_to_print'       => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800/50',
                                'rejected'             => 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-900/30 dark:text-rose-400 dark:border-rose-800/50',
                                'revision'             => 'bg-orange-100 text-orange-800 border-orange-200 dark:bg-orange-900/30 dark:text-orange-400 dark:border-orange-800/50',
                                'processed'            => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'pending_review_final' => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'pending_final_sign'   => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'final_approved'       => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-400 dark:border-indigo-800/50',
                                'received'             => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-900/30 dark:text-purple-400 dark:border-purple-800/50',
                                'completed'            => 'bg-slate-100 text-slate-800 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                            ];

                            $statusLabels = [
                                'pending'              => 'Pending Review',
                                'approved'             => 'Pending Number',
                                'ready_to_print'       => 'Ready to Print',
                                'rejected'             => 'Rejected',
                                'revision'             => 'Needs Revision',
                                'processed'            => 'Processed',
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
                            $isFinalPR = $r->final_number && in_array($currStatus, ['processed', 'pending_review_final', 'pending_final_sign', 'final_approved', 'received', 'completed'], true);

                            /* ───────────── Permission flags for row actions ───────────── */
                            $isLocked = in_array($currStatus, [
                                'processed', 'pending_review_final', 'pending_final_sign',
                                'final_approved', 'received', 'completed',
                            ], true);

                            // Approve only when still pending
                            $canApprove = $isAdmin && $currStatus === 'pending';

                            // Revision / Reject: pending, or approved without an official number
                            $canReview = $isAdmin && (
                                $currStatus === 'pending'
                                || ($currStatus === 'approved' && !$hasOfficialNumber)
                            );

                            // Edit: admin can edit any draft (any non-locked status);
                            // owner can edit own draft while pending / revision / rejected.
                            $canEdit = $isDraftNumber && (
                                ($isAdmin && in_array($currStatus, ['pending', 'approved', 'ready_to_print', 'revision', 'rejected'], true))
                                || ($isOwner && in_array($currStatus, ['pending', 'revision', 'rejected'], true))
                            );

                            // Delete: admin can delete any non-locked request;
                            // owner can delete own draft while pending / revision / rejected.
                            $canDelete = ($isAdmin && !$isLocked)
                                || ($isOwner && $isDraftNumber && in_array($currStatus, ['pending', 'revision', 'rejected'], true));
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex flex-col gap-1">
                                    <div class="font-medium text-gray-900 dark:text-white font-mono">{{ $r->no }}</div>
                                    <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold {{ $r->source === 'consumable' ? 'border-blue-200 bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800/50' : 'border-gray-200 bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-400 dark:border-gray-700' }}">
                                            {{ $r->source === 'consumable' ? 'CONSUMABLE' : 'MANUAL' }}
                                        </span>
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
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-1">
                                    @if(request('stage') == 'final')
                                        <a href="{{ route('procurement.pdf.final', $r) }}" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded border border-teal-600 bg-white text-teal-700 hover:bg-teal-50 transition">
                                            <i data-lucide="file-text" class="w-3.5 h-3.5"></i> View Document
                                        </a>
                                        @if(in_array($currStatus, ['final_approved', 'received', 'completed'], true))
                                            <a href="{{ route('procurement.comparisons.index', $r) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded bg-slate-600 hover:bg-slate-700 text-white shadow-sm transition">
                                                <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Detail
                                            </a>
                                        @endif
                                    @else
                                        {{-- View / Fix Revision / quick Edit --}}
                                        @if($currStatus === 'revision' && $isOwner)
                                            <a href="{{ route('procurement.edit', $r) }}" class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-bold rounded-md bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition animate-pulse">
                                                <i data-lucide="edit" class="w-3.5 h-3.5"></i> Fix Revision
                                            </a>
                                        @else
                                            <a href="{{ route('procurement.show', $r) }}" class="p-1.5 text-gray-400 hover:text-slate-900 dark:hover:text-white rounded transition" title="View Details">
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                            </a>
                                            @if($canEdit)
                                                <a href="{{ route('procurement.edit', $r) }}" class="p-1.5 text-amber-500 hover:text-amber-600 dark:text-amber-400 dark:hover:text-amber-300 rounded transition" title="Edit Request">
                                                    <i data-lucide="pencil" class="w-4 h-4"></i>
                                                </a>
                                            @endif
                                        @endif

                                        {{-- Direct Approve button --}}
                                        @if($canApprove)
                                            <button type="button" data-action-url="{{ route('procurement.status', $r) }}" data-action-type="approved" data-doc-no="{{ $r->no }}" onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)" class="px-2 py-1 text-[11px] font-semibold rounded bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800/50 transition">
                                                Approve Format
                                            </button>
                                        @elseif($currStatus === 'approved' && !$hasOfficialNumber && $isAdmin)
                                            <a href="{{ route('procurement.show', $r) }}" class="px-2 py-1 text-[11px] font-semibold rounded bg-sky-50 text-sky-700 hover:bg-sky-100 border border-sky-200 dark:bg-sky-900/30 dark:text-sky-300 dark:border-sky-800/50 transition">
                                                Set No.
                                            </a>
                                        @endif

                                        {{-- Dropdown (More Actions) --}}
                                        <div class="inline-block">
                                            <button type="button" onclick="toggleDropdown('dropdown-{{ $r->id }}', this)" class="p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 rounded transition" title="More Actions">
                                                <i data-lucide="more-vertical" class="w-4 h-4"></i>
                                            </button>

                                            <div id="dropdown-{{ $r->id }}" class="hidden fixed w-52 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-xl z-[100] py-1 text-left">
                                                {{-- Review actions: Revision & Reject --}}
                                                @if($canReview)
                                                    <button type="button" data-action-url="{{ route('procurement.status', $r) }}" data-action-type="revision" data-doc-no="{{ $r->no }}" onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition">
                                                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Request Revision
                                                    </button>
                                                    <button type="button" data-action-url="{{ route('procurement.status', $r) }}" data-action-type="rejected" data-doc-no="{{ $r->no }}" onclick="openActionModal(this.dataset.actionUrl, this.dataset.actionType, this.dataset.docNo)" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 transition">
                                                        <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Reject Request
                                                    </button>
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                @endif

                                                {{-- Vendor Comparison --}}
                                                @if($canOpenComparison && $isAdmin)
                                                    <a href="{{ route('procurement.comparisons.index', $r) }}" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Vendor Comparison
                                                    </a>
                                                @endif

                                                {{-- Print / PDF --}}
                                                @if($canAccessDoc || ($isReadyToPrint && $isOwner))
                                                    @php
                                                        $isDraftDoc = (!$isAdmin && $currStatus === 'pending') || !$hasOfficialNumber;
                                                        $printRoute = $isFinalPR ? route('procurement.print.final', $r) : route('procurement.print', $r);
                                                        $pdfRoute   = $isFinalPR ? route('procurement.pdf.final', $r) : route('procurement.pdf', $r);
                                                    @endphp
                                                    <button type="button" data-print-url="{{ $printRoute }}" onclick="printDirect(this.dataset.printUrl)" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i> {{ $isDraftDoc ? 'Print Draft' : 'Print Form' }}
                                                    </button>
                                                    <a href="{{ $pdfRoute }}" target="_blank" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                                        <i data-lucide="file-down" class="w-3.5 h-3.5"></i> {{ $isDraftDoc ? 'Download PDF Draft' : 'Download PDF' }}
                                                    </a>
                                                @endif

                                                {{-- Edit Data --}}
                                                @if($canEdit)
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                    <a href="{{ route('procurement.edit', $r) }}" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition">
                                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit Data
                                                    </a>
                                                @endif

                                                {{-- Delete --}}
                                                @if($canDelete)
                                                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                                                    <button type="button" data-delete-url="{{ route('procurement.destroy', $r) }}" data-doc-no="{{ $r->no }}" onclick="openDeleteModal(this.dataset.deleteUrl, this.dataset.docNo)" class="w-full flex items-center gap-2 px-4 py-2 text-xs text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 transition">
                                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Delete Request
                                                    </button>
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
<div id="actionModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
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

{{-- Delete Confirmation Modal --}}
<div id="deleteModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeDeleteModal()"></div>
        <div class="relative inline-block align-bottom bg-white dark:bg-gray-800 rounded-xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-gray-200 dark:border-gray-700">
            <form id="deleteModalForm" action="" method="POST" class="p-6">
                @csrf
                @method('DELETE')

                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-400">
                        <i data-lucide="trash-2" class="w-5 h-5"></i>
                    </div>
                    <div class="flex-1 mt-1">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white leading-6">Delete Procurement Request</h3>
                        <p id="deleteDocNumber" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"></p>
                    </div>
                </div>

                <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">
                    This action <span class="font-semibold text-rose-600 dark:text-rose-400">cannot be undone</span>.
                    All related data — items, vendors, comparisons, and attachments — will be permanently deleted.
                </p>

                <div class="mt-6 flex items-center justify-end gap-3">
                    <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-rose-600 hover:bg-rose-700 shadow-sm transition">
                        <i data-lucide="trash-2" class="w-4 h-4"></i> Delete Permanently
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

    if (top + dropdownRect.height > window.innerHeight) top = rect.top - dropdownRect.height - 4;
    if (left < 10) left = rect.left;

    dropdown.style.top = `${top}px`;
    dropdown.style.left = `${left}px`;
}

document.addEventListener('click', function(event) {
    if (!event.target.closest('.inline-block') && !event.target.closest('[id^="dropdown-"]')) {
        document.querySelectorAll('[id^="dropdown-"]').forEach(el => el.classList.add('hidden'));
    }
});

window.addEventListener('scroll', function() {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => el.classList.add('hidden'));
}, true);

function printDirect(url) {
    let iframe = document.getElementById('printFrame');
    if (iframe) iframe.remove();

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
                if (document.getElementById('printFrame')) document.getElementById('printFrame').remove();
            }, 1000);
        }, 300);
    };
}

/* ───────── Approval / Revision / Reject Modal ───────── */
function openActionModal(actionUrl, actionType, docNo) {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => el.classList.add('hidden'));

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
        title.innerText = 'Approve Format';
        iconCont.className = 'flex-shrink-0 flex items-center justify-center h-10 w-10 rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400';
        icon.setAttribute('data-lucide', 'check');
        btn.className = 'inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition';
        btn.innerText = 'Approve Format';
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

/* ───────── Delete Confirmation Modal ───────── */
function openDeleteModal(deleteUrl, docNo) {
    document.querySelectorAll('[id^="dropdown-"]').forEach(el => el.classList.add('hidden'));

    document.getElementById('deleteModalForm').action = deleteUrl;
    document.getElementById('deleteDocNumber').innerText = 'Document: ' + docNo;
    document.getElementById('deleteModal').classList.remove('hidden');

    if (window.lucide) lucide.createIcons();
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeActionModal();
        closeDeleteModal();
    }
});
</script>
@endpush