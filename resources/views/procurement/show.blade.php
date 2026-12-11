{{-- resources/views/procurement/show.blade.php --}}
@extends('layouts.app')

@section('title', 'Procurement Request Detail')
@section('page-title', 'Procurement Request Detail')

@php
    /* ═══ HELPERS FORMAT SURAT ═══ */
    if (! function_exists('pr_form_nl2p')) {
        function pr_form_nl2p(?string $str): string {
            $cleaned = preg_replace("/[\r\n]{3,}/", "\n\n", trim($str ?? ''));
            return nl2br(e($cleaned));
        }
    }

    if (! function_exists('pr_form_checkbox')) {
        function pr_form_checkbox(bool $checked): string {
            return $checked ? '&#9745;' : '&#9744;';
        }
    }

    /**
     * Format teks menjadi: Nama Barang (Brand: X, Type: Y, Reason: Z)
     * Mengabaikan field yang kosong atau berisi '-'
     */
    if (! function_exists('pr_form_detail_text')) {
        function pr_form_detail_text(?array $it): string {
            if (!$it) return '';

            $name = trim((string) ($it['item'] ?? $it['item_name'] ?? ''));
            $d    = [];

            if (!empty($it['brand']) && trim($it['brand']) !== '-')       $d[] = 'Brand: ' . trim($it['brand']);
            if (!empty($it['type']) && trim($it['type']) !== '-')         $d[] = 'Type: ' . trim($it['type']);
            if (!empty($it['model']) && trim($it['model']) !== '-')       $d[] = 'Model: ' . trim($it['model']);
            if (!empty($it['capacity']) && trim($it['capacity']) !== '-') $d[] = 'Capacity: ' . trim($it['capacity']);

            if (!empty($it['specs'])) {
                foreach (preg_split('/\r\n|\r|\n/', (string) $it['specs']) as $line) {
                    $line = trim($line);
                    if ($line !== '' && $line !== '-') {
                        $d[] = $line;
                    }
                }
            }

            if (!empty($it['requirement']) && trim($it['requirement']) !== '-') {
                $d[] = 'Reason: ' . trim((string) $it['requirement']);
            }

            return $name . (count($d) ? ' (' . implode(', ', $d) . ')' : '');
        }
    }

    /* ═══ STATUS & ALUR SURAT ═══ */
    $currStatus        = $procurementRequest->status ?? 'pending';
    $rawNo             = strtoupper(trim((string) ($procurementRequest->no ?? '')));
    $isDraftNumber     = $rawNo === '' || str_starts_with($rawNo, 'DRAFT-');
    $hasOfficialNumber = !$isDraftNumber;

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

    $statusMeta = [
        'pending'              => ['label' => 'Pending Review',        'color' => 'bg-amber-500'],
        'approved'             => ['label' => 'Pending Number',        'color' => 'bg-sky-500'],
        'ready_to_print'       => ['label' => 'Ready to Print',        'color' => 'bg-emerald-500'],
        'rejected'             => ['label' => 'Rejected',              'color' => 'bg-red-500'],
        'revision'             => ['label' => 'Needs Revision',        'color' => 'bg-orange-500'],
        'processed'            => ['label' => 'Processed (Purchased)', 'color' => 'bg-indigo-500'],
        'pending_review_final' => ['label' => 'Pending Review Final',  'color' => 'bg-indigo-500'],
        'pending_final_sign'   => ['label' => 'Pending Final Sign',    'color' => 'bg-indigo-500'],
        'final_approved'       => ['label' => 'Final Approved',        'color' => 'bg-indigo-500'],
        'received'             => ['label' => 'Received',              'color' => 'bg-purple-500'],
        'completed'            => ['label' => 'Completed',             'color' => 'bg-slate-500'],
    ];

    $meta = $statusMeta[$displayStatus] ?? [
        'label' => ucwords(str_replace('_', ' ', $displayStatus)),
        'color' => 'bg-gray-500',
    ];

    $canCreateCA  = auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']);
    $isAdmin      = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);
    $isFinalStage = in_array($currStatus, ['processed', 'final_approved', 'received', 'completed'], true);
    $isDraftDoc   = $isDraftNumber || in_array($currStatus, ['pending', 'revision'], true);
    $method       = $procurementRequest->procurement_method ?? 'po';
    $finalPr      = $procurementRequest->finalComparison;

    /* ═══ NORMALISASI DATA UNTUK TEMPLATE SURAT ═══ */
    $orderType = [
        'new_order'    => (bool) $procurementRequest->is_new_order,
        'repeat_order' => (bool) $procurementRequest->is_repeat_order,
        'goods'        => (bool) $procurementRequest->is_goods,
        'services'     => (bool) $procurementRequest->is_services,
    ];

    $orderTypeCells = [
        ['key' => 'new_order',    'label' => 'New Order',    'width' => '19%'],
        ['key' => 'repeat_order', 'label' => 'Repeat Order', 'width' => '20%'],
        ['key' => 'goods',        'label' => 'Goods',        'width' => '17%'],
        ['key' => 'services',     'label' => 'Services',     'width' => '20%'],
    ];

    $basicInfo = [
        ['label' => 'DATE',         'value' => optional($procurementRequest->date)->format('d F Y') ?? ''],
        ['label' => 'REQUEST BY',   'value' => $procurementRequest->request_by ?? ''],
        ['label' => 'DIVISION',     'value' => $procurementRequest->division ?? ''],
        ['label' => 'PREPARED BY',  'value' => $procurementRequest->prepared_by ?? ''],
        ['label' => 'DESCRIPTIONS', 'value' => $procurementRequest->description ?? ''],
    ];

    $textSections = [
        [
            'label' => 'Background',
            'hint'  => '(Why you would like to purchase?)',
            'value' => $procurementRequest->background ?? '',
        ],
        [
            'label' => 'Purpose',
            'hint'  => '(What is the effect to purchase it? What is if not purchase it?)',
            'value' => $procurementRequest->purpose ?? '',
        ],
        [
            'label' => 'Required spec',
            'hint'  => '(Detail and reason of it)',
            'value' => $procurementRequest->required_spec ?? '',
        ],
    ];

    // Normalisasi Purchase Items
    $rawItems = [];
    if ($procurementRequest->items->isNotEmpty()) {
        foreach ($procurementRequest->items as $item) {
            $itemName = trim((string) ($item->item_name ?? ''));
            if (!empty($item->unit)) {
                $itemName .= ' (' . trim($item->unit) . ')';
            }

            $specsText = trim((string) ($item->specs ?? ''));
            if ($specsText === '' && !empty($item->item_details)) {
                $specsText = trim((string) $item->item_details);
            }

            $rawItems[] = [
                'item'        => $itemName ?: '-',
                'item_name'   => $itemName ?: '-',
                'brand'       => $item->brand ?? '',
                'type'        => $item->type ?? '',
                'model'       => $item->model ?? '',
                'capacity'    => $item->capacity ?? '',
                'specs'       => $specsText,
                'requirement' => $item->item_requirement_note ?? $item->requirement ?? $item->reason ?? $item->requirement_note ?? '',
                'quantity'    => $item->quantity ?? 0,
            ];
        }
    } elseif (!empty($procurementRequest->item_name)) {
        $rawItems[] = [
            'item'        => $procurementRequest->item_name,
            'item_name'   => $procurementRequest->item_name,
            'brand'       => $procurementRequest->brand ?? '',
            'type'        => $procurementRequest->type ?? '',
            'model'       => $procurementRequest->model ?? '',
            'capacity'    => $procurementRequest->capacity ?? '',
            'specs'       => $procurementRequest->specs ?? '',
            'requirement' => $procurementRequest->item_requirement_note ?? $procurementRequest->requirement ?? '',
            'quantity'    => $procurementRequest->quantity ?? 0,
        ];
    }

    $itemCount  = count($rawItems);
    $rowCount   = max((int) ceil($itemCount / 2), 4);
    $leftItems  = array_slice($rawItems, 0, $rowCount);
    $rightItems = array_slice($rawItems, $rowCount);

    // Normalisasi Tanda Tangan Dinamis (mendukung custom_signatures & fallback 4 kolom lama)
    $resolvedSigs = method_exists($procurementRequest, 'resolvedSignatures')
        ? $procurementRequest->resolvedSignatures()
        : ($procurementRequest->custom_signatures ?? [
            ['role' => 'PIC',         'name' => $procurementRequest->pic_name ?? ''],
            ['role' => 'Ops Manager', 'name' => $procurementRequest->ops_manager_name ?? ''],
            ['role' => 'FEM Manager', 'name' => $procurementRequest->fem_manager_name ?? ''],
            ['role' => 'COO',         'name' => $procurementRequest->coo_name ?? ''],
        ]);

    $signatures = array_values(array_filter(is_array($resolvedSigs) ? $resolvedSigs : [], function ($sig) {
        return is_array($sig) && !empty(trim((string) ($sig['name'] ?? '')));
    }));

    $sigCount = count($signatures);
    $sigWidth = $sigCount > 0 ? (100 / $sigCount) : 100;
@endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-5 pb-12 pt-4 px-4">

    {{-- SESSION & VALIDATION ALERTS --}}
    @if(session('success'))
        <div class="no-print flex items-start gap-3 rounded-lg border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-900/20 px-4 py-3 text-emerald-800 dark:text-emerald-300 shadow-sm">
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
        <div class="no-print flex items-start gap-3 rounded-lg border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-red-800 dark:text-red-300 shadow-sm">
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
        <div class="no-print rounded-lg border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-red-800 dark:text-red-300 shadow-sm">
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

    {{-- HEADER & TOOLBAR AKSI (DISEMBUNYIKAN SAAT PRINT) --}}
    <div class="no-print flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div class="flex items-start gap-3">
            <a href="{{ route('procurement.index') }}" class="mt-0.5 inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 transition shrink-0">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div class="min-w-0">
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-gray-900 dark:text-white font-mono">
                        {{ $finalPr?->final_number ?? $procurementRequest->no }}
                    </h1>
                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 px-2.5 py-1 rounded-md border border-gray-200 dark:border-gray-700">
                        <span class="h-1.5 w-1.5 rounded-full {{ $meta['color'] }} {{ $currStatus === 'pending' ? 'animate-pulse' : '' }}"></span>
                        {{ $meta['label'] }}
                    </span>
                </div>
                @if($finalPr?->final_number)
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Initial PR: <span class="font-mono">{{ $procurementRequest->no }}</span></p>
                @endif
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Created on {{ $procurementRequest->created_at->format('d M Y, H:i') }} WIB</p>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('procurement.index') }}" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                Kembali
            </a>

            @if($isAdmin && in_array($currStatus, ['pending', 'approved'], true) && $isDraftNumber)
                <a href="{{ route('procurement.pdf', $procurementRequest) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i> Preview PDF (Draft)
                </a>
                <a href="{{ route('procurement.print', $procurementRequest) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print (Draft)
                </a>
            @endif

            @if($isAdmin)
                @if($currStatus === 'pending')
                    <button type="button" onclick="openActionModal('approved')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition">
                        <i data-lucide="check-circle" class="w-3.5 h-3.5"></i> Approve Format
                    </button>
                    <button type="button" onclick="openActionModal('revision')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Revision
                    </button>
                    <button type="button" onclick="openActionModal('rejected')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-rose-600 hover:bg-rose-700 text-white shadow-sm transition">
                        <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Reject
                    </button>
                @endif

                @if($canOpenComparison)
                    <a href="{{ route('procurement.comparisons.index', $procurementRequest) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm transition">
                        <i data-lucide="git-compare" class="w-3.5 h-3.5"></i> Select Vendor &amp; Comparison
                    </a>
                @endif

                @if($currStatus === 'received')
                    <button type="button" onclick="openActionModal('completed')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-700 hover:bg-slate-800 text-white shadow-sm transition">
                        <i data-lucide="badge-check" class="w-3.5 h-3.5"></i> Complete
                    </button>
                @endif

                @if(in_array($currStatus, ['pending', 'approved', 'ready_to_print', 'revision'], true) && $isDraftNumber)
                    <a href="{{ route('procurement.edit', $procurementRequest) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-700 hover:bg-blue-800 text-white transition">
                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Ubah
                    </a>
                @endif

                @if(in_array($currStatus, ['pending', 'revision'], true))
                    <button type="button" onclick="openDeleteModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-red-300 bg-white text-red-700 hover:bg-red-50 transition">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus
                    </button>
                @endif
            @endif

            {{-- Cash Advance & Liquidation only when method = 'cash_advance' --}}
            @if($canCreateCA && $method === 'cash_advance' && $isReadyToPrint)
                <a href="{{ route('cash-advances.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-purple-200 dark:border-purple-800/60 bg-purple-50 dark:bg-purple-900/20 text-purple-700 dark:text-purple-300 hover:bg-purple-100 transition">
                    <i data-lucide="banknote" class="w-3.5 h-3.5"></i> Cash Advance
                </a>
                <a href="{{ route('liquidations.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50 dark:bg-indigo-900/20 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 transition">
                    <i data-lucide="file-check-2" class="w-3.5 h-3.5"></i> Liquidation
                </a>
            @endif

            {{-- Reimbursement only when method = 'reimbursement' --}}
            @if($method === 'reimbursement' && $isReadyToPrint)
                <a href="{{ route('reimbursement.create', ['procurement_request_id' => $procurementRequest->id]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-teal-200 dark:border-teal-800/60 bg-teal-50 dark:bg-teal-900/20 text-teal-700 dark:text-teal-300 hover:bg-teal-100 transition">
                    <i data-lucide="receipt" class="w-3.5 h-3.5"></i> Reimbursement
                </a>
            @endif

            @if($hasOfficialNumber && $currStatus !== 'pending' && $currStatus !== 'revision')
                <a href="{{ $isFinalStage ? route('procurement.print.final', $procurementRequest) : route('procurement.print', $procurementRequest) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-200 hover:bg-emerald-100 transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
                </a>
                <a href="{{ $isFinalStage ? route('procurement.pdf.final', $procurementRequest) : route('procurement.pdf', $procurementRequest) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh PDF
                </a>
            @endif
        </div>
    </div>

    {{-- BANNER RELASI PR 2 (JIKA SUDAH ADA) --}}
    @if($finalPr)
        <div class="no-print flex flex-wrap items-center justify-between gap-3 rounded-lg border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50/70 dark:bg-indigo-900/20 px-4 py-3 text-xs">
            <div class="text-indigo-900 dark:text-indigo-200">
                <span class="font-semibold">PR 2 Terhubung:</span>
                <span class="font-mono ml-1">{{ $finalPr->final_number }}</span>
                <span class="ml-2 text-indigo-700 dark:text-indigo-300">({{ strtoupper($finalPr->status ?? 'draft') }})</span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('procurement.comparisons.index', $procurementRequest) }}" class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white font-medium transition">
                    Buka Comparison
                </a>
                <a href="{{ route('procurement.print.final', $procurementRequest) }}" target="_blank" class="px-2.5 py-1 rounded border border-indigo-300 bg-white text-indigo-800 hover:bg-indigo-50 font-medium transition">
                    Print PR 2
                </a>
            </div>
        </div>
    @endif

    {{-- FORM EDIT NOMOR PR (AKTIF SAAT PENDING ATAU APPROVED/PENDING NUMBER) --}}
    @if($isAdmin && in_array($currStatus, ['pending', 'approved'], true) && $isDraftNumber)
        <div class="no-print p-4 bg-sky-50 dark:bg-sky-900/20 border border-sky-200 dark:border-sky-800/60 rounded-lg">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-semibold text-sky-900 dark:text-sky-200">Input Official PR Number</h3>
                @if($currStatus === 'approved')
                    <span class="text-[11px] font-medium px-2 py-0.5 rounded bg-sky-100 text-sky-800 dark:bg-sky-900/60 dark:text-sky-300">
                        Format Approved — Isi nomor surat untuk siap print
                    </span>
                @endif
            </div>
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
                <div class="flex items-center w-full sm:max-w-md rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden focus-within:ring-2 focus-within:ring-sky-500">
                    <input type="text" name="no_prefix" value="{{ old('no_prefix', $prefix) }}" required placeholder="e.g. 15" class="w-20 text-center border-none text-sm px-3 py-2 font-mono focus:ring-0 focus:outline-none">
                    <span class="text-sm font-mono text-gray-500 bg-gray-50 dark:bg-gray-800 px-3 py-2 border-l border-gray-200 dark:border-gray-700 w-full">/PR/{{ $suffix }}</span>
                </div>
                <input type="hidden" name="no_suffix" value="{{ $suffix }}">
                <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium rounded-md transition shadow-sm whitespace-nowrap">Save Number</button>
            </form>
            <p class="text-xs text-sky-700 dark:text-sky-400 mt-1.5">Enter the sequence number only (e.g. 15). Once saved and approved, the PR becomes Ready to Print and button Ubah will lock.</p>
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
        <div class="no-print rounded-lg {{ $alertStyle }} border px-4 py-3">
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

    {{-- ═══════════════════════════════════════════════════════════════
         AREA DOKUMEN SURAT PROCUREMENT REQUEST (LANGSUNG TAMPIL)
    ═══════════════════════════════════════════════════════════════ --}}
    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white p-6 shadow-sm document-card">
        <div class="pr-doc-sheet mx-auto relative" style="min-width: 720px; max-width: 794px;">

            {{-- WATERMARK DRAFT JIKA BELUM FINAL / PENDING --}}
            @if($isDraftDoc)
                <div class="pr-watermark">DRAFT</div>
            @endif

            <table class="pr-main-table">
                {{-- HEADER --}}
                <tr>
                    <td colspan="5" class="pr-title-cell">
                        <span class="pr-bold-underline-title">Procurement Request Form</span>
                    </td>
                </tr>
                <tr>
                    <td colspan="5" class="pr-no-cell">
                        <strong>No.</strong>
                        &nbsp;&nbsp;&nbsp;&nbsp;
                        <strong>{{ $procurementRequest->no }}</strong>
                    </td>
                </tr>

                {{-- BASIC INFORMATION --}}
                @foreach($basicInfo as $row)
                    <tr>
                        <td class="pr-label-col">{{ $row['label'] }}</td>
                        <td colspan="4">{{ $row['value'] }}</td>
                    </tr>
                @endforeach

                {{-- ORDER TYPE --}}
                <tr>
                    <td class="pr-label-col">ORDER TYPE</td>
                    @foreach($orderTypeCells as $cell)
                        <td style="width: {{ $cell['width'] }};">
                            <span class="pr-chk">{!! pr_form_checkbox($orderType[$cell['key']] ?? false) !!}</span>
                            {{ $cell['label'] }}
                        </td>
                    @endforeach
                </tr>

                {{-- TEXT SECTIONS --}}
                @foreach($textSections as $section)
                    <tr>
                        <td class="pr-section-label">{{ $section['label'] }}</td>
                        <td colspan="4" class="pr-section-hint">{{ $section['hint'] }}</td>
                    </tr>
                    <tr>
                        @if($section['label'] === 'Required spec' && $itemCount > 1)
                            <td colspan="5" style="padding: 0; border: 1px solid #000;">
                                <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                                    <colgroup>
                                        <col style="width: 5%;">
                                        <col style="width: 45%;">
                                        <col style="width: 5%;">
                                        <col style="width: 45%;">
                                    </colgroup>
                                    <tr>
                                        <th style="text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                        <th style="text-align: left; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail &amp; Reason</th>
                                        <th style="text-align: center; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px; font-weight: normal; font-size: 10px;">No</th>
                                        <th style="text-align: left; border-bottom: 1px solid #000; padding: 4px 6px; font-weight: normal; font-size: 10px;">Detail &amp; Reason</th>
                                    </tr>
                                    @for($i = 0; $i < $rowCount; $i++)
                                        @php
                                            $left         = $leftItems[$i] ?? null;
                                            $right        = $rightItems[$i] ?? null;
                                            $leftDetails  = pr_form_detail_text($left);
                                            $rightDetails = pr_form_detail_text($right);
                                            $rowBorder    = $i < $rowCount - 1 ? 'border-bottom: 1px solid #000;' : '';
                                        @endphp
                                        <tr>
                                            <td style="text-align: center; vertical-align: top; border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 2px; font-size: 10px;">{{ $left ? $i + 1 : '' }}</td>
                                            <td style="border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 6px; font-size: 10px; line-height: 1.25; vertical-align: top;">{{ $leftDetails }}</td>
                                            <td style="text-align: center; vertical-align: top; border-right: 1px solid #000; {{ $rowBorder }} padding: 4px 2px; font-size: 10px;">{{ $right ? $i + $rowCount + 1 : '' }}</td>
                                            <td style="{{ $rowBorder }} padding: 4px 6px; font-size: 10px; line-height: 1.25; vertical-align: top;">{{ $rightDetails }}</td>
                                        </tr>
                                    @endfor
                                </table>
                            </td>
                        @else
                            <td colspan="5" class="pr-section-body">{!! pr_form_nl2p($section['value']) !!}</td>
                        @endif
                    </tr>
                @endforeach

                {{-- ─── PURCHASE ITEMS (HANYA NAMA DAN QTY) ─── --}}
                <tr>
                    <td colspan="5" style="padding: 0; border: 1px solid #000;">
                        <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
                            <colgroup>
                                <col style="width: 5%;">
                                <col style="width: 35%;">
                                <col style="width: 10%;">
                                <col style="width: 5%;">
                                <col style="width: 35%;">
                                <col style="width: 10%;">
                            </colgroup>
                            <tr>
                                <td colspan="6" style="text-align: center; font-style: italic; font-size: 9px; border: none; border-bottom: 1px solid #000; padding: 3px 6px;">
                                    (Is it match to our requirement?)
                                </td>
                            </tr>
                            <tr>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 2px;">No.</th>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-right: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 6px;">Request purchase item</th>
                                <th style="text-align: center; font-weight: normal; font-size: 10px; border: none; border-bottom: 1px solid #000; padding: 4px 2px;">Quantity</th>
                            </tr>
                            @for($i = 0; $i < $rowCount; $i++)
                                @php
                                    $left         = $leftItems[$i] ?? null;
                                    $right        = $rightItems[$i] ?? null;
                                    $isLastRow    = ($i === $rowCount - 1);
                                    $bottomBorder = $isLastRow ? 'border-bottom: none;' : 'border-bottom: 1px solid #000;';
                                    $leftText     = $left ? ($left['item'] ?? $left['item_name'] ?? '') : '';
                                    $rightText    = $right ? ($right['item'] ?? $right['item_name'] ?? '') : '';
                                @endphp
                                <tr>
                                    <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                        {{ $left ? $i + 1 : '' }}
                                    </td>
                                    <td class="pr-item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                        {{ $leftText }}
                                    </td>
                                    <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                        {{ $left !== null ? (int) ($left['quantity'] ?? 0) : '' }}
                                    </td>
                                    <td class="pr-qty" style="border: none; border-right: 1px solid #000; padding: 4px 2px; {{ $bottomBorder }}">
                                        {{ $right ? $i + $rowCount + 1 : '' }}
                                    </td>
                                    <td class="pr-item-cell" style="border: none; border-right: 1px solid #000; {{ $bottomBorder }}">
                                        {{ $rightText }}
                                    </td>
                                    <td class="pr-qty" style="border: none; padding: 4px 2px; {{ $bottomBorder }}">
                                        {{ $right !== null ? (int) ($right['quantity'] ?? 0) : '' }}
                                    </td>
                                </tr>
                            @endfor
                        </table>
                    </td>
                </tr>

                {{-- TARGET PURCHASE --}}
                <tr>
                    <td class="pr-section-label">Target to purchase</td>
                    <td colspan="4" class="pr-section-hint">(Consider the install schedule)</td>
                </tr>
                <tr>
                    <td colspan="5" class="pr-target-body">{!! pr_form_nl2p($procurementRequest->target_purchase ?? '') !!}</td>
                </tr>
            </table>

            {{-- ═══ SIGNATURES (DINAMIS) ═══ --}}
            @if($sigCount > 0)
            <table class="pr-sign-table" style="table-layout: fixed; width: 100%;">
                <tr>
                    @foreach ($signatures as $sign)
                        <td style="width: {{ $sigWidth }}%; padding: 0 6px;">
                            <div class="pr-sig-box">
                                <div class="pr-sig-space">
                                    <div>{{ $sign['name'] }}</div>
                                </div>
                                <div class="pr-sig-label">{{ $sign['role'] }}</div>
                            </div>
                        </td>
                    @endforeach
                </tr>
            </table>
            @endif
        </div>
    </div>

    {{-- CATATAN TAMBAHAN (VENDOR SUGGESTION & LAMPIRAN FOTO ITEM JIKA ADA) --}}
    @if($procurementRequest->vendor_suggestion || $procurementRequest->items->whereNotNull('picture')->isNotEmpty())
        <div class="no-print rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 shadow-sm space-y-3">
            @if($procurementRequest->vendor_suggestion)
                <div class="p-3 rounded-lg bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800/60">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-blue-800 dark:text-blue-300 mb-1">
                        <i data-lucide="lightbulb" class="w-3.5 h-3.5"></i> Vendor Suggestion / User Reference
                    </span>
                    <p class="text-xs text-blue-900 dark:text-blue-100 whitespace-pre-line">{{ $procurementRequest->vendor_suggestion }}</p>
                </div>
            @endif

            @if($procurementRequest->items->whereNotNull('picture')->isNotEmpty())
                <div>
                    <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-2">Item Reference Pictures</p>
                    <div class="flex flex-wrap gap-3">
                        @foreach($procurementRequest->items->whereNotNull('picture') as $item)
                            <a href="{{ Storage::disk('r2')->url($item->picture) }}" target="_blank" rel="noopener" class="group block text-center">
                                <img src="{{ Storage::disk('r2')->url($item->picture) }}" alt="{{ $item->item_name }}" class="h-16 w-16 object-cover rounded-lg border border-gray-200 dark:border-gray-700 group-hover:opacity-90">
                                <span class="block text-[10px] text-gray-500 mt-1 max-w-[64px] truncate">{{ $item->item_name }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

{{-- STYLING KHUSUS FORMAT SURAT PR & MODE PRINT --}}
<style>
    .pr-doc-sheet {
        font-family: Calibri, Arial, Helvetica, sans-serif;
        font-size: 11px;
        color: #000;
        background: #fff;
        position: relative;
    }
    .pr-watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-38deg);
        font-size: 120px;
        font-weight: 900;
        color: rgba(200, 200, 200, 0.32);
        z-index: 10;
        text-align: center;
        white-space: nowrap;
        pointer-events: none;
        font-family: sans-serif;
        letter-spacing: 6px;
    }
    .pr-doc-sheet table { width: 100%; border-collapse: collapse; }
    .pr-main-table { table-layout: fixed; border: 1.5px solid #000; }
    .pr-main-table td,
    .pr-main-table th {
        border: 1px solid #000;
        padding: 4px 6px;
        vertical-align: middle;
        word-wrap: break-word;
        color: #000;
    }
    .pr-title-cell { text-align: center; padding: 6px 0 4px 0 !important; }
    .pr-bold-underline-title {
        font-size: 22px;
        font-weight: bold;
        display: inline-block;
        border-bottom: 2px solid #000;
        padding-bottom: 1px;
        line-height: 1.1;
    }
    .pr-no-cell { text-align: center; padding: 4px 0 !important; font-size: 11px; }
    .pr-label-col { width: 24%; font-weight: bold; font-size: 10px; }
    .pr-section-label { font-weight: normal; width: 24%; font-size: 10px; }
    .pr-section-hint { text-align: center; font-style: italic; font-size: 9px; }
    .pr-section-body {
        height: 72px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .pr-item-cell {
        vertical-align: middle !important;
        padding: 4px 6px !important;
        font-size: 10px;
        line-height: 1.3;
        height: 22px;
    }
    .pr-target-body {
        height: 48px;
        vertical-align: top !important;
        padding: 6px !important;
        font-size: 10px;
        line-height: 1.25;
    }
    .pr-qty { text-align: center; vertical-align: middle !important; font-size: 10.5px; }
    .pr-chk { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; margin-right: 2px; }
    .pr-sign-table { width: 100%; margin-top: 12px; border-collapse: collapse; border: none !important; page-break-inside: avoid; }
    .pr-sign-table td { border: none !important; vertical-align: top; padding: 0; }
    .pr-sig-box { border: 1px solid #000; background-color: #fff; }
    .pr-sig-space { height: 54px; text-align: center; vertical-align: top; font-size: 9.5px; padding-top: 5px; }
    .pr-sig-label { border-top: 1px solid #000; text-align: center; font-size: 9.5px; padding: 4px 0; background-color: #fff; }

    @media print {
        body { background: #fff !important; }
        header, nav, aside, footer, .no-print { display: none !important; }
        .document-card {
            overflow: visible !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            background: #fff !important;
        }
        .pr-doc-sheet {
            min-width: 0 !important;
            max-width: none !important;
            width: 100% !important;
        }
    }
</style>

{{-- STATUS ACTION MODAL (Approve Format / Complete / Revision / Reject) --}}
<div id="actionModal" class="no-print fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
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
<div id="deleteModal" class="no-print fixed inset-0 z-50 hidden" role="dialog" aria-modal="true">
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

@push('scripts')
<script>
(function () {
    'use strict';

    const MODAL_CONFIG = {
        approved: {
            title: 'Approve PR Format',
            subtitle: 'Approve format PR ini? Setelah di-approve, isi nomor surat untuk menjadikannya Ready to Print.',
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

    const modal       = document.getElementById('actionModal');
    const titleEl     = document.getElementById('modalTitle');
    const subtitleEl  = document.getElementById('modalSubtitle');
    const statusInput = document.getElementById('modalStatusInput');
    const submitBtn   = document.getElementById('modalSubmitBtn');
    const notesGroup  = document.getElementById('modalNotesGroup');
    const notesLabel  = document.getElementById('modalNotesLabel');
    const notesInput  = document.getElementById('review_notes');
    const iconWrap    = document.getElementById('modalIconWrap');
    const deleteModal = document.getElementById('deleteModal');

    function syncBodyScroll() {
        const anyOpen = [modal, deleteModal].some(el => el && !el.classList.contains('hidden'));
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
        modal?.classList.add('hidden');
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

    window.openActionModal = openActionModal;
    window.closeActionModal = closeActionModal;
    window.openDeleteModal = openDeleteModal;
    window.closeDeleteModal = closeDeleteModal;

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeActionModal();
            closeDeleteModal();
        }
    });
})();
</script>
@endpush
@endsection