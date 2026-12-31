@extends('layouts.app')

@section('title', 'Create Procurement Request')
@section('page-title', 'New Procurement Request')

@php
    $userList   = collect($users ?? []);
    $signerList = collect($signers ?? []);
    $isAdminUser = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);

    $isConsumablePrefill = isset($prefill) && !empty($prefill['request_ids']);

    $initialRequestBy = old('request_by', $prefill['request_by'] ?? auth()->user()->name);
    $initialRequesterUserId = old(
        'requester_user_id',
        $prefill['user_id']
            ?? optional($userList->first(fn ($u) => mb_strtolower(trim($u->name)) === mb_strtolower(trim((string) $initialRequestBy))))->id
            ?? (!$isAdminUser ? auth()->id() : '')
    );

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
                    'role'    => $role,
                    'name'    => trim((string) ($row['name'] ?? '')),
                    'enabled' => array_key_exists('enabled', $row) ? (bool) $row['enabled'] : true,
                ];
            }
        }
    } elseif (!empty($prefill['custom_signatures']) && is_array($prefill['custom_signatures'])) {
        foreach ($prefill['custom_signatures'] as $row) {
            $role = trim((string) ($row['role'] ?? ''));
            if ($role !== '') {
                $initialSignatureRows[] = [
                    'role'    => $role,
                    'name'    => trim((string) ($row['name'] ?? '')),
                    'enabled' => true,
                ];
            }
        }
    } else {
        $presetRoles = $isConsumablePrefill
            ? ['HRGA', 'PIC', 'Ops Manager']
            : ['PIC', 'Ops Manager', 'FEM Manager', 'COO'];

        foreach ($presetRoles as $role) {
            $prefillKey = match ($role) {
                'PIC'         => 'pic_name',
                'Ops Manager' => 'ops_manager_name',
                'FEM Manager' => 'fem_manager_name',
                'COO'         => 'coo_name',
                default       => null,
            };

            $name = '';
            if ($prefillKey && !empty($prefill[$prefillKey])) {
                $name = (string) $prefill[$prefillKey];
            } else {
                $name = $defaultRoleNames[$role] ?? '';
            }

            $initialSignatureRows[] = [
                'role'    => $role,
                'name'    => $name,
                'enabled' => true,
            ];
        }
    }

    $initialSignatureJson = old('custom_signatures_json', json_encode($initialSignatureRows, JSON_UNESCAPED_UNICODE));
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 pb-12">

    {{-- PAGE HEADER --}}
    <div class="mb-4">
        <div class="flex items-center gap-2 flex-wrap">
            <h1 class="text-base font-semibold text-gray-900 dark:text-white">
                Procurement Request
            </h1>
            <span class="text-[11px] font-medium px-2 py-0.5 rounded border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-400">
                {{ isset($prefill) ? 'Merged Draft' : 'New Draft' }}
            </span>
            <span class="text-[11px] text-gray-400 dark:text-gray-500">
                Fields marked <span class="text-red-500 font-bold">*</span> are required
            </span>
        </div>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
            Submit a procurement request for goods or services with complete and structured details.
        </p>
    </div>

    {{-- PREFILL NOTICE --}}
    @if(isset($prefill))
        <div class="mb-3 flex items-start gap-2 rounded-md border border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-900/20 px-3 py-2">
            <svg class="h-4 w-4 text-blue-500 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="text-xs">
                <p class="font-semibold text-blue-800 dark:text-blue-300">Data loaded automatically</p>
                <p class="text-blue-700 dark:text-blue-400">
                    This form was prefilled from a <strong>Consolidated Consumable Request</strong>. Review the items, custom signers (including HRGA), and details before saving.
                </p>
            </div>
        </div>
    @endif

    {{-- ERROR ALERT --}}
    @if ($errors->any())
        <div class="mb-3 rounded-md border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-3 py-2">
            <div class="flex items-start gap-2">
                <svg class="h-4 w-4 flex-shrink-0 text-red-500 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/>
                </svg>
                <div class="text-xs">
                    <p class="font-semibold text-red-800 dark:text-red-300">{{ $errors->count() }} validation {{ $errors->count() === 1 ? 'error' : 'errors' }}</p>
                    <ul class="mt-0.5 list-disc list-inside space-y-0.5 text-red-700 dark:text-red-300/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form id="prCreateForm" method="POST" action="{{ route('procurement.store') }}" class="space-y-4">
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
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    General Information
                </h2>
            </div>

            <div class="p-4 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <label for="no" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Reference No.
                            @if($isAdminUser)<span class="text-red-500">*</span>@endif
                        </label>
                        @if($isAdminUser)
                            <input type="text" id="no" name="no"
                                   value="{{ old('no', $prefill['no'] ?? $suggestedNo) }}" required
                                   class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                        @else
                            <input type="text" value="AUTO-GENERATED" disabled
                                   class="w-full h-8 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-xs px-2.5 cursor-not-allowed">
                            <p class="mt-0.5 text-[10px] text-gray-500">PR number will be assigned by Admin during review.</p>
                        @endif
                    </div>

                    <div class="sm:col-span-2">
                        <label for="date" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Date <span class="text-red-500">*</span>
                        </label>
                        <input type="date" id="date" name="date"
                               value="{{ old('date', date('Y-m-d')) }}" required
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>

                    <div class="sm:col-span-3">
                        <label for="department_id" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Division / Department <span class="text-red-500">*</span>
                        </label>
                        <select name="department_id" id="department_id" required
                                class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none @error('department_id') border-red-500 @enderror">
                            <option value="" disabled {{ old('department_id', auth()->user()->department_id ?? '') ? '' : 'selected' }}>— Select Department —</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id', auth()->user()->department_id ?? '') == $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }} ({{ $dept->code ?? '-' }})
                                </option>
                            @endforeach
                        </select>
                        @error('department_id')
                            <p class="mt-0.5 text-[10px] text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-3">
                        <label for="prepared_by" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Prepared By <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="prepared_by" name="prepared_by"
                               value="{{ old('prepared_by', auth()->user()->name) }}" required
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4 relative" id="requesterSearchWrapper">
                        <label for="request_by_search" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Request By <span class="text-red-500">*</span>
                        </label>
                        <input type="hidden" id="requester_user_id" name="requester_user_id" value="{{ $initialRequesterUserId }}">
                        <input type="hidden" id="request_by" name="request_by" value="{{ $initialRequestBy }}">

                        <div class="relative">
                            <input type="text" id="request_by_search"
                                   value="{{ $initialRequestBy }}"
                                   placeholder="Search user name..."
                                   autocomplete="off" required
                                   class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 pr-6 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                            <button type="button" id="request_by_clear" title="Clear"
                                    class="hidden absolute inset-y-0 right-1.5 flex items-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xs">
                                &times;
                            </button>
                        </div>

                        <div id="request_by_dropdown"
                             class="hidden absolute z-30 mt-1 max-h-52 w-full overflow-y-auto rounded-md border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                            @foreach($userList as $u)
                                <button type="button"
                                        class="requester-option w-full px-2.5 py-1.5 text-left text-xs hover:bg-primary-50 dark:hover:bg-gray-700 flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700/60 last:border-b-0"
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
                            <div id="request_by_empty" class="hidden px-2.5 py-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                User not found. The typed name will still be used.
                            </div>
                        </div>
                    </div>

                    <div class="sm:col-span-8">
                        <label for="description" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Description <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="description" name="description"
                               value="{{ old('description', isset($prefill) ? 'Consolidation of Consumable Requests' : '') }}" required
                               placeholder="A short summary of this procurement request"
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>

                {{-- Order Type + Procurement Method --}}
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 pt-1 border-t border-gray-100 dark:border-gray-700/60">
                    <div class="md:col-span-5">
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Order Type <span class="text-red-500">*</span>
                        </label>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                            @foreach ([
                                'new_order'    => 'New Order',
                                'repeat_order' => 'Repeat Order',
                                'goods'        => 'Goods',
                                'services'     => 'Services',
                            ] as $value => $text)
                                <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                                    <input type="radio" name="order_type" value="{{ $value }}"
                                           {{ old('order_type', 'goods') === $value ? 'checked' : '' }}
                                           class="h-3.5 w-3.5 text-primary-600 border-gray-300 focus:ring-primary-500">
                                    <span>{{ $text }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="md:col-span-7">
                        <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                            Procurement Method <span class="text-red-500">*</span>
                        </label>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                            @foreach ([
                                'po'            => 'Purchase Order (PO)',
                                'cash_advance'  => 'Cash Advance',
                                'reimbursement' => 'Reimbursement',
                            ] as $value => $text)
                                <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                                    <input type="radio" name="procurement_method" value="{{ $value }}"
                                           {{ old('procurement_method', 'po') === $value ? 'checked' : '' }}
                                           class="h-3.5 w-3.5 text-primary-600 border-gray-300 focus:ring-primary-500">
                                    <span>{{ $text }}</span>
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
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700">
                <h2 class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Justification
                </h2>
            </div>

            <div class="p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label for="background" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Background <span class="text-red-500">*</span>
                        </label>
                        <textarea id="background" name="background" rows="2" required
                                  placeholder="Why do you want to purchase this?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('background', $prefill['background'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label for="purpose" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Purpose <span class="text-red-500">*</span>
                        </label>
                        <textarea id="purpose" name="purpose" rows="2" required
                                  placeholder="What is the impact? What happens if not purchased?"
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 py-2 resize-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('purpose', $prefill['purpose'] ?? '') }}</textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    {{-- REQUIRED SPEC + DETAIL AND REASON DI BAWAHNYA --}}
                    <div id="requiredSpecSection" class="space-y-2">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">
                                    Required Spec <span class="text-gray-400 font-normal">(optional)</span>
                                </label>
                                <button type="button" onclick="addSpecRow()"
                                        class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    Add Row
                                </button>
                            </div>

                            <div id="specRows" class="space-y-1.5"></div>

                            <textarea id="required_spec" name="required_spec" style="display:none">{{ old('required_spec', $prefill['required_spec'] ?? '') }}</textarea>
                        </div>

                        <div>
                            <label for="detail_and_reason" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                                Detail and Reason <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <textarea id="detail_and_reason" name="detail_and_reason" rows="2"
                                      placeholder="Explain the reason or details for this specification/request..."
                                      class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 py-1.5 resize-y focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('detail_and_reason', $prefill['detail_and_reason'] ?? '') }}</textarea>
                        </div>
                    </div>

                    {{-- VENDOR SUGGESTION --}}
                    <div>
                        <label for="vendor_suggestion" class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1">
                            Vendor Suggestion / Reference Link <span class="text-gray-400 font-normal">(optional)</span>
                        </label>
                        <textarea id="vendor_suggestion" name="vendor_suggestion" rows="2"
                                  placeholder="Example: PT XYZ Indonesia, Monotaro, Shopee link, etc."
                                  class="w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 py-2 resize-y focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">{{ old('vendor_suggestion') }}</textarea>
                        <p class="mt-0.5 text-[10px] text-gray-500">You can suggest a store name or paste a product link as a reference for the Admin.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 3 — ITEM REQUEST
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h2 class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Item Request <span class="text-red-500">*</span>
                </h2>
                @if(!empty($prefill['items']))
                    <span class="text-[11px] text-gray-500">{{ count($prefill['items']) }} item from Consumable Request</span>
                @endif
            </div>

            <div class="p-4 space-y-3">
                @if(!empty($prefill['items']))
                    <div class="space-y-2">
                        @foreach($prefill['items'] as $item)
                            @php $n = 1000 + $loop->index; @endphp
                            <div class="rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 p-2.5">
                                @foreach(['brand', 'type', 'model', 'capacity', 'specs', 'consumable_request_item_id', 'department_id'] as $field)
                                    <input type="hidden" name="items[{{ $n }}][{{ $field }}]" value="{{ $item[$field] ?? '' }}">
                                @endforeach

                                <div class="grid grid-cols-12 gap-2">
                                    <div class="col-span-12 sm:col-span-5">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-0.5">Item Name <span class="text-red-500">*</span></label>
                                        <input type="text" name="items[{{ $n }}][item_name]" value="{{ $item['item_name'] }}" required
                                               class="w-full h-7 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                                    </div>
                                    <div class="col-span-4 sm:col-span-1">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-0.5">Qty <span class="text-red-500">*</span></label>
                                        <input type="number" name="items[{{ $n }}][quantity]" value="{{ $item['quantity'] }}" min="0.01" step="any" required
                                               class="w-full h-7 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                                    </div>
                                    <div class="col-span-4 sm:col-span-1">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-0.5">Unit</label>
                                        <input type="text" name="items[{{ $n }}][unit]" value="{{ $item['unit'] ?? 'Pcs' }}"
                                               class="w-full h-7 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                                    </div>
                                    <div class="col-span-12 sm:col-span-5">
                                        <label class="block text-[10px] font-medium text-gray-500 dark:text-gray-400 mb-0.5">Requirement / Reason</label>
                                        <input type="text" name="items[{{ $n }}][item_requirement_note]" value="{{ $item['item_requirement_note'] ?? '' }}"
                                               class="w-full h-7 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div id="manualItemContainer" class="space-y-2">
                    @if(empty($prefill['items']))
                        <div class="item-row grid grid-cols-12 gap-2 items-end p-2.5 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30">
                            <div class="col-span-12 sm:col-span-8">
                                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Requested Item <span class="text-red-500">*</span></label>
                                <input type="text" name="items[0][item_name]" required class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2.5">
                            </div>
                            <div class="col-span-4 sm:col-span-2">
                                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Qty <span class="text-red-500">*</span></label>
                                <input type="number" min="0.01" step="any" name="items[0][quantity]" value="1" required class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Unit</label>
                                <input type="text" name="items[0][unit]" value="Pcs" class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2">
                            </div>
                            <div class="col-span-4 sm:col-span-1"></div>
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-between pt-1">
                    <button type="button" onclick="addManualItem()" class="inline-flex items-center gap-1.5 text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">
                        + Add Another Item
                    </button>

                    <div class="flex items-center gap-2 flex-1 max-w-md ml-4">
                        <label for="target_purchase" class="text-[11px] font-medium text-gray-600 dark:text-gray-400 whitespace-nowrap">Target to Purchase</label>
                        <input type="text" id="target_purchase" name="target_purchase" value="{{ old('target_purchase') }}"
                               placeholder="Consider the installation schedule"
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    </div>
                </div>
            </div>
        </section>


        {{-- =========================================================
             SECTION 4 — CUSTOM SIGNERS
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Signers / Signatures (Custom) <span class="text-red-500">*</span>
                    </h2>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                        Select the roles required to sign this document (e.g., <strong>HRGA</strong> for Consumable consolidation).
                    </p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="applySignerPreset('consumable')"
                            class="px-2 py-0.5 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Consumable Preset (HRGA)
                    </button>
                    <button type="button" onclick="applySignerPreset('standard')"
                            class="px-2 py-0.5 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Standard Preset
                    </button>
                </div>
            </div>

            <div class="p-4 space-y-3">
                <div>
                    <span class="block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1.5">
                        Include Signers
                    </span>
                    <div class="flex flex-wrap gap-1.5" id="signerRoleChips">
                        @foreach ($availableSignatureRoles as $role)
                            <button type="button"
                                    data-role="{{ $role }}"
                                    onclick="toggleSignerRole('{{ $role }}')"
                                    class="signer-chip inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-[11px] font-medium transition border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-300 hover:border-primary-400">
                                <span class="chip-dot w-1.5 h-1.5 rounded-full bg-gray-300 dark:bg-gray-600"></span>
                                <span>{{ $role }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div id="customSignerRows" class="space-y-1.5"></div>

                <div class="flex flex-wrap items-center gap-2 pt-0.5">
                    <input type="text" id="customRoleInput"
                           placeholder="Add another role (e.g., Dept Head, Legal, Warehouse)..."
                           class="h-8 flex-1 min-w-[200px] rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    <button type="button" onclick="addCustomRoleRow()"
                            class="h-8 px-3 rounded-md border border-primary-500 text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-primary-900/20 text-xs font-semibold transition">
                        + Add Role
                    </button>
                </div>

                <input type="hidden" id="custom_signatures_json" name="custom_signatures_json" value="{{ $initialSignatureJson }}">
                <input type="hidden" id="pic_name" name="pic_name" value="{{ old('pic_name', $prefill['pic_name'] ?? '') }}">
                <input type="hidden" id="ops_manager_name" name="ops_manager_name" value="{{ old('ops_manager_name', $prefill['ops_manager_name'] ?? '') }}">
                <input type="hidden" id="fem_manager_name" name="fem_manager_name" value="{{ old('fem_manager_name', $prefill['fem_manager_name'] ?? '') }}">
                <input type="hidden" id="coo_name" name="coo_name" value="{{ old('coo_name', $prefill['coo_name'] ?? '') }}">
            </div>
        </section>

        {{-- SUBMIT ACTIONS --}}
        <div class="flex items-center justify-end gap-2 pt-1">
            <a href="{{ route('procurement.index') }}"
               class="px-3.5 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                Cancel
            </a>
            <button type="submit"
                    class="px-4 py-1.5 text-xs font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-md shadow-sm transition">
                Submit Procurement Request
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    let manualItemIndex = 1;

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
                <div class="rounded-md border border-dashed border-gray-300 dark:border-gray-600 p-2 text-xs text-gray-500 dark:text-gray-400 text-center">
                    No signers selected yet. Click a role chip above or use a preset button.
                </div>
            `;
            renderSignerChips();
            syncSignerStateToInputs();
            return;
        }

        const requesterName = document.getElementById('request_by')?.value || '';

        container.innerHTML = signerRows.map((row, idx) => {
            const isPic = row.role.trim().toLowerCase() === 'pic';

            // Untuk role PIC: tidak ada dropdown Master Signer, nama otomatis dari Request By
            if (isPic) {
                const picName = requesterName || row.name || '';
                return `
                    <div class="grid grid-cols-12 gap-2 items-center rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-2">
                        <div class="col-span-12 sm:col-span-3">
                            <input type="text"
                                   value="${escapeHtml(row.role)}"
                                   readonly
                                   class="w-full h-8 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-xs font-semibold px-2 cursor-not-allowed">
                        </div>
                        <div class="col-span-12 sm:col-span-8">
                            <input type="text"
                                   value="${escapeHtml(picName)}"
                                   readonly
                                   title="Automatically follows Request By"
                                   placeholder="Auto from Request By"
                                   class="w-full h-8 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-xs px-2 cursor-not-allowed">
                        </div>
                        <div class="col-span-2 sm:col-span-1 flex justify-center">
                            <button type="button" onclick="removeSignerRow(${idx})"
                                    class="p-1 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded transition" title="Remove">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                `;
            }

            const optionsHtml = MASTER_SIGNERS.map((s) => {
                const selected = s.name.toLowerCase() === (row.name || '').toLowerCase() ? 'selected' : '';
                const label = s.position ? `${s.name} — ${s.position}` : s.name;
                return `<option value="${escapeHtml(s.name)}" ${selected}>${escapeHtml(label)}</option>`;
            }).join('');

            return `
                <div class="grid grid-cols-12 gap-2 items-center rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-2">
                    <div class="col-span-12 sm:col-span-3">
                        <input type="text"
                               value="${escapeHtml(row.role)}"
                               oninput="updateSignerRow(${idx}, 'role', this.value)"
                               placeholder="Role / Position"
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs font-semibold px-2">
                    </div>
                    <div class="col-span-12 sm:col-span-4">
                        <select onchange="if (this.value) updateSignerRow(${idx}, 'name', this.value)"
                                class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2">
                            <option value="">— Select Master Signer —</option>
                            ${optionsHtml}
                        </select>
                    </div>
                    <div class="col-span-10 sm:col-span-4">
                        <input type="text"
                               value="${escapeHtml(row.name)}"
                               oninput="updateSignerRow(${idx}, 'name', this.value)"
                               placeholder="Signer name"
                               class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2">
                    </div>
                    <div class="col-span-2 sm:col-span-1 flex justify-center">
                        <button type="button" onclick="removeSignerRow(${idx})"
                                class="p-1 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded transition" title="Remove">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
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
            const reqName = document.getElementById('request_by')?.value || '';
            signerRows.push({
                role,
                name: role.toLowerCase() === 'pic' ? reqName : ''
            });
        }
        input.value = '';
        renderSignerRows();
    }

    function updateSignerRow(index, field, value) {
        if (!signerRows[index]) return;

        // PIC tidak boleh diganti manual namanya
        if (signerRows[index].role.trim().toLowerCase() === 'pic' && field === 'name') {
            return;
        }

        signerRows[index][field] = value;

        // Jika role diubah menjadi PIC, langsung ikuti Request By
        if (field === 'role' && value.trim().toLowerCase() === 'pic') {
            signerRows[index].name = document.getElementById('request_by')?.value || '';
            renderSignerRows();
            return;
        }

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
            name: role === 'PIC' ? reqName : (DEFAULT_ROLE_NAMES[role] || ''),
        }));
        renderSignerRows();
    }

    // PIC selalu mengikuti Request By
    function syncPicWithRequester(newName) {
        const picRow = signerRows.find((r) => r.role.trim().toLowerCase() === 'pic');
        if (picRow) {
            picRow.name = newName || '';
            renderSignerRows();
        } else {
            syncSignerStateToInputs();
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

    function toggleRequiredSpec() {
        const specSection = document.getElementById('requiredSpecSection');
        if (!specSection) return;

        const prefillCount = {{ isset($prefill['items']) ? count($prefill['items']) : 0 }};
        let totalItems = prefillCount;

        if (prefillCount === 0) {
            totalItems = document.querySelectorAll('#manualItemContainer .item-row').length;
        }

        specSection.style.display = totalItems > 1 ? 'none' : 'block';
    }

    function addManualItem() {
        const container = document.getElementById('manualItemContainer');
        if (!container) return;

        const newRow = document.createElement('div');
        newRow.className = 'item-row grid grid-cols-12 gap-2 items-end p-2.5 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30 mt-2';

        newRow.innerHTML = `
            <div class="col-span-12 sm:col-span-5">
                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Requested Item <span class="text-red-500">*</span></label>
                <input type="text" name="items[${manualItemIndex}][item_name]" required class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2.5 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-12 sm:col-span-4">
                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Match Requirement?</label>
                <input type="text" name="items[${manualItemIndex}][item_requirement_note]" class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2.5 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Qty <span class="text-red-500">*</span></label>
                <input type="number" min="0.01" step="any" name="items[${manualItemIndex}][quantity]" value="1" required class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1">
                <label class="block text-[10px] font-medium text-gray-600 dark:text-gray-400 mb-1">Unit</label>
                <input type="text" name="items[${manualItemIndex}][unit]" value="Pcs" class="w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
            </div>
            <div class="col-span-4 sm:col-span-1 flex justify-center pb-0.5">
                <button type="button" onclick="this.closest('.item-row').remove(); toggleRequiredSpec();" class="p-1.5 text-rose-500 hover:bg-rose-50 rounded transition" title="Remove Row">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                </button>
            </div>
        `;

        container.appendChild(newRow);
        manualItemIndex++;
        toggleRequiredSpec();
    }

    // ====== REQUIRED SPEC ======
    const SPEC_LABELS = [
        'Brand', 'Type', 'Model', 'Capacity', 'Frequency', 'Material', 'Dimension',
        'Color', 'Power', 'Voltage', 'Current', 'Weight', 'Size', 'Length', 'Width',
        'Height', 'Thickness', 'Warranty', 'Standard / Certification', 'Origin / Country'
    ];
    const SPEC_CUSTOM = 'Custom (type manually)';

    function specInputClass() {
        return 'w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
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
            '<li data-label="' + l.replace(/"/g, '&quot;') + '" class="spec-item px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-200 hover:bg-primary-50 dark:hover:bg-gray-700 cursor-pointer">' + l + '</li>'
        ).join('');

        if (SPEC_CUSTOM.toLowerCase().includes(q) || q === '' || items.length === 0) {
            html += '<li data-custom="1" class="spec-item px-2.5 py-1.5 text-xs font-medium text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-gray-700 cursor-pointer border-t border-gray-100 dark:border-gray-700">' + SPEC_CUSTOM + '</li>';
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
            text.textContent = 'Custom';
            text.classList.remove('text-gray-400');
            if (!label) custom.focus();
        } else {
            row.dataset.custom = '0';
            row.dataset.label = label || '';
            custom.classList.add('hidden');
            custom.value = '';
            text.textContent = label || '-- Select Label --';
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
        row.className = 'spec-row grid grid-cols-12 gap-1.5 items-start';
        row.dataset.label = '';
        row.dataset.custom = '0';

        row.innerHTML = `
            <div class="col-span-12 sm:col-span-5 relative">
                <button type="button" class="spec-label-btn w-full h-8 flex items-center justify-between gap-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2.5 text-gray-900 dark:text-gray-100 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none">
                    <span class="spec-label-text truncate text-gray-400">-- Select Label --</span>
                    <svg class="w-3.5 h-3.5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <input type="text" placeholder="Type label name..." class="spec-custom-label hidden mt-1 ${specInputClass()}">
                <div class="spec-panel hidden absolute z-30 left-0 top-9 w-60 max-w-[85vw] rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                    <div class="p-1.5">
                        <input type="text" placeholder="Search label..." class="spec-search w-full h-7 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-xs px-2 focus:outline-none focus:border-primary-500">
                    </div>
                    <ul class="spec-list max-h-48 overflow-y-auto pb-1"></ul>
                </div>
            </div>
            <div class="col-span-10 sm:col-span-6">
                <input type="text" placeholder="Value (e.g., 220V)" class="spec-value ${specInputClass()}">
            </div>
            <div class="col-span-2 sm:col-span-1 flex justify-center pt-0.5">
                <button type="button" class="spec-remove p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded transition" title="Remove row">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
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
        renderSignerRows();
        initRequiredSpec();
        toggleRequiredSpec();

        const form = document.getElementById('custom_signatures_json')?.closest('form');
        if (form) {
            form.addEventListener('submit', function () {
                syncSignerStateToInputs();
                syncRequiredSpec();
            });
        }
    });
</script>
@endpush