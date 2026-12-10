@extends('layouts.app')

@section('title', 'Create Procurement Request')
@section('page-title', 'New Procurement Request')

@php
    $userList = collect($users ?? []);
    $signerList = collect($signers ?? []);
    $isAdminUser = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);

    $initialRequestBy = old('request_by', $prefill['request_by'] ?? auth()->user()->name);
    $initialRequesterUserId = old(
        'requester_user_id',
        $prefill['user_id']
            ?? optional($userList->first(fn ($u) => mb_strtolower(trim($u->name)) === mb_strtolower(trim((string) $initialRequestBy))))->id
            ?? (!$isAdminUser ? auth()->id() : '')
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

    $defaultApprovalValues = [
        'pic_name'         => $initialRequestBy,
        'ops_manager_name' => $findDefaultSigner(['manager operational', 'operational manager', 'ops manager', 'ops. mgr', 'ops mgr']),
        'fem_manager_name' => $findDefaultSigner(['fem. mgr', 'fem mgr', 'fem manager', 'fem']),
        'coo_name'         => $findDefaultSigner(['coo', 'chief operating officer']),
    ];

    $approvalChainFields = [
        ['name' => 'pic_name',         'label' => 'PIC'],
        ['name' => 'ops_manager_name', 'label' => 'Ops Manager'],
        ['name' => 'fem_manager_name', 'label' => 'FEM Manager'],
        ['name' => 'coo_name',         'label' => 'COO'],
    ];
@endphp

@section('content')
<div class="max-w-5xl mx-auto pb-24">

    {{-- PAGE HEADER --}}
    <div class="flex items-start justify-between gap-4 mb-5">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-lg font-semibold text-gray-900 dark:text-white">
                    Procurement Request
                </h1>
                <span class="text-[11px] font-medium px-2 py-0.5 rounded border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-400">
                    {{ isset($prefill) ? 'Merged Draft' : 'New Draft' }}
                </span>
            </div>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Submit a procurement request for goods or services with complete and structured details.
            </p>
        </div>
    </div>

    {{-- PREFILL NOTICE --}}
    @if(isset($prefill))
        <div class="mb-4 flex items-start gap-2.5 rounded-md border border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-900/20 px-3.5 py-2.5">
            <svg class="h-4 w-4 text-blue-500 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="text-xs">
                <p class="font-semibold text-blue-800 dark:text-blue-300">Data loaded automatically</p>
                <p class="text-blue-700 dark:text-blue-400 mt-0.5">
                    This form was prefilled from a <strong>Consolidated Consumable Request</strong>. Review the items and details before saving.
                </p>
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

    <form method="POST" action="{{ route('procurement.store') }}" class="space-y-6">
        @csrf

        @if(isset($prefill['request_ids']))
            @foreach($prefill['request_ids'] as $id)
                <input type="hidden" name="consumable_request_ids[]" value="{{ $id }}">
            @endforeach
        @endif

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
                            @if($isAdminUser)
                                <span class="text-red-500">*</span>
                            @endif
                        </label>

                        @if($isAdminUser)
                            <input type="text" id="no" name="no"
                                   value="{{ old('no', $prefill['no'] ?? $suggestedNo) }}" required
                                   class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                        @else
                            <input type="text" value="AUTO-GENERATED" disabled
                                   class="w-full h-9 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-sm px-3 cursor-not-allowed">
                            <p class="mt-1 text-[11px] text-gray-500">Nomor PR akan diisi oleh Admin saat proses review.</p>
                        @endif
                    </div>
                    <div class="sm:col-span-5">
                        <label for="date" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Date <span class="text-red-500">*</span>
                        </label>
                        <input type="date" id="date" name="date"
                               value="{{ old('date', date('Y-m-d')) }}" required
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
                            <option value="" disabled {{ old('department_id', auth()->user()->department_id ?? '') ? '' : 'selected' }}>— Select Department —</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id', auth()->user()->department_id ?? '') == $dept->id ? 'selected' : '' }}>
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
                               value="{{ old('prepared_by', auth()->user()->name) }}" required
                               class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>

                {{-- Row 3: description --}}
                <div>
                    <label for="description" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Description <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="description" name="description"
                           value="{{ old('description', isset($prefill) ? 'Consolidation of Consumable Requests' : '') }}" required
                           placeholder="A short summary of this procurement request"
                           class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                </div>

                {{-- Row 4: order type + procurement method (side by side) --}}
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
                                           {{ old('order_type', 'goods') === $value ? 'checked' : '' }}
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
                                           {{ old('procurement_method', 'po') === $value ? 'checked' : '' }}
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
                        <label for="background" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Background
                        </label>
                        <textarea id="background" name="background" rows="3"
                                  placeholder="Why do you want to purchase this?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('background', $prefill['background'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label for="purpose" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Purpose
                        </label>
                        <textarea id="purpose" name="purpose" rows="3"
                                  placeholder="What is the impact? What happens if not purchased?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('purpose', $prefill['purpose'] ?? '') }}</textarea>
                    </div>
                </div>

                {{-- REQUIRED SPEC: dropdown label + nilai, bisa tambah baris --}}
                <div id="requiredSpecSection">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">
                            Required Spec <span class="text-gray-400 font-normal">(opsional)</span>
                        </label>
                        <button type="button" onclick="addSpecRow()"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            Tambah Baris
                        </button>
                    </div>

                    <div id="specRows" class="space-y-2"></div>

                    <p class="mt-1.5 text-[11px] text-gray-500">
                        Pilih label lalu isi nilainya. Label yang sudah dipakai otomatis hilang dari pilihan. Pilih "Lainnya" untuk menulis label sendiri.
                    </p>

                    <textarea id="required_spec" name="required_spec" style="display:none">{{ old('required_spec', $prefill['required_spec'] ?? '') }}</textarea>
                </div>

                {{-- FIELD BARU: Usulan Vendor --}}
                <div>
                    <label for="vendor_suggestion" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Usulan Vendor / Link Referensi (Opsional)
                    </label>
                    <textarea id="vendor_suggestion" name="vendor_suggestion" rows="3"
                              placeholder="Example: PT XYZ Indonesia, Monotaro, Link Link Shopee, etc."
                              class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-y focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('vendor_suggestion') }}</textarea>
                    <p class="mt-1 text-[11px] text-gray-500">You can suggest a store name or paste a product link you found as a reference for the Admin.</p>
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
                @if(isset($prefill['items']) && count($prefill['items']) > 0)
                    <span class="text-[11px] text-gray-500">
                        {{ count($prefill['items']) }} {{ count($prefill['items']) === 1 ? 'item' : 'items' }} from Consumable Request
                    </span>
                @endif
            </div>

            <div class="p-5 space-y-4">

                {{-- CASE 1: FROM MERGED CONSUMABLE REQUEST --}}
                @if(isset($prefill['items']) && count($prefill['items']) > 0)
                    <div class="space-y-2">
                        @foreach($prefill['items'] as $index => $item)
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 p-3">
                                {{-- HIDDEN INPUTS UNTUK MENYIMPAN DATA DARI CONSUMABLE --}}
                                <input type="hidden" name="items[{{ $index }}][brand]" value="{{ $item['brand'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][type]" value="{{ $item['type'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][model]" value="{{ $item['model'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][capacity]" value="{{ $item['capacity'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][specs]" value="{{ $item['specs'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][consumable_request_item_id]" value="{{ $item['consumable_request_item_id'] ?? '' }}">
                                <input type="hidden" name="items[{{ $index }}][department_id]" value="{{ $item['department_id'] ?? '' }}">

                                <div class="grid grid-cols-12 gap-2">
                                    <div class="col-span-12 sm:col-span-5">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-1">Item Name</label>
                                        <input type="text" name="items[{{ $index }}][item_name]" value="{{ $item['item_name'] }}" required
                                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2.5">
                                    </div>
                                    <div class="col-span-4 sm:col-span-1">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-1">Qty</label>
                                        <input type="number" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] }}" min="0.01" step="any" required
                                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2.5">
                                    </div>
                                    <div class="col-span-4 sm:col-span-1">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-1">Unit</label>
                                        <input type="text" name="items[{{ $index }}][unit]" value="{{ $item['unit'] ?? 'Pcs' }}"
                                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2.5">
                                    </div>
                                    <div class="col-span-12 sm:col-span-5">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-1">Requirement / Reason</label>
                                        <input type="text" name="items[{{ $index }}][item_requirement_note]" value="{{ $item['item_requirement_note'] ?? '' }}"
                                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2.5">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    {{-- CASE 2: MANUAL INPUT (BISA TAMBAH BARIS) --}}
                    <div id="manualItemContainer" class="space-y-3">
                        <div class="item-row grid grid-cols-12 gap-3 items-end p-3 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30">
                            <div class="col-span-12 sm:col-span-5">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Requested Item <span class="text-red-500">*</span></label>
                                <input type="text" name="items[0][item_name]" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-12 sm:col-span-4">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Match Requirement?</label>
                                <input type="text" name="items[0][item_requirement_note]" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Qty <span class="text-red-500">*</span></label>
                                <input type="number" min="1" name="items[0][quantity]" value="1" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Unit</label>
                                <input type="text" name="items[0][unit]" value="Pcs" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                            </div>
                            <div class="col-span-4 sm:col-span-1 flex justify-center"></div>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="button" onclick="addManualItem()" class="inline-flex items-center gap-1.5 text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            Add Another Item
                        </button>
                    </div>
                @endif

                <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                    <label for="target_purchase" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Target to Purchase
                    </label>
                    <textarea id="target_purchase" name="target_purchase" rows="2"
                              placeholder="Consider the installation schedule"
                              class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('target_purchase') }}</textarea>
                </div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 4 — APPROVAL CHAIN (MASTER SIGNERS)
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Approval Chain
                </h2>
                <p class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                    Automatically filled based on Master Signers role. <strong>Biarkan kosong jika tidak diperlukan.</strong>
                </p>
            </div>

            <div class="p-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach ($approvalChainFields as $field)
                        @php
                            $fieldName = $field['name'];
                            $prefilledVal = $prefill[$fieldName] ?? '';
                            $resolvedDefault = $prefilledVal !== '' ? $prefilledVal : ($defaultApprovalValues[$fieldName] ?? '');
                            $currentVal = old($fieldName, $resolvedDefault);
                        @endphp
                        <div class="space-y-1.5">
                            <label for="{{ $fieldName }}" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">
                                {{ $field['label'] }}
                            </label>

                            <select id="{{ $fieldName }}_select"
                                    onchange="syncApprovalSigner(this, '{{ $fieldName }}')"
                                    class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                                <option value="">— Select Master Signer —</option>
                                @foreach($signerList as $signer)
                                    @php
                                        $signerName = $signer->name ?? '';
                                        $signerTitle = $signer->position ?? $signer->title ?? $signer->role ?? '';
                                        $signerLabel = $signerName . ($signerTitle ? ' — ' . $signerTitle : '');
                                    @endphp
                                    @if($signerName !== '')
                                        <option value="{{ $signerName }}" {{ mb_strtolower(trim($currentVal)) === mb_strtolower(trim($signerName)) ? 'selected' : '' }}>
                                            {{ $signerLabel }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>

                            <input type="text"
                                   id="{{ $fieldName }}"
                                   name="{{ $fieldName }}"
                                   value="{{ $currentVal }}"
                                   placeholder="Kosongkan jika tidak ada"
                                   class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- =========================================================
             SUBMIT ACTIONS
        ========================================================== --}}
        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('procurement.index') }}"
               class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                Cancel
            </a>
            <button type="submit"
                    class="px-5 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-md shadow-sm transition">
                Submit Procurement Request
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    let manualItemIndex = 1;
    let picManuallyEdited = false;

    function syncPicWithRequester(newName) {
        if (picManuallyEdited) return;
        const picInput = document.getElementById('pic_name');
        const picSelect = document.getElementById('pic_name_select');
        if (!picInput) return;

        picInput.value = newName;
        if (picSelect) {
            const matchedOpt = Array.from(picSelect.options).find(
                (opt) => opt.value !== '' && opt.value.trim().toLowerCase() === newName.trim().toLowerCase()
            );
            picSelect.value = matchedOpt ? matchedOpt.value : '';
        }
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
            syncPicWithRequester(val);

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
                syncPicWithRequester(name);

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
            syncPicWithRequester('');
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

    function syncApprovalSigner(selectEl, targetInputId) {
        const inputEl = document.getElementById(targetInputId);
        if (!inputEl) return;

        if (targetInputId === 'pic_name') {
            picManuallyEdited = true;
        }

        if (selectEl.value) {
            inputEl.value = selectEl.value;
        } else {
            // Jika memilih opsi kosong (— Select Master Signer —), kosongkan input
            inputEl.value = '';
        }
    }

    function initApprovalSignerSync() {
        ['pic_name', 'ops_manager_name', 'fem_manager_name', 'coo_name'].forEach((fieldId) => {
            const inputEl = document.getElementById(fieldId);
            const selectEl = document.getElementById(`${fieldId}_select`);
            if (!inputEl || !selectEl) return;

            inputEl.addEventListener('input', function () {
                if (fieldId === 'pic_name') {
                    picManuallyEdited = true;
                }

                const matched = Array.from(selectEl.options).some(
                    (opt) => opt.value !== '' && opt.value.trim().toLowerCase() === inputEl.value.trim().toLowerCase()
                );
                if (!matched) {
                    selectEl.value = '';
                }
            });
        });
    }

    function toggleRequiredSpec() {
        const specSection = document.getElementById('requiredSpecSection');
        if (!specSection) return;

        const prefillCount = {{ isset($prefill['items']) ? count($prefill['items']) : 0 }};
        let totalItems = prefillCount;

        if (prefillCount === 0) {
            totalItems = document.querySelectorAll('#manualItemContainer .item-row').length;
        }

        if (totalItems > 1) {
            specSection.style.display = 'none';
        } else {
            specSection.style.display = 'block';
        }
    }

    function addManualItem() {
        const container = document.getElementById('manualItemContainer');
        if (!container) return;

        const newRow = document.createElement('div');
        newRow.className = 'item-row grid grid-cols-12 gap-3 items-end p-3 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30 mt-3';

        newRow.innerHTML = `
            <div class="col-span-12 sm:col-span-5">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Requested Item <span class="text-red-500">*</span></label>
                <input type="text" name="items[${manualItemIndex}][item_name]" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-12 sm:col-span-4">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Match Requirement?</label>
                <input type="text" name="items[${manualItemIndex}][item_requirement_note]" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Qty <span class="text-red-500">*</span></label>
                <input type="number" min="1" name="items[${manualItemIndex}][quantity]" value="1" required class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">Unit</label>
                <input type="text" name="items[${manualItemIndex}][unit]" value="Pcs" class="w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1 flex justify-center pb-1">
                <button type="button" onclick="this.closest('.item-row').remove(); toggleRequiredSpec();" class="p-2 text-rose-500 hover:bg-rose-50 rounded-md transition" title="Hapus Baris">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                </button>
            </div>
        `;

        container.appendChild(newRow);
        manualItemIndex++;
        toggleRequiredSpec();
    }

    // ====== REQUIRED SPEC (dropdown label + nilai, bisa tambah baris) ======
    const SPEC_LABELS = [
        'Brand', 'Type', 'Model', 'Capacity', 'Frequency', 'Material', 'Dimension',
        'Color', 'Power', 'Voltage', 'Current', 'Weight', 'Size', 'Length', 'Width',
        'Height', 'Thickness', 'Warranty', 'Standard / Certification', 'Origin / Country'
    ];
    const SPEC_CUSTOM = 'Lainnya (ketik sendiri)';

    function specInputClass() {
        return 'w-full h-9 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm px-3 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
    }

    function getRowLabel(row) {
        if (row.dataset.custom === '1') {
            return row.querySelector('.spec-custom-label').value.trim();
        }
        return row.dataset.label || '';
    }

    function syncRequiredSpec() {
        const lines = [];
        document.querySelectorAll('#specRows .spec-row').forEach((row) => {
            const label = getRowLabel(row);
            const value = row.querySelector('.spec-value').value.trim();
            if (!value) return;
            lines.push(label ? (label + ' : ' + value) : value);
        });
        const target = document.getElementById('required_spec');
        if (target) target.value = lines.join('\n');
    }

    function renderSpecList(row) {
        const list = row.querySelector('.spec-list');
        const q = row.querySelector('.spec-search').value.trim().toLowerCase();

        const used = Array.from(document.querySelectorAll('#specRows .spec-row'))
            .filter((r) => r !== row && r.dataset.custom !== '1' && r.dataset.label)
            .map((r) => r.dataset.label);

        const items = SPEC_LABELS.filter((l) => !used.includes(l) && l.toLowerCase().includes(q));

        let html = items.map((l) =>
            '<li data-label="' + l.replace(/"/g, '&quot;') + '" class="spec-item px-3 py-2 text-sm text-gray-700 dark:text-gray-200 hover:bg-primary-50 dark:hover:bg-gray-700 cursor-pointer">' + l + '</li>'
        ).join('');

        if (SPEC_CUSTOM.toLowerCase().includes(q) || q === '' || items.length === 0) {
            html += '<li data-custom="1" class="spec-item px-3 py-2 text-sm font-medium text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-gray-700 cursor-pointer border-t border-gray-100 dark:border-gray-700">' + SPEC_CUSTOM + '</li>';
        }

        list.innerHTML = html;
    }

    function setRowLabel(row, label, isCustom) {
        const text = row.querySelector('.spec-label-text');
        const custom = row.querySelector('.spec-custom-label');

        if (isCustom) {
            row.dataset.custom = '1';
            row.dataset.label = '';
            custom.classList.remove('hidden');
            if (label) custom.value = label;
            text.textContent = 'Lainnya';
            text.classList.remove('text-gray-400');
            if (!label) custom.focus();
        } else {
            row.dataset.custom = '0';
            row.dataset.label = label || '';
            custom.classList.add('hidden');
            custom.value = '';
            text.textContent = label || '-- Pilih Label --';
            text.classList.toggle('text-gray-400', !label);
        }
        syncRequiredSpec();
    }

    function closeAllSpecPanels() {
        document.querySelectorAll('#specRows .spec-panel').forEach((p) => p.classList.add('hidden'));
    }

    function addSpecRow(label = '', value = '') {
        const wrap = document.getElementById('specRows');
        if (!wrap) return;

        const row = document.createElement('div');
        row.className = 'spec-row grid grid-cols-12 gap-2 items-start';
        row.dataset.label = '';
        row.dataset.custom = '0';

        row.innerHTML = `
            <div class="col-span-12 sm:col-span-4 relative">
                <button type="button" class="spec-label-btn w-full h-9 flex items-center justify-between gap-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-3 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    <span class="spec-label-text truncate text-gray-400">-- Pilih Label --</span>
                    <svg class="w-4 h-4 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <input type="text" placeholder="Tulis nama label..." class="spec-custom-label hidden mt-1.5 ${specInputClass()}">
                <div class="spec-panel hidden absolute z-30 left-0 top-10 w-64 max-w-[85vw] rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                    <div class="p-2">
                        <input type="text" placeholder="Cari label..." class="spec-search w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm px-2.5 focus:outline-none focus:border-primary-500">
                    </div>
                    <ul class="spec-list max-h-52 overflow-y-auto pb-1"></ul>
                </div>
            </div>
            <div class="col-span-10 sm:col-span-7">
                <input type="text" placeholder="Nilai (contoh: 220V)" class="spec-value ${specInputClass()}">
            </div>
            <div class="col-span-2 sm:col-span-1 flex justify-center pt-1">
                <button type="button" class="spec-remove p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded-md transition" title="Hapus baris">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        `;

        wrap.appendChild(row);

        const btn    = row.querySelector('.spec-label-btn');
        const panel  = row.querySelector('.spec-panel');
        const search = row.querySelector('.spec-search');
        const list   = row.querySelector('.spec-list');
        const valEl  = row.querySelector('.spec-value');
        const custom = row.querySelector('.spec-custom-label');

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            const wasHidden = panel.classList.contains('hidden');
            closeAllSpecPanels();
            if (wasHidden) {
                search.value = '';
                renderSpecList(row);
                panel.classList.remove('hidden');
                search.focus();
            }
        });

        panel.addEventListener('click', (e) => e.stopPropagation());
        search.addEventListener('input', () => renderSpecList(row));

        list.addEventListener('click', function (e) {
            const li = e.target.closest('.spec-item');
            if (!li) return;
            if (li.dataset.custom === '1') {
                setRowLabel(row, '', true);
            } else {
                setRowLabel(row, li.dataset.label, false);
            }
            panel.classList.add('hidden');
            valEl.focus();
        });

        valEl.addEventListener('input', syncRequiredSpec);
        custom.addEventListener('input', syncRequiredSpec);

        row.querySelector('.spec-remove').addEventListener('click', function () {
            row.remove();
            if (!document.querySelector('#specRows .spec-row')) addSpecRow();
            syncRequiredSpec();
        });

        if (label) {
            if (SPEC_LABELS.includes(label)) {
                setRowLabel(row, label, false);
            } else {
                setRowLabel(row, label, true);
            }
        }
        if (value) valEl.value = value;
        syncRequiredSpec();
    }

    function initRequiredSpec() {
        const target = document.getElementById('required_spec');
        if (!target) return;

        const raw = (target.value || '').split('\n').map((l) => l.trim()).filter(Boolean);

        if (raw.length === 0) {
            addSpecRow();
        } else {
            raw.forEach((line) => {
                const m = line.match(/^([^:]{1,40}?)\s*:\s*(.+)$/);
                if (m) addSpecRow(m[1].trim(), m[2].trim());
                else addSpecRow('', line);
            });
        }

        document.addEventListener('click', closeAllSpecPanels);

        const form = target.closest('form');
        if (form) form.addEventListener('submit', syncRequiredSpec);
    }

    document.addEventListener('DOMContentLoaded', function () {
        initRequesterSearchSelect();
        initApprovalSignerSync();
        initRequiredSpec();
        toggleRequiredSpec();
    });
</script>
@endpush