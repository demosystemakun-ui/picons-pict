@extends('layouts.app')

@section('title', 'Edit Procurement Request')
@section('page-title', 'Edit Procurement Request')

@php
    $userList   = collect($users ?? []);
    $signerList = collect($signers ?? []);

    $activeOrderType = 'goods';
    if ($procurementRequest->is_new_order) $activeOrderType = 'new_order';
    elseif ($procurementRequest->is_repeat_order) $activeOrderType = 'repeat_order';
    elseif ($procurementRequest->is_services) $activeOrderType = 'services';

    $initialRequestBy = old('request_by', $procurementRequest->request_by);
    $initialRequesterUserId = old(
        'requester_user_id',
        $procurementRequest->user_id
            ?? optional($userList->first(fn ($u) => mb_strtolower(trim($u->name)) === mb_strtolower(trim((string) $initialRequestBy))))->id
            ?? ''
    );

    // Helper pencari nama default dari Master Signers berdasarkan jabatan
    $findDefaultSigner = function (array $keywords) use ($signerList): string {
        $matched = $signerList->first(function ($signer) use ($keywords) {
            $pos = mb_strtolower(trim((string) ($signer->position ?? $signer->title ?? $signer->role ?? '')));
            if ($pos === '') {
                return false;
            }
            foreach ($keywords as $kw) {
                if (str_contains($pos, mb_strtolower($kw))) {
                    return true;
                }
            }
            return false;
        });

        return $matched ? trim((string) ($matched->name ?? '')) : '';
    };

    $defaultRoleNames = [
        'HRGA'         => $findDefaultSigner(['hrga', 'hr & ga', 'hrd', 'general affair', 'ga']),
        'PIC'          => $initialRequestBy,
        'Ops Manager'  => $findDefaultSigner(['manager operational', 'operational manager', 'ops manager', 'ops. mgr', 'ops mgr']),
        'FEM Manager'  => $findDefaultSigner(['fem. mgr', 'fem mgr', 'fem manager', 'fem']),
        'COO'          => $findDefaultSigner(['coo', 'chief operating officer']),
        'Accounting'   => $findDefaultSigner(['accounting', 'finance', 'akuntansi']),
        'CFO'          => $findDefaultSigner(['cfo', 'chief financial officer']),
        'CEO'          => $findDefaultSigner(['ceo', 'director', 'direktur']),
    ];

    $availableSignatureRoles = array_keys($defaultRoleNames);

    $initialSignatureRows = [];
    if (is_array(old('custom_signatures'))) {
        foreach (old('custom_signatures') as $row) {
            $role = trim((string) ($row['role'] ?? ''));
            if ($role !== '') {
                $initialSignatureRows[] = [
                    'role' => $role,
                    'name' => trim((string) ($row['name'] ?? '')),
                ];
            }
        }
    } elseif (method_exists($procurementRequest, 'resolvedSignatures') && !empty($procurementRequest->resolvedSignatures())) {
        foreach ($procurementRequest->resolvedSignatures() as $row) {
            $role = trim((string) ($row['role'] ?? ''));
            if ($role !== '') {
                $initialSignatureRows[] = [
                    'role' => $role,
                    'name' => trim((string) ($row['name'] ?? '')),
                ];
            }
        }
    } else {
        $legacyRows = [
            ['role' => 'PIC',         'name' => trim((string) ($procurementRequest->pic_name ?? ''))],
            ['role' => 'Ops Manager', 'name' => trim((string) ($procurementRequest->ops_manager_name ?? ''))],
            ['role' => 'FEM Manager', 'name' => trim((string) ($procurementRequest->fem_manager_name ?? ''))],
            ['role' => 'COO',         'name' => trim((string) ($procurementRequest->coo_name ?? ''))],
        ];
        foreach ($legacyRows as $row) {
            if ($row['name'] !== '') {
                $initialSignatureRows[] = $row;
            }
        }
    }

    $initialSignatureJson = old('custom_signatures_json', json_encode($initialSignatureRows, JSON_UNESCAPED_UNICODE));

    // Parse Required Spec lama (bisa multi-baris "Label: Nilai" atau teks bebas) ke repeater rows
    $presetSpecLabels = [
        'Brand / Merek',
        'Tipe / Model',
        'Ukuran / Dimensi',
        'Kapasitas',
        'Daya / Tegangan',
        'Material',
        'Warna',
        'Garansi',
        'Standar / Sertifikasi',
    ];

    $rawRequiredSpec = (string) old('required_spec', $procurementRequest->required_spec ?? '');
    $initialSpecRows = [];

    if (is_array(old('required_spec_rows'))) {
        foreach (old('required_spec_rows') as $row) {
            $lbl = trim((string) ($row['label'] ?? ''));
            $customLbl = trim((string) ($row['custom_label'] ?? ''));
            $val = trim((string) ($row['value'] ?? ''));
            if ($lbl !== '' || $customLbl !== '' || $val !== '') {
                $initialSpecRows[] = [
                    'label'        => $lbl,
                    'custom_label' => $customLbl,
                    'value'        => $val,
                ];
            }
        }
    } elseif (trim($rawRequiredSpec) !== '') {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawRequiredSpec)) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (preg_match('/^([^:]{2,40}):\s*(.+)$/', $line, $m)) {
                $lbl = trim($m[1]);
                $val = trim($m[2]);
                if (in_array($lbl, $presetSpecLabels, true)) {
                    $initialSpecRows[] = ['label' => $lbl, 'custom_label' => '', 'value' => $val];
                } else {
                    $initialSpecRows[] = ['label' => '__custom__', 'custom_label' => $lbl, 'value' => $val];
                }
            } else {
                $initialSpecRows[] = ['label' => '__custom__', 'custom_label' => 'Catatan', 'value' => $line];
            }
        }
    }

    if (empty($initialSpecRows)) {
        $initialSpecRows[] = ['label' => '', 'custom_label' => '', 'value' => ''];
    }

    /* ═══════════════════════════════════════════════════════════════════════
     * DAILY INVENTORY RECAP (default ikut departemen pemohon, admin bisa override)
     * ═══════════════════════════════════════════════════════════════════════ */
    $isAdmin = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']) ?? false;

    $procurementRequest->loadMissing('items', 'finalComparison');

    $isConsumablePr = (bool) (
        !empty($procurementRequest->is_consumable)
        || !empty($procurementRequest->consumable_request_id)
        || (($procurementRequest->source ?? '') === 'consumable')
        || $procurementRequest->items->contains(fn ($it) => !empty($it->consumable_request_item_id))
        || str_contains(strtoupper((string) ($procurementRequest->no ?? '')), 'CONS')
        || str_contains(strtoupper((string) ($procurementRequest->description ?? '')), 'CONSUMABLE')
        || in_array(strtolower(trim((string) ($procurementRequest->procurement_method ?? ''))), ['consumable', 'consumables'], true)
    );

    $dailyTypeMap = [
        'office'   => 'Office',
        'exim'     => 'Exim',
        'domestic' => 'Domestic',
    ];

    $reqDivision = strtolower(trim((string) (
        $procurementRequest->division
        ?: ($procurementRequest->department->name ?? '')
    )));

    $defaultDailyType = 'office';
    if (str_contains($reqDivision, 'exim')) {
        $defaultDailyType = 'exim';
    } elseif (str_contains($reqDivision, 'domestic')) {
        $defaultDailyType = 'domestic';
    }

    $selectedDailyType = old(
        'daily_type',
        $procurementRequest->finalComparison?->daily_type
            ?? ($procurementRequest->daily_type ?? $defaultDailyType)
    );
    if (!in_array($selectedDailyType, array_keys($dailyTypeMap), true)) {
        $selectedDailyType = $defaultDailyType;
    }
