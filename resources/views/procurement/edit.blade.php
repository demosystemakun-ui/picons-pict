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

    <form method="POST" action="{{ route('procurement.update', $procurementRequest->id) }}" enctype="multipart/form-data" class="space-y-6">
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
                {{-- Row 1: no + date --}}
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

                {{-- Row 2: request_by (searchable select) + department + prepared_by --}}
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

                {{-- Row 3: description --}}
                <div>
                    <label for="description" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Description <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="description" name="description"
                           value="{{ old('description', $procurementRequest->description) }}" required
                           placeholder="A short summary of this procurement request"
                           class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                </div>

                {{-- Row 4: order type + procurement method --}}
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

                <div>
                    <label for="required_spec" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Required Spec</label>
                    <textarea id="required_spec" name="required_spec" rows="3" placeholder="Detailed specification and the reason behind it"
                              class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('required_spec', $procurementRequest->required_spec) }}</textarea>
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
            </div>
        </section>

        {{-- =========================================================
             SECTION 4 — CUSTOM SIGNERS (PILIH SIAPA SAJA YANG IKUT TTD)
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Signers / TTD (Custom)
                    </h2>
                    <p class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                        Centang peran yang perlu ikut TTD pada dokumen ini (mis. <strong>HRGA</strong> untuk konsolidasi Consumable).
                    </p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="applySignerPreset('consumable')"
                            class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Preset Consumable (HRGA)
                    </button>
                    <button type="button" onclick="applySignerPreset('standard')"
                            class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Preset Standar
                    </button>
                </div>
            </div>

            <div class="p-5 space-y-4">
                <div>
                    <span class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-2">
                        Sertakan Penandatangan
                    </span>
                    <div class="flex flex-wrap gap-2" id="signerRoleChips">
                        @foreach ($availableSignatureRoles as $role)
                            <button type="button"
                                    data-role="{{ $role }}"
                                    onclick="toggleSignerRole('{{ $role }}')"
                                    class="signer-chip inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border text-xs font-medium transition border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-300 hover:border-primary-400">
                                <span class="chip-dot w-2 h-2 rounded-full bg-gray-300 dark:bg-gray-600"></span>
                                <span>{{ $role }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div id="customSignerRows" class="space-y-2.5"></div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <input type="text" id="customRoleInput"
                           placeholder="Tambah peran lain (mis. Dept Head, Legal, Warehouse)..."
                           class="h-9 flex-1 min-w-[220px] rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    <button type="button" onclick="addCustomRoleRow()"
                            class="h-9 px-3.5 rounded-md border border-primary-500 text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-primary-900/20 text-xs font-semibold transition">
                        + Tambah Peran
                    </button>
                </div>

                <input type="hidden" id="custom_signatures_json" name="custom_signatures_json" value="{{ $initialSignatureJson }}">
                <input type="hidden" id="pic_name" name="pic_name" value="{{ old('pic_name', $procurementRequest->pic_name) }}">
                <input type="hidden" id="ops_manager_name" name="ops_manager_name" value="{{ old('ops_manager_name', $procurementRequest->ops_manager_name) }}">
                <input type="hidden" id="fem_manager_name" name="fem_manager_name" value="{{ old('fem_manager_name', $procurementRequest->fem_manager_name) }}">
                <input type="hidden" id="coo_name" name="coo_name" value="{{ old('coo_name', $procurementRequest->coo_name) }}">
            </div>
        </section>

        {{-- STICKY ACTION BAR --}}
        <div class="sticky bottom-4 z-10">
            <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-white/95 dark:bg-gray-800/95 backdrop-blur px-4 py-2.5 shadow-lg">
                <p class="hidden sm:block text-xs text-gray-500 dark:text-gray-400">
                    Please verify all data is correct before updating.
                </p>
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <a href="{{ route('procurement.show', $procurementRequest->id) }}"
                       class="flex-1 sm:flex-none inline-flex items-center justify-center h-9 px-3.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancel
                    </a>
                    <button type="submit"
                            class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-md bg-primary-600 hover:bg-primary-700 text-sm font-semibold text-white shadow-sm focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        Update Request
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    let manualItemIndex = {{ $procurementRequest->items->count() }};

    const MASTER_SIGNERS = @json(
        $signerList->map(fn ($s) => [
            'name'     => trim((string) ($s->name ?? '')),
            'position' => trim((string) ($s->position ?? $s->title ?? $s->role ?? '')),
        ])->filter(fn ($s) => $s['name'] !== '')->values()
    );

    const DEFAULT_ROLE_NAMES = @json($defaultRoleNames);

    let signerRows = [];
    try {
        const parsed = JSON.parse(document.getElementById('custom_signatures_json')?.value || '[]');
        if (Array.isArray(parsed)) {
            signerRows = parsed.map((r) => ({
                role: String(r.role || '').trim(),
                name: String(r.name || '').trim(),
            })).filter((r) => r.role !== '');
        }
    } catch (_) {
        signerRows = [];
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function syncSignerStateToInputs() {
        const jsonEl = document.getElementById('custom_signatures_json');
        if (jsonEl) {
            jsonEl.value = JSON.stringify(signerRows);
        }

        const legacyMap = {
            'PIC': 'pic_name',
            'Ops Manager': 'ops_manager_name',
            'FEM Manager': 'fem_manager_name',
            'COO': 'coo_name',
        };

        Object.entries(legacyMap).forEach(([role, inputId]) => {
            const el = document.getElementById(inputId);
            if (!el) return;
            const found = signerRows.find((r) => r.role.toLowerCase() === role.toLowerCase());
            el.value = found ? found.name : '';
        });

        const form = jsonEl?.closest('form');
        if (form) {
            form.querySelectorAll('input[data-custom-sig-field="1"]').forEach((n) => n.remove());
            signerRows.forEach((row, idx) => {
                const rInput = document.createElement('input');
                rInput.type = 'hidden';
                rInput.name = `custom_signatures[${idx}][role]`;
                rInput.value = row.role;
                rInput.setAttribute('data-custom-sig-field', '1');
                form.appendChild(rInput);

                const nInput = document.createElement('input');
                nInput.type = 'hidden';
                nInput.name = `custom_signatures[${idx}][name]`;
                nInput.value = row.name;
                nInput.setAttribute('data-custom-sig-field', '1');
                form.appendChild(nInput);
            });
        }
    }

    function renderSignerChips() {
        document.querySelectorAll('#signerRoleChips .signer-chip').forEach((chip) => {
            const role = chip.getAttribute('data-role') || '';
            const active = signerRows.some((r) => r.role.toLowerCase() === role.toLowerCase());
            const dot = chip.querySelector('.chip-dot');

            chip.classList.toggle('border-primary-500', active);
            chip.classList.toggle('bg-primary-50', active);
            chip.classList.toggle('text-primary-700', active);
            chip.classList.toggle('dark:bg-primary-900/30', active);
            chip.classList.toggle('dark:text-primary-300', active);

            if (dot) {
                dot.classList.toggle('bg-primary-500', active);
                dot.classList.toggle('bg-gray-300', !active);
                dot.classList.toggle('dark:bg-gray-600', !active);
            }
        });
    }

    function renderSignerRows() {
        const container = document.getElementById('customSignerRows');
        if (!container) return;

        if (signerRows.length === 0) {
            container.innerHTML = `
                <div class="rounded-md border border-dashed border-gray-300 dark:border-gray-600 p-3 text-xs text-gray-500 dark:text-gray-400 text-center">
                    Belum ada penandatangan dipilih. Klik chip peran di atas atau gunakan tombol preset.
                </div>
            `;
            renderSignerChips();
            syncSignerStateToInputs();
            return;
        }

        container.innerHTML = signerRows.map((row, idx) => {
            const optionsHtml = MASTER_SIGNERS.map((s) => {
                const selected = s.name.toLowerCase() === (row.name || '').toLowerCase() ? 'selected' : '';
                const label = s.position ? `${s.name} — ${s.position}` : s.name;
                return `<option value="${escapeHtml(s.name)}" ${selected}>${escapeHtml(label)}</option>`;
            }).join('');

            return `
                <div class="grid grid-cols-12 gap-2 items-center rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-2.5">
                    <div class="col-span-12 sm:col-span-3">
                        <input type="text"
                               value="${escapeHtml(row.role)}"
                               oninput="updateSignerRow(${idx}, 'role', this.value)"
                               placeholder="Peran / Jabatan"
                               class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs font-semibold px-2.5">
                    </div>
                    <div class="col-span-12 sm:col-span-4">
                        <select onchange="if (this.value) updateSignerRow(${idx}, 'name', this.value)"
                                class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5">
                            <option value="">— Pilih Master Signer —</option>
                            ${optionsHtml}
                        </select>
                    </div>
                    <div class="col-span-10 sm:col-span-4">
                        <input type="text"
                               value="${escapeHtml(row.name)}"
                               oninput="updateSignerRow(${idx}, 'name', this.value)"
                               placeholder="Nama penandatangan"
                               class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3">
                    </div>
                    <div class="col-span-2 sm:col-span-1 flex justify-center">
                        <button type="button" onclick="removeSignerRow(${idx})"
                                class="p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded-md transition" title="Hapus">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        renderSignerChips();
        syncSignerStateToInputs();
    }

    function toggleSignerRole(role) {
        const idx = signerRows.findIndex((r) => r.role.toLowerCase() === role.toLowerCase());
        if (idx >= 0) {
            signerRows.splice(idx, 1);
        } else {
            const reqName = document.getElementById('request_by')?.value || '';
            const defaultName = role === 'PIC' && reqName ? reqName : (DEFAULT_ROLE_NAMES[role] || '');
            signerRows.push({ role, name: defaultName });
        }
        renderSignerRows();
    }

    function addCustomRoleRow() {
        const input = document.getElementById('customRoleInput');
        if (!input) return;
        const role = input.value.trim();
        if (!role) {
            input.focus();
            return;
        }
        if (!signerRows.some((r) => r.role.toLowerCase() === role.toLowerCase())) {
            signerRows.push({ role, name: '' });
        }
        input.value = '';
        renderSignerRows();
    }

    function updateSignerRow(index, field, value) {
        if (!signerRows[index]) return;
        signerRows[index][field] = value;
        syncSignerStateToInputs();
    }

    function removeSignerRow(index) {
        signerRows.splice(index, 1);
        renderSignerRows();
    }

    function applySignerPreset(preset) {
        const reqName = document.getElementById('request_by')?.value || '';
        const roles = preset === 'consumable'
            ? ['HRGA', 'PIC', 'Ops Manager']
            : ['PIC', 'Ops Manager', 'FEM Manager', 'COO'];

        signerRows = roles.map((role) => ({
            role,
            name: role === 'PIC' && reqName ? reqName : (DEFAULT_ROLE_NAMES[role] || ''),
        }));
        renderSignerRows();
    }

    function initRequesterSearchSelect() {
        const wrapper     = document.getElementById('requesterSearchWrapper');
        const searchInput = document.getElementById('request_by_search');
        const userIdInput = document.getElementById('requester_user_id');
        const reqByInput  = document.getElementById('request_by');
        const dropdown    = document.getElementById('request_by_dropdown');
        const clearBtn    = document.getElementById('request_by_clear');
        const emptyState  = document.getElementById('request_by_empty');
        const options     = Array.from(document.querySelectorAll('#request_by_dropdown .requester-option'));
        const deptSelect  = document.getElementById('department_id');

        if (!wrapper || !searchInput || !userIdInput || !reqByInput || !dropdown) return;

        function toggleClear() {
            if (!clearBtn) return;
            clearBtn.classList.toggle('hidden', searchInput.value.trim() === '');
        }

        function filterList(keyword) {
            const q = keyword.trim().toLowerCase();
            let visible = 0;

            options.forEach((opt) => {
                const text = opt.getAttribute('data-search') || '';
                const matched = q === '' || text.includes(q);
                opt.classList.toggle('hidden', !matched);
                if (matched) visible++;
            });

            if (emptyState) {
                emptyState.classList.toggle('hidden', visible > 0);
            }
        }

        function openMenu() {
            filterList(searchInput.value);
            dropdown.classList.remove('hidden');
        }

        function closeMenu() {
            dropdown.classList.add('hidden');
        }

        searchInput.addEventListener('focus', openMenu);

        searchInput.addEventListener('input', function () {
            const val = this.value;
            reqByInput.value = val;

            const exact = options.find(
                (opt) => (opt.getAttribute('data-name') || '').trim().toLowerCase() === val.trim().toLowerCase()
            );
            userIdInput.value = exact ? (exact.getAttribute('data-id') || '') : '';

            toggleClear();
            openMenu();
        });

        options.forEach((opt) => {
            opt.addEventListener('click', function () {
                const id     = this.getAttribute('data-id') || '';
                const name   = this.getAttribute('data-name') || '';
                const deptId = this.getAttribute('data-dept-id') || '';

                userIdInput.value = id;
                reqByInput.value  = name;
                searchInput.value = name;

                if (deptId && deptSelect) {
                    deptSelect.value = deptId;
                    deptSelect.dispatchEvent(new Event('change'));
                }

                toggleClear();
                closeMenu();
            });
        });

        clearBtn?.addEventListener('click', function () {
            userIdInput.value = '';
            reqByInput.value  = '';
            searchInput.value = '';
            toggleClear();
            openMenu();
            searchInput.focus();
        });

        document.addEventListener('click', function (e) {
            if (!wrapper.contains(e.target)) {
                closeMenu();
            }
        });

        toggleClear();
    }

    function addManualItem() {
        const container = document.getElementById('manualItemContainer');
        if (!container) return;

        const newRow = document.createElement('div');
        newRow.className = 'item-row grid grid-cols-12 gap-3 items-end p-3 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30 mt-3';

        newRow.innerHTML = `
            <div class="col-span-12 sm:col-span-4">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Requested Item <span class="text-red-500">*</span></label>
                <input type="text" name="items[${manualItemIndex}][item_name]" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-12 sm:col-span-3">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Match Requirement?</label>
                <input type="text" name="items[${manualItemIndex}][item_requirement_note]" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Qty <span class="text-red-500">*</span></label>
                <input type="number" min="0.01" step="any" name="items[${manualItemIndex}][quantity]" value="1" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Unit</label>
                <input type="text" name="items[${manualItemIndex}][unit]" value="Pcs" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-3">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Upload Image</label>
                <input type="file" name="items[${manualItemIndex}][picture]" accept="image/*" class="w-full h-9 text-xs text-gray-500 file:mr-2 file:py-1 file:px-2 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-gray-700 dark:file:text-gray-300">
            </div>
            <div class="col-span-12 flex justify-end mt-2 sm:mt-0">
                <button type="button" onclick="this.closest('.item-row').remove()" class="text-xs text-rose-500 hover:text-rose-700 font-medium flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                    Hapus Item
                </button>
            </div>
        `;

        container.appendChild(newRow);
        manualItemIndex++;

        if (window.lucide) lucide.createIcons();
    }

    document.addEventListener('DOMContentLoaded', function () {
        initRequesterSearchSelect();
        renderSignerRows();

        const form = document.getElementById('custom_signatures_json')?.closest('form');
        if (form) {
            form.addEventListener('submit', syncSignerStateToInputs);
        }
    });
</script>
@endpush