@endphp

@section('content')
<div class="max-w-5xl mx-auto pb-24">

    {{-- PAGE HEADER --}}
    <div class="flex items-start justify-between gap-4 mb-5">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-lg font-semibold text-gray-900 dark:text-white">
                    Edit Procurement Request
                </h1>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-400 font-mono">
                    {{ $procurementRequest->no }}
                </span>
            </div>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Review and update the details of your procurement request.
            </p>
        </div>
    </div>

    {{-- ALERT CATATAN REVISI --}}
    @if($procurementRequest->status === 'revision')
        <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border-l-4 border-amber-500 p-4 rounded-r-xl shadow-sm">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-amber-500" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                    </svg>
                </div>
                <div class="ml-3 w-full">
                    <h3 class="text-sm font-bold text-amber-800 dark:text-amber-300">Revisi Diperlukan</h3>
                    <div class="mt-2 text-sm text-amber-700 dark:text-amber-400 bg-white dark:bg-gray-800 p-3 rounded border border-amber-200 dark:border-amber-700/50">
                        <strong>Catatan dari Admin:</strong><br>
                        {!! nl2br(e($procurementRequest->review_notes)) !!}
                    </div>
                    <p class="mt-2 text-xs text-amber-600 dark:text-amber-500">
                        *Silakan perbaiki form di bawah ini sesuai catatan. Setelah disimpan, status akan otomatis kembali ke Pending Review.
                    </p>
                </div>
            </div>
        </div>
    @endif

    {{-- ERROR ALERT --}}
    @if ($errors->any())
        <div class="mb-4 rounded-md border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-3.5 py-2.5">
            <div class="flex items-start gap-2.5">
                <svg class="h-4 w-4 flex-shrink-0 text-red-500 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/>
                </svg>
                <div class="text-xs">
                    <p class="font-semibold text-red-800 dark:text-red-300">{{ $errors->count() }} validation {{ $errors->count() === 1 ? 'error' : 'errors' }}</p>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 text-red-700 dark:text-red-300/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form id="procurementEditForm" method="POST" action="{{ route('procurement.update', $procurementRequest->id) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- =========================================================
             SECTION 1 — GENERAL INFORMATION
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    General Information
                </h2>
            </div>

            <div class="p-5 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                    <div class="sm:col-span-7">
                        <label for="no" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Reference No.
                            @if(auth()->user()->hasAnyRole(['Super Admin', 'Admin']))
                                <span class="text-red-500">*</span>
                            @endif
                        </label>

                        @if(auth()->user()->hasAnyRole(['Super Admin', 'Admin']))
                            <input type="text" id="no" name="no"
                                   value="{{ old('no', $procurementRequest->no) }}" required
                                   class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                        @else
                            <input type="text" value="{{ $procurementRequest->no }}" disabled
                                   class="w-full h-9 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-sm px-3 cursor-not-allowed">
                            <p class="mt-1 text-[11px] text-gray-500">Nomor PR tidak dapat diubah.</p>
                        @endif
                    </div>
                    <div class="sm:col-span-5">
                        <label for="date" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Date <span class="text-red-500">*</span>
                        </label>
                        <input type="date" id="date" name="date"
                               value="{{ old('date', $procurementRequest->date->format('Y-m-d')) }}" required
                               class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                    <div class="sm:col-span-4 relative" id="requesterSearchWrapper">
                        <label for="request_by_search" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Request By <span class="text-red-500">*</span>
                        </label>
                        <input type="hidden" id="requester_user_id" name="requester_user_id" value="{{ $initialRequesterUserId }}">
                        <input type="hidden" id="request_by" name="request_by" value="{{ $initialRequestBy }}">

                        <div class="relative">
                            <input type="text" id="request_by_search"
                                   value="{{ $initialRequestBy }}"
                                   placeholder="Cari nama user..."
                                   autocomplete="off" required
                                   class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 pr-7 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                            <button type="button" id="request_by_clear" title="Clear"
                                    class="hidden absolute inset-y-0 right-2 flex items-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xs">
                                &times;
                            </button>
                        </div>

                        <div id="request_by_dropdown"
                             class="hidden absolute z-30 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                            @foreach($userList as $u)
                                <button type="button"
                                        class="requester-option w-full px-3 py-2 text-left text-xs hover:bg-primary-50 dark:hover:bg-gray-700 flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700/60 last:border-b-0"
                                        data-id="{{ $u->id }}"
                                        data-name="{{ $u->name }}"
                                        data-dept-id="{{ $u->department_id ?? '' }}"
                                        data-search="{{ mb_strtolower($u->name . ' ' . ($u->department->name ?? '') . ' ' . ($u->email ?? '')) }}">
                                    <span class="font-medium text-gray-900 dark:text-gray-100 truncate">{{ $u->name }}</span>
                                    @if(!empty($u->department?->name))
                                        <span class="text-[10px] text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-700 px-1.5 py-0.5 rounded flex-shrink-0">
                                            {{ $u->department->name }}
                                        </span>
                                    @endif
                                </button>
                            @endforeach
                            <div id="request_by_empty" class="hidden px-3 py-2 text-[11px] text-gray-500 dark:text-gray-400">
                                User tidak ditemukan. Nama yang diketik tetap dipakai.
                            </div>
                        </div>
                        <p class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">
                            History otomatis masuk ke akun user terpilih.
                        </p>
                    </div>

                    <div class="sm:col-span-4">
                        <label for="department_id" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Division / Department <span class="text-red-500">*</span>
                        </label>
                        <select name="department_id" id="department_id" required
                                class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none @error('department_id') border-red-500 @enderror">
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id', $procurementRequest->department_id) == $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }} ({{ $dept->code ?? '-' }})
                                </option>
                            @endforeach
                        </select>
                        @error('department_id')
                            <p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-4">
                        <label for="prepared_by" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Prepared By <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="prepared_by" name="prepared_by"
                               value="{{ old('prepared_by', $procurementRequest->prepared_by) }}" required
                               class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Description <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="description" name="description"
                           value="{{ old('description', $procurementRequest->description) }}" required
                           placeholder="A short summary of this procurement request"
                           class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1">
                    <div>
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Order Type <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ([
                                'new_order'    => 'New Order',
                                'repeat_order' => 'Repeat Order',
                                'goods'        => 'Goods',
                                'services'     => 'Services',
                            ] as $value => $text)
                                <label class="flex cursor-pointer items-center justify-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 transition hover:border-primary-400 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-700 dark:has-[:checked]:bg-primary-900/30 dark:has-[:checked]:text-primary-300">
                                    <input type="radio" name="order_type" value="{{ $value }}"
                                           {{ old('order_type', $activeOrderType) === $value ? 'checked' : '' }}
                                           class="sr-only">
                                    {{ $text }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Procurement Method <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-1 gap-2">
                            @foreach ([
                                'po'            => 'Purchase Order (PO)',
                                'cash_advance'  => 'Cash Advance',
                                'reimbursement' => 'Reimbursement',
                            ] as $value => $text)
                                <label class="flex cursor-pointer items-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 transition hover:border-primary-400 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-700 dark:has-[:checked]:bg-primary-900/30 dark:has-[:checked]:text-primary-300">
                                    <input type="radio" name="procurement_method" value="{{ $value }}"
                                           {{ old('procurement_method', $procurementRequest->procurement_method) === $value ? 'checked' : '' }}
                                           class="sr-only">
                                    {{ $text }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 2 — JUSTIFICATION
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Justification
                </h2>
            </div>

            <div class="p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="background" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Background</label>
                        <textarea id="background" name="background" rows="3" placeholder="Why do you want to purchase this?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('background', $procurementRequest->background) }}</textarea>
                    </div>
                    <div>
                        <label for="purpose" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Purpose</label>
                        <textarea id="purpose" name="purpose" rows="3" placeholder="What is the impact? What happens if not purchased?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('purpose', $procurementRequest->purpose) }}</textarea>
                    </div>
                </div>

                {{-- Required Spec (Repeater Label + Nilai) --}}
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">
                            Required Spec <span class="text-gray-400 font-normal">(opsional)</span>
                        </label>
                        <button type="button" id="addSpecRowBtn"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400">
                            + Tambah Baris
                        </button>
                    </div>

                    <input type="hidden" id="required_spec" name="required_spec" value="{{ old('required_spec', $procurementRequest->required_spec) }}">

                    <div id="requiredSpecContainer" class="space-y-2.5"></div>

                    <p class="mt-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                        Pilih label lalu isi nilainya. Label yang sudah dipakai otomatis hilang dari pilihan. Pilih &ldquo;Lainnya&rdquo; untuk menulis label sendiri.
                    </p>
                </div>

                <div>
                    <label for="vendor_suggestion" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Usulan Vendor / Link Referensi (Opsional)</label>
                    <textarea id="vendor_suggestion" name="vendor_suggestion" rows="3" placeholder="Example: PT XYZ Indonesia, Monotaro, Link Shopee, etc."
                              class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-y focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('vendor_suggestion', $procurementRequest->vendor_suggestion) }}</textarea>
                </div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 3 — ITEM REQUEST
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Item Request
                </h2>
            </div>

            <div class="p-5 space-y-4">
                <div id="manualItemContainer" class="space-y-3">
                    @foreach($procurementRequest->items as $index => $item)
                        <div class="item-row grid grid-cols-12 gap-3 items-end p-3 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30">
                            <input type="hidden" name="items[{{ $index }}][brand]" value="{{ $item->brand }}">
                            <input type="hidden" name="items[{{ $index }}][type]" value="{{ $item->type }}">
                            <input type="hidden" name="items[{{ $index }}][model]" value="{{ $item->model }}">
                            <input type="hidden" name="items[{{ $index }}][capacity]" value="{{ $item->capacity }}">
                            <input type="hidden" name="items[{{ $index }}][specs]" value="{{ $item->specs }}">
                            <input type="hidden" name="items[{{ $index }}][consumable_request_item_id]" value="{{ $item->consumable_request_item_id }}">
                            <input type="hidden" name="items[{{ $index }}][department_id]" value="{{ $item->department_id }}">
                            <input type="hidden" name="items[{{ $index }}][existing_picture]" value="{{ $item->picture }}">

                            <div class="col-span-12 sm:col-span-4">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Requested Item <span class="text-red-500">*</span></label>
                                <input type="text" name="items[{{ $index }}][item_name]" value="{{ old('items.'.$index.'.item_name', $item->item_name) }}" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-12 sm:col-span-3">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Match Requirement?</label>
                                <input type="text" name="items[{{ $index }}][item_requirement_note]" value="{{ old('items.'.$index.'.item_requirement_note', $item->item_requirement_note) }}" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Qty <span class="text-red-500">*</span></label>
                                <input type="number" min="0.01" step="any" name="items[{{ $index }}][quantity]" value="{{ old('items.'.$index.'.quantity', $item->quantity) }}" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Unit</label>
                                <input type="text" name="items[{{ $index }}][unit]" value="{{ old('items.'.$index.'.unit', $item->unit) }}" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-3">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Replace Image (Opt)</label>
                                <input type="file" name="items[{{ $index }}][picture]" accept="image/*" class="w-full h-9 text-xs text-gray-500 file:mr-2 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-gray-700 dark:file:text-gray-300">
                                @if($item->picture)
                                    <p class="text-[10px] text-gray-500 mt-1">Current: <a href="{{ Storage::url($item->picture) }}" target="_blank" class="text-blue-500 underline">View</a></p>
                                @endif
                            </div>
                            <div class="col-span-12 flex justify-end mt-2 sm:mt-0">
                                @if($loop->index > 0)
                                    <button type="button" onclick="this.closest('.item-row').remove()" class="text-xs text-rose-500 hover:text-rose-700 font-medium flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        Hapus Item
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pt-2">
                    <button type="button" onclick="addManualItem()" class="inline-flex items-center gap-1.5 text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add Another Item
                    </button>
                </div>

                <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                    <label for="target_purchase" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Target to Purchase
                    </label>
                    <textarea id="target_purchase" name="target_purchase" rows="2" placeholder="Consider the installation schedule"
                              class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('target_purchase', $procurementRequest->target_purchase) }}</textarea>
                </div>

                {{-- ═══════════════════════════════════════════════════════════════════
                     DAILY INVENTORY RECAP — Pilihan Admin untuk PR Consumable
                     ═══════════════════════════════════════════════════════════════════ --}}
                @if($isAdmin && $isConsumablePr)
                    <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                        <label for="daily_type" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Lampirkan Daily Inventory Recap dari
                        </label>
                        <select name="daily_type" id="daily_type"
                                class="w-full sm:w-72 h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                            @foreach($dailyTypeMap as $key => $label)
                                <option value="{{ $key }}" {{ $selectedDailyType === $key ? 'selected' : '' }}>
                                    {{ $label }} @if($key === $defaultDailyType) (Default Dept: {{ $procurementRequest->division ?? '-' }}) @endif
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                            Default mengikuti departemen pemohon: <strong>{{ $procurementRequest->division ?? '-' }}</strong>. Admin dapat mengganti sumber daily sebelum print Final PR.
                        </p>
                    </div>
                @endif
            </div>
        </section>

        {{-- =========================================================
             SECTION 4 — CUSTOM SIGNERS (PILIH SIAPA SAJA YANG IKUT TTD)
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Custom Signers (Opsional)
                    </h2>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                        Pilih jabatan yang ikut tanda tangan pada PR ini. Kosongkan jika ingin memakai alur default.
                    </p>
                </div>
                <button type="button" id="addSignerRowBtn"
                        class="inline-flex items-center gap-1 rounded-md border border-gray-300 dark:border-gray-600 px-2.5 py-1 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                    + Tambah Signer
                </button>
            </div>

            <div class="p-5 space-y-3">
                <input type="hidden" name="custom_signatures_json" id="custom_signatures_json" value="{{ $initialSignatureJson }}">
                <div id="customSignaturesContainer" class="space-y-2.5"></div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 5 — ATTACHMENTS
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Attachments
                </h2>
            </div>

            <div class="p-5 space-y-4">
                <div>
                    <label for="attachments" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Upload Additional Attachments
                    </label>
                    <input type="file" id="attachments" name="attachments[]" multiple
                           class="block w-full text-xs text-gray-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-gray-700 dark:file:text-gray-300">
                </div>

                @if($procurementRequest->attachments && $procurementRequest->attachments->count() > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                        @foreach($procurementRequest->attachments as $att)
                            <div class="flex items-center justify-between gap-2 p-2.5 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 text-xs">
                                <a href="{{ Storage::url($att->file_path) }}" target="_blank" class="truncate text-primary-600 dark:text-primary-400 hover:underline">
                                    {{ $att->original_name ?? basename($att->file_path) }}
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- STICKY SUBMIT BAR --}}
        <div class="fixed bottom-0 inset-x-0 z-20 bg-white/95 dark:bg-gray-900/95 backdrop-blur border-t border-gray-200 dark:border-gray-700 px-4 py-3">
            <div class="max-w-5xl mx-auto flex items-center justify-between gap-3">
                <a href="{{ route('procurement.show', $procurementRequest->id) }}"
                   class="inline-flex items-center justify-center rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">
                    Batal
                </a>
                <button type="submit"
                        class="inline-flex items-center justify-center rounded-md bg-primary-600 px-5 py-2 text-xs font-semibold text-white hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/40">
                    Simpan Perubahan
                </button>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('procurementEditForm');

    /* ── 1. Searchable Request By ── */
    const searchInput = document.getElementById('request_by_search');
    const hiddenName  = document.getElementById('request_by');
    const hiddenId    = document.getElementById('requester_user_id');
    const dropdown    = document.getElementById('request_by_dropdown');
    const clearBtn    = document.getElementById('request_by_clear');
    const emptyEl     = document.getElementById('request_by_empty');
    const deptSelect  = document.getElementById('department_id');
    const options     = Array.from(document.querySelectorAll('.requester-option'));

    function syncClearBtn() {
        if (!clearBtn || !searchInput) return;
        clearBtn.classList.toggle('hidden', searchInput.value.trim() === '');
    }

    function filterRequesters() {
        const q = (searchInput.value || '').toLowerCase().trim();
        let visible = 0;
        options.forEach(opt => {
            const hay = (opt.dataset.search || '').toLowerCase();
            const match = q === '' || hay.includes(q);
            opt.classList.toggle('hidden', !match);
            if (match) visible++;
        });
        if (emptyEl) emptyEl.classList.toggle('hidden', visible > 0);
        dropdown.classList.remove('hidden');
        syncClearBtn();
    }

    if (searchInput && dropdown) {
        searchInput.addEventListener('focus', filterRequesters);
        searchInput.addEventListener('input', () => {
            hiddenName.value = searchInput.value;
            hiddenId.value = '';
            filterRequesters();
        });
        clearBtn?.addEventListener('click', () => {
            searchInput.value = '';
            hiddenName.value = '';
            hiddenId.value = '';
            filterRequesters();
            searchInput.focus();
        });
        options.forEach(opt => {
            opt.addEventListener('click', () => {
                searchInput.value = opt.dataset.name || '';
                hiddenName.value = opt.dataset.name || '';
                hiddenId.value = opt.dataset.id || '';
                if (opt.dataset.deptId && deptSelect) {
                    deptSelect.value = opt.dataset.deptId;
                }
                dropdown.classList.add('hidden');
                syncClearBtn();
            });
        });
        document.addEventListener('click', (e) => {
            if (!document.getElementById('requesterSearchWrapper')?.contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });
        syncClearBtn();
    }

    /* ── 2. Add Manual Item Row ── */
    let itemIndex = {{ $procurementRequest->items->count() }};
    window.addManualItem = function () {
        const container = document.getElementById('manualItemContainer');
        if (!container) return;
        const idx = itemIndex++;
        const html = `
            <div class="item-row grid grid-cols-12 gap-3 items-end p-3 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30">
                <input type="hidden" name="items[${idx}][brand]" value="">
                <input type="hidden" name="items[${idx}][type]" value="">
                <input type="hidden" name="items[${idx}][model]" value="">
                <input type="hidden" name="items[${idx}][capacity]" value="">
                <input type="hidden" name="items[${idx}][specs]" value="">
                <input type="hidden" name="items[${idx}][consumable_request_item_id]" value="">
                <input type="hidden" name="items[${idx}][department_id]" value="">
                <input type="hidden" name="items[${idx}][existing_picture]" value="">

                <div class="col-span-12 sm:col-span-4">
                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Requested Item <span class="text-red-500">*</span></label>
                    <input type="text" name="items[${idx}][item_name]" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>
                <div class="col-span-12 sm:col-span-3">
                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Match Requirement?</label>
                    <input type="text" name="items[${idx}][item_requirement_note]" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>
                <div class="col-span-4 sm:col-span-1">
                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Qty <span class="text-red-500">*</span></label>
                    <input type="number" min="0.01" step="any" name="items[${idx}][quantity]" value="1" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>
                <div class="col-span-4 sm:col-span-1">
                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Unit</label>
                    <input type="text" name="items[${idx}][unit]" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>
                <div class="col-span-4 sm:col-span-3">
                    <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Image (Opt)</label>
                    <input type="file" name="items[${idx}][picture]" accept="image/*" class="w-full h-9 text-xs text-gray-500 file:mr-2 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-gray-700 dark:file:text-gray-300">
                </div>
                <div class="col-span-12 flex justify-end mt-2 sm:mt-0">
                    <button type="button" onclick="this.closest('.item-row').remove()" class="text-xs text-rose-500 hover:text-rose-700 font-medium flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        Hapus Item
                    </button>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', html);
    };

    /* ── 3. Required Spec Repeater (Label Unik + Nilai + Lainnya) ── */
    const specPresets = @json($presetSpecLabels);
    const specContainer = document.getElementById('requiredSpecContainer');
    const specHidden = document.getElementById('required_spec');
    const addSpecBtn = document.getElementById('addSpecRowBtn');
    let specRows = @json($initialSpecRows);

    function serializeSpecRows() {
        const lines = specRows
            .map(r => {
                const label = r.label === '__custom__' ? (r.custom_label || '').trim() : (r.label || '').trim();
                const val = (r.value || '').trim();
                if (!label && !val) return '';
                return label ? `${label}: ${val}` : val;
            })
            .filter(Boolean);
        if (specHidden) specHidden.value = lines.join("\n");
    }

    function renderSpecRows() {
        if (!specContainer) return;
        specContainer.innerHTML = '';

        const usedPresets = new Set(
            specRows.map(r => r.label).filter(l => l && l !== '__custom__')
        );

        specRows.forEach((row, idx) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'flex flex-col sm:flex-row items-stretch sm:items-center gap-2';

            const select = document.createElement('select');
            select.name = `required_spec_rows[${idx}][label]`;
            select.className = 'h-9 sm:w-56 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';

            const ph = document.createElement('option');
            ph.value = '';
            ph.textContent = '-- Pilih Label --';
            select.appendChild(ph);

            specPresets.forEach(preset => {
                if (!usedPresets.has(preset) || row.label === preset) {
                    const opt = document.createElement('option');
                    opt.value = preset;
                    opt.textContent = preset;
                    if (row.label === preset) opt.selected = true;
                    select.appendChild(opt);
                }
            });

            const customOpt = document.createElement('option');
            customOpt.value = '__custom__';
            customOpt.textContent = 'Lainnya';
            if (row.label === '__custom__') customOpt.selected = true;
            select.appendChild(customOpt);

            select.addEventListener('change', () => {
                specRows[idx].label = select.value;
                if (select.value !== '__custom__') specRows[idx].custom_label = '';
                renderSpecRows();
            });

            wrapper.appendChild(select);

            if (row.label === '__custom__') {
                const customInput = document.createElement('input');
                customInput.type = 'text';
                customInput.name = `required_spec_rows[${idx}][custom_label]`;
                customInput.value = row.custom_label || '';
                customInput.placeholder = 'Label kustom';
                customInput.className = 'h-9 sm:w-44 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
                customInput.addEventListener('input', () => {
                    specRows[idx].custom_label = customInput.value;
                    serializeSpecRows();
                });
                wrapper.appendChild(customInput);
            }

            const valInput = document.createElement('input');
            valInput.type = 'text';
            valInput.name = `required_spec_rows[${idx}][value]`;
            valInput.value = row.value || '';
            valInput.placeholder = 'Nilai (contoh: 220V)';
            valInput.className = 'h-9 flex-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
            valInput.addEventListener('input', () => {
                specRows[idx].value = valInput.value;
                serializeSpecRows();
            });
            wrapper.appendChild(valInput);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.title = 'Hapus baris';
            removeBtn.className = 'h-9 w-9 inline-flex items-center justify-center rounded-md text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 text-sm font-bold flex-shrink-0';
            removeBtn.innerHTML = '&times;';
            removeBtn.addEventListener('click', () => {
                specRows.splice(idx, 1);
                if (specRows.length === 0) specRows.push({ label: '', custom_label: '', value: '' });
                renderSpecRows();
            });
            wrapper.appendChild(removeBtn);

            specContainer.appendChild(wrapper);
        });

        serializeSpecRows();
    }

    addSpecBtn?.addEventListener('click', () => {
        specRows.push({ label: '', custom_label: '', value: '' });
        renderSpecRows();
    });

    renderSpecRows();

    /* ── 4. Custom Signers Repeater ── */
    const roleDefaults = @json($defaultRoleNames);
    const availableRoles = @json($availableSignatureRoles);
    const sigContainer = document.getElementById('customSignaturesContainer');
    const sigJsonInput = document.getElementById('custom_signatures_json');
    const addSigBtn = document.getElementById('addSignerRowBtn');

    let sigRows = [];
    try {
        const parsed = JSON.parse(sigJsonInput?.value || '[]');
        if (Array.isArray(parsed)) sigRows = parsed;
    } catch (_) {
        sigRows = [];
    }

    function syncSignatures() {
        const clean = sigRows
            .map(r => ({ role: (r.role || '').trim(), name: (r.name || '').trim() }))
            .filter(r => r.role !== '');
        if (sigJsonInput) sigJsonInput.value = JSON.stringify(clean);
    }

    function renderSignatures() {
        if (!sigContainer) return;
        sigContainer.innerHTML = '';

        if (sigRows.length === 0) {
            sigContainer.innerHTML = '<p class="text-xs text-gray-400 italic">Belum ada custom signer dipilih (memakai default).</p>';
            syncSignatures();
            return;
        }

        sigRows.forEach((row, idx) => {
            const div = document.createElement('div');
            div.className = 'flex flex-col sm:flex-row items-stretch sm:items-center gap-2';

            const roleSelect = document.createElement('select');
            roleSelect.name = `custom_signatures[${idx}][role]`;
            roleSelect.className = 'h-9 sm:w-48 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2.5';
            availableRoles.forEach(role => {
                const opt = document.createElement('option');
                opt.value = role;
                opt.textContent = role;
                if (row.role === role) opt.selected = true;
                roleSelect.appendChild(opt);
            });
            roleSelect.addEventListener('change', () => {
                sigRows[idx].role = roleSelect.value;
                if (!sigRows[idx].name && roleDefaults[roleSelect.value]) {
                    sigRows[idx].name = roleDefaults[roleSelect.value];
                }
                renderSignatures();
            });

            const nameInput = document.createElement('input');
            nameInput.type = 'text';
            nameInput.name = `custom_signatures[${idx}][name]`;
            nameInput.value = row.name || '';
            nameInput.placeholder = 'Nama penandatangan';
            nameInput.className = 'h-9 flex-1 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-3';
            nameInput.addEventListener('input', () => {
                sigRows[idx].name = nameInput.value;
                syncSignatures();
            });

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'h-9 w-9 inline-flex items-center justify-center rounded-md text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 font-bold';
            delBtn.innerHTML = '&times;';
            delBtn.addEventListener('click', () => {
                sigRows.splice(idx, 1);
                renderSignatures();
            });

            div.appendChild(roleSelect);
            div.appendChild(nameInput);
            div.appendChild(delBtn);
            sigContainer.appendChild(div);
        });

        syncSignatures();
    }

    addSigBtn?.addEventListener('click', () => {
        const nextRole = availableRoles.find(r => !sigRows.some(x => x.role === r)) || availableRoles[0] || 'PIC';
        sigRows.push({ role: nextRole, name: roleDefaults[nextRole] || '' });
        renderSignatures();
    });

    renderSignatures();

    form?.addEventListener('submit', () => {
        serializeSpecRows();
        syncSignatures();
    });
});
</script>
@endsection