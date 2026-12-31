@extends('layouts.app')

@section('title', 'Create Procurement Request')
@section('page-title', 'New Procurement Request')

@php
    $userList   = collect($users ?? []);
    $signerList = collect($signers ?? []);
    $isAdminUser = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);

    $requestIds          = old('consumable_request_ids', $prefill['request_ids'] ?? []);
    $isConsumablePrefill = !empty($requestIds);

    $prefillItems = array_values($prefill['items'] ?? []);
    $manualRows   = array_values(old('items', !empty($prefillItems) ? $prefillItems : [[]]));

    $initialRequestBy = old('request_by', $prefill['request_by'] ?? auth()->user()->name);
    $initialRequesterUserId = old(
        'requester_user_id',
        $prefill['user_id']
            ?? optional($userList->first(fn ($u) => mb_strtolower(trim($u->name)) === mb_strtolower(trim((string) $initialRequestBy))))->id
            ?? (!$isAdminUser ? auth()->id() : '')
    );

    $masterSigners = $signerList->map(fn ($s) => [
        'name'     => trim((string) ($s->name ?? '')),
        'position' => trim((string) ($s->position ?? $s->title ?? $s->role ?? '')),
    ])->filter(fn ($s) => $s['name'] !== '')->values();

    $findDefaultSigner = function (array $keywords) use ($masterSigners): string {
        $matched = $masterSigners->first(function ($signer) use ($keywords) {
            $pos = mb_strtolower($signer['position']);
            foreach ($keywords as $kw) {
                // cocok per kata, supaya "ga" tidak cocok dengan "keuangan"
                if (preg_match('/(?<![a-z])' . preg_quote($kw, '/') . '(?![a-z])/u', $pos)) {
                    return true;
                }
            }
            return false;
        });

        return $matched['name'] ?? '';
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
    $sourceRows = is_array(old('custom_signatures'))
        ? old('custom_signatures')
        : (is_array($prefill['custom_signatures'] ?? null) ? $prefill['custom_signatures'] : []);

    foreach ($sourceRows as $row) {
        $role = trim((string) ($row['role'] ?? ''));
        if ($role !== '') {
            $initialSignatureRows[] = ['role' => $role, 'name' => trim((string) ($row['name'] ?? ''))];
        }
    }

    if (empty($initialSignatureRows)) {
        $presetRoles = $isConsumablePrefill
            ? ['HRGA', 'PIC', 'Ops Manager']
            : ['PIC', 'Ops Manager', 'FEM Manager', 'COO'];
        $legacyKeys = ['PIC' => 'pic_name', 'Ops Manager' => 'ops_manager_name', 'FEM Manager' => 'fem_manager_name', 'COO' => 'coo_name'];

        foreach ($presetRoles as $role) {
            $key = $legacyKeys[$role] ?? null;
            $initialSignatureRows[] = [
                'role' => $role,
                'name' => ($key && !empty($prefill[$key])) ? (string) $prefill[$key] : ($defaultRoleNames[$role] ?? ''),
            ];
        }
    }

    $initialSignatureJson = old('custom_signatures_json', json_encode($initialSignatureRows, JSON_UNESCAPED_UNICODE));

    $input = 'w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
    $area  = 'w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 py-2 resize-y focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
    $label = 'block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1';
    $head  = 'text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400';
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
                {{ $isConsumablePrefill ? 'Merged Draft' : 'New Draft' }}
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
    @if($isConsumablePrefill)
        <div class="mb-3 rounded-md border border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-900/20 px-3 py-2 text-xs">
            <p class="font-semibold text-blue-800 dark:text-blue-300">Data loaded automatically</p>
            <p class="text-blue-700 dark:text-blue-400">
                This form was prefilled from a <strong>Consolidated Consumable Request</strong>. Review the items, custom signers (including HRGA), and details before saving.
            </p>
        </div>
    @endif

    {{-- ERROR ALERT --}}
    @if(session('error'))
        <div class="mb-3 rounded-md border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-3 py-2 text-xs text-red-700 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-3 rounded-md border border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-900/20 px-3 py-2 text-xs">
            <p class="font-semibold text-red-800 dark:text-red-300">{{ $errors->count() }} validation {{ $errors->count() === 1 ? 'error' : 'errors' }}</p>
            <ul class="mt-0.5 list-disc list-inside space-y-0.5 text-red-700 dark:text-red-300/90">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="prCreateForm" method="POST" action="{{ route('procurement.store') }}" class="space-y-4">
        @csrf

        @foreach($requestIds as $id)
            <input type="hidden" name="consumable_request_ids[]" value="{{ $id }}">
        @endforeach

        {{-- =========================================================
             SECTION 1 — GENERAL INFORMATION
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700">
                <h2 class="{{ $head }}">General Information</h2>
            </div>

            <div class="p-4 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <label class="{{ $label }}">Reference No.</label>
                        <input type="text" value="AUTO-GENERATED (DRAFT)" disabled
                               class="w-full h-8 rounded-md border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 text-xs px-2.5 cursor-not-allowed">
                        <p class="mt-0.5 text-[10px] text-gray-500">PR number will be assigned by Admin during review.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="date" class="{{ $label }}">Date <span class="text-red-500">*</span></label>
                        <input type="date" id="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="{{ $input }}">
                    </div>

                    <div class="sm:col-span-3">
                        <label for="department_id" class="{{ $label }}">Division / Department <span class="text-red-500">*</span></label>
                        <select name="department_id" id="department_id" required class="{{ $input }}">
                            <option value="" disabled {{ old('department_id', auth()->user()->department_id ?? '') ? '' : 'selected' }}>— Select Department —</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id', auth()->user()->department_id ?? '') == $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }} ({{ $dept->code ?? '-' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-3">
                        <label for="prepared_by" class="{{ $label }}">Prepared By <span class="text-red-500">*</span></label>
                        <input type="text" id="prepared_by" name="prepared_by" value="{{ old('prepared_by', auth()->user()->name) }}" required class="{{ $input }}">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4 relative" id="requesterSearchWrapper">
                        <label for="request_by_search" class="{{ $label }}">Request By <span class="text-red-500">*</span></label>
                        <input type="hidden" id="requester_user_id" name="requester_user_id" value="{{ $initialRequesterUserId }}">
                        <input type="hidden" id="request_by" name="request_by" value="{{ $initialRequestBy }}">

                        <div class="relative">
                            <input type="text" id="request_by_search" value="{{ $initialRequestBy }}"
                                   placeholder="Search user name..." autocomplete="off" required class="{{ $input }} pr-6">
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
                        <label for="description" class="{{ $label }}">Description <span class="text-red-500">*</span></label>
                        <input type="text" id="description" name="description" required maxlength="255"
                               value="{{ old('description', $isConsumablePrefill ? 'Consolidation of Consumable Requests' : '') }}"
                               placeholder="A short summary of this procurement request" class="{{ $input }}">
                    </div>
                </div>

                {{-- Order Type + Procurement Method --}}
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 pt-1 border-t border-gray-100 dark:border-gray-700/60">
                    <div class="md:col-span-5">
                        <label class="{{ $label }}">Order Type <span class="text-red-500">*</span></label>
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
                        <label class="{{ $label }}">Procurement Method <span class="text-red-500">*</span></label>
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
                <h2 class="{{ $head }}">Justification</h2>
            </div>

            <div class="p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label for="background" class="{{ $label }}">Background <span class="text-red-500">*</span></label>
                        <textarea id="background" name="background" rows="2" required
                                  placeholder="Why do you want to purchase this?"
                                  class="{{ $area }}">{{ old('background', $prefill['background'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label for="purpose" class="{{ $label }}">Purpose <span class="text-red-500">*</span></label>
                        <textarea id="purpose" name="purpose" rows="2" required
                                  placeholder="What is the impact? What happens if not purchased?"
                                  class="{{ $area }}">{{ old('purpose', $prefill['purpose'] ?? '') }}</textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    {{-- REQUIRED SPEC + DETAIL AND REASON --}}
                    <div id="requiredSpecSection" class="space-y-2">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">
                                    Required Spec <span class="text-gray-400 font-normal">(optional)</span>
                                </label>
                                <button type="button" onclick="addSpecRow()"
                                        class="text-[11px] font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400">
                                    + Add Row
                                </button>
                            </div>

                            <div id="specRows" class="space-y-1.5"></div>

                            <textarea id="required_spec" name="required_spec" style="display:none">{{ old('required_spec', $prefill['required_spec'] ?? '') }}</textarea>
                        </div>

                        <div>
                            <label for="detail_and_reason" class="{{ $label }}">
                                Detail and Reason <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <textarea id="detail_and_reason" name="detail_and_reason" rows="2"
                                      placeholder="Explain the reason or details for this specification/request..."
                                      class="{{ $area }}">{{ old('detail_and_reason', $prefill['detail_and_reason'] ?? '') }}</textarea>
                        </div>
                    </div>

                    {{-- VENDOR SUGGESTION --}}
                    <div>
                        <label for="vendor_suggestion" class="{{ $label }}">
                            Vendor Suggestion / Reference Link <span class="text-gray-400 font-normal">(optional)</span>
                        </label>
                        <textarea id="vendor_suggestion" name="vendor_suggestion" rows="2"
                                  placeholder="Example: PT XYZ Indonesia, Monotaro, Shopee link, etc."
                                  class="{{ $area }}">{{ old('vendor_suggestion', $prefill['vendor_suggestion'] ?? '') }}</textarea>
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
                <h2 class="{{ $head }}">Item Request <span class="text-red-500">*</span></h2>
                @if(!empty($prefillItems))
                    <span class="text-[11px] text-gray-500">{{ count($prefillItems) }} item from Consumable Request</span>
                @endif
            </div>

            <div class="p-4 space-y-3">
                <div id="manualItemContainer" class="space-y-2">
                    @foreach($manualRows as $i => $item)
                        <div class="item-row grid grid-cols-12 gap-2 items-end p-2.5 border border-gray-200 dark:border-gray-700 rounded-lg bg-gray-50 dark:bg-gray-900/30">
                            @foreach(['brand', 'type', 'model', 'capacity', 'specs', 'consumable_request_item_id', 'department_id'] as $field)
                                <input type="hidden" name="items[{{ $i }}][{{ $field }}]" value="{{ $item[$field] ?? '' }}">
                            @endforeach

                            <div class="col-span-12 sm:col-span-5">
                                <label class="{{ $label }}">Requested Item <span class="text-red-500">*</span></label>
                                <input type="text" name="items[{{ $i }}][item_name]" value="{{ $item['item_name'] ?? '' }}" required class="{{ $input }}">
                            </div>
                            <div class="col-span-12 sm:col-span-4">
                                <label class="{{ $label }}">Requirement / Reason</label>
                                <input type="text" name="items[{{ $i }}][item_requirement_note]" value="{{ $item['item_requirement_note'] ?? '' }}" class="{{ $input }}">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="{{ $label }}">Qty <span class="text-red-500">*</span></label>
                                <input type="number" min="0.01" step="any" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required class="{{ $input }}">
                            </div>
                            <div class="col-span-4 sm:col-span-1">
                                <label class="{{ $label }}">Unit</label>
                                <input type="text" name="items[{{ $i }}][unit]" value="{{ $item['unit'] ?? 'Pcs' }}" class="{{ $input }}">
                            </div>
                            <div class="col-span-4 sm:col-span-1 flex justify-center pb-0.5">
                                <button type="button" onclick="removeItemRow(this)" class="item-remove p-1.5 text-rose-500 hover:bg-rose-50 rounded transition" title="Remove Row">&times;</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <button type="button" onclick="addManualItem()" class="text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">
                        + Add Another Item
                    </button>

                    <div class="flex items-center gap-2 flex-1 max-w-md">
                        <label for="target_purchase" class="text-[11px] font-medium text-gray-600 dark:text-gray-400 whitespace-nowrap">Target to Purchase</label>
                        <input type="text" id="target_purchase" name="target_purchase" value="{{ old('target_purchase', $prefill['target_purchase'] ?? '') }}"
                               placeholder="Consider the installation schedule" class="{{ $input }}">
                    </div>
                </div>
            </div>
        </section>

        {{-- =========================================================
             SECTION 4 — SIGNERS
        ========================================================== --}}
        <section class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg">
            <div class="px-4 py-2 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="{{ $head }}">Signers <span class="text-red-500">*</span></h2>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                        Default signers are pre-filled automatically. Toggle a role chip only when needed.
                    </p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="applySignerPreset('manual')"
                            class="px-2 py-0.5 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Manual (PIC, Ops, FEM, COO)
                    </button>
                    <button type="button" onclick="applySignerPreset('consumable')"
                            class="px-2 py-0.5 text-[11px] font-medium rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Consumable (+ HRGA)
                    </button>
                </div>
            </div>

            <div class="p-4 space-y-3">
                <div>
                    <span class="{{ $label }}">Active Signer Roles</span>
                    <div class="flex flex-wrap gap-1.5" id="signerRoleChips">
                        @foreach ($availableSignatureRoles as $role)
                            <button type="button" data-role="{{ $role }}" onclick="toggleSignerRole(this.dataset.role)"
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
                           placeholder="Add custom role if needed (e.g., Dept Head, Legal)..."
                           class="{{ $input }} flex-1 min-w-[200px]">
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

        {{-- =========================================================
             ACTIONS
        ========================================================== --}}
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('procurement.index') }}" class="h-9 px-4 inline-flex items-center rounded-md border border-gray-300 dark:border-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200">Cancel</a>
            <button type="submit" name="create_mode" value="single" class="h-9 px-4 rounded-md bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold">Save PR 1</button>
            <button type="submit" name="create_mode" value="bundle" class="h-9 px-4 rounded-md border border-primary-600 text-primary-600 dark:text-primary-400 text-xs font-semibold">Save PR 1 + Draft PR 2</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    let manualItemIndex = {{ count($manualRows) }};

    const MASTER_SIGNERS     = @json($masterSigners);
    const DEFAULT_ROLE_NAMES = @json($defaultRoleNames);
    const INPUT_CLASS        = @json($input);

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

    function requesterName() {
        return document.getElementById('request_by')?.value || '';
    }

    function isPicRole(role) {
        return String(role).trim().toLowerCase() === 'pic';
    }

    // ====== SIGNERS ======
    function syncSignerStateToInputs() {
        signerRows.forEach((row) => {
            if (isPicRole(row.role)) row.name = requesterName();
        });

        const jsonEl = document.getElementById('custom_signatures_json');
        jsonEl.value = JSON.stringify(signerRows);

        const legacyMap = {
            'PIC': 'pic_name',
            'Ops Manager': 'ops_manager_name',
            'FEM Manager': 'fem_manager_name',
            'COO': 'coo_name',
        };
        Object.entries(legacyMap).forEach(([role, inputId]) => {
            const found = signerRows.find((r) => r.role.toLowerCase() === role.toLowerCase());
            document.getElementById(inputId).value = found ? found.name : '';
        });

        const form = document.getElementById('prCreateForm');
        form.querySelectorAll('input[data-custom-sig-field="1"]').forEach((n) => n.remove());
        signerRows.forEach((row, idx) => {
            ['role', 'name'].forEach((key) => {
                const el = document.createElement('input');
                el.type = 'hidden';
                el.name = `custom_signatures[${idx}][${key}]`;
                el.value = row[key];
                el.setAttribute('data-custom-sig-field', '1');
                form.appendChild(el);
            });
        });
    }

    function renderSignerChips() {
        document.querySelectorAll('#signerRoleChips .signer-chip').forEach((chip) => {
            const role = chip.getAttribute('data-role') || '';
            const active = signerRows.some((r) => r.role.toLowerCase() === role.toLowerCase());
            const dot = chip.querySelector('.chip-dot');

            ['border-primary-500', 'bg-primary-50', 'text-primary-700', 'dark:bg-primary-900/30', 'dark:text-primary-300']
                .forEach((c) => chip.classList.toggle(c, active));

            if (dot) {
                dot.classList.toggle('bg-primary-500', active);
                dot.classList.toggle('bg-gray-300', !active);
                dot.classList.toggle('dark:bg-gray-600', !active);
            }
        });
    }

    function renderSignerRows() {
        const container = document.getElementById('customSignerRows');
        syncSignerStateToInputs();
        renderSignerChips();

        if (signerRows.length === 0) {
            container.innerHTML = `
                <div class="rounded-md border border-dashed border-gray-300 dark:border-gray-600 p-2 text-xs text-gray-500 dark:text-gray-400 text-center">
                    No signers selected yet. Click a role chip above or use a preset button.
                </div>
            `;
            return;
        }

        container.innerHTML = signerRows.map((row, idx) => {
            const isPic = isPicRole(row.role);
            const removeBtn = `
                <div class="col-span-2 sm:col-span-1 flex justify-center">
                    <button type="button" onclick="removeSignerRow(${idx})"
                            class="p-1 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded transition" title="Remove">&times;</button>
                </div>
            `;
            const wrapClass = 'grid grid-cols-12 gap-2 items-center rounded-md border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-2';

            if (isPic) {
                return `
                    <div class="${wrapClass}">
                        <div class="col-span-12 sm:col-span-3">
                            <input type="text" value="${escapeHtml(row.role)}" readonly class="${INPUT_CLASS} font-semibold cursor-not-allowed">
                        </div>
                        <div class="col-span-10 sm:col-span-8">
                            <input type="text" value="${escapeHtml(row.name)}" readonly title="Automatically follows Request By"
                                   placeholder="Auto from Request By" class="${INPUT_CLASS} cursor-not-allowed">
                        </div>
                        ${removeBtn}
                    </div>
                `;
            }

            const optionsHtml = MASTER_SIGNERS.map((s) => {
                const selected = s.name.toLowerCase() === (row.name || '').toLowerCase() ? 'selected' : '';
                const label = s.position ? `${s.name} — ${s.position}` : s.name;
                return `<option value="${escapeHtml(s.name)}" ${selected}>${escapeHtml(label)}</option>`;
            }).join('');

            return `
                <div class="${wrapClass}">
                    <div class="col-span-12 sm:col-span-3">
                        <input type="text" value="${escapeHtml(row.role)}"
                               oninput="updateSignerRow(${idx}, 'role', this.value)"
                               onchange="renderSignerRows()"
                               placeholder="Role / Position" class="${INPUT_CLASS} font-semibold">
                    </div>
                    <div class="col-span-12 sm:col-span-4">
                        <select onchange="if (this.value) { updateSignerRow(${idx}, 'name', this.value); renderSignerRows(); }" class="${INPUT_CLASS}">
                            <option value="">— Select Master Signer —</option>
                            ${optionsHtml}
                        </select>
                    </div>
                    <div class="col-span-10 sm:col-span-4">
                        <input type="text" value="${escapeHtml(row.name)}"
                               oninput="updateSignerRow(${idx}, 'name', this.value)"
                               placeholder="Signer name" class="${INPUT_CLASS}">
                    </div>
                    ${removeBtn}
                </div>
            `;
        }).join('');
    }

    function toggleSignerRole(role) {
        const idx = signerRows.findIndex((r) => r.role.toLowerCase() === role.toLowerCase());
        if (idx >= 0) {
            signerRows.splice(idx, 1);
        } else {
            signerRows.push({ role, name: DEFAULT_ROLE_NAMES[role] || '' });
        }
        renderSignerRows();
    }

    function addCustomRoleRow() {
        const input = document.getElementById('customRoleInput');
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
        const roles = preset === 'consumable'
            ? ['HRGA', 'PIC', 'Ops Manager']
            : ['PIC', 'Ops Manager', 'FEM Manager', 'COO'];

        signerRows = roles.map((role) => ({ role, name: DEFAULT_ROLE_NAMES[role] || '' }));
        renderSignerRows();
    }

    // ====== REQUEST BY ======
    function initRequesterSearchSelect() {
        const wrapper     = document.getElementById('requesterSearchWrapper');
        const searchInput = document.getElementById('request_by_search');
        const userIdInput = document.getElementById('requester_user_id');
        const reqByInput  = document.getElementById('request_by');
        const dropdown    = document.getElementById('request_by_dropdown');
        const clearBtn    = document.getElementById('request_by_clear');
        const emptyState  = document.getElementById('request_by_empty');
        const options     = Array.from(dropdown.querySelectorAll('.requester-option'));
        const deptSelect  = document.getElementById('department_id');

        function toggleClear() {
            clearBtn.classList.toggle('hidden', searchInput.value.trim() === '');
        }

        function openMenu(keyword) {
            const q = keyword.trim().toLowerCase();
            let visible = 0;
            options.forEach((opt) => {
                const matched = q === '' || (opt.dataset.search || '').includes(q);
                opt.classList.toggle('hidden', !matched);
                if (matched) visible++;
            });
            emptyState.classList.toggle('hidden', visible > 0);
            dropdown.classList.remove('hidden');
        }

        searchInput.addEventListener('focus', () => {
            searchInput.select();
            openMenu('');
        });

        searchInput.addEventListener('input', function () {
            const val = this.value;
            reqByInput.value = val;
            const exact = options.find((o) => (o.dataset.name || '').trim().toLowerCase() === val.trim().toLowerCase());
            userIdInput.value = exact ? exact.dataset.id : '';
            renderSignerRows();
            toggleClear();
            openMenu(val);
        });

        options.forEach((opt) => {
            opt.addEventListener('click', function () {
                userIdInput.value = this.dataset.id || '';
                reqByInput.value  = this.dataset.name || '';
                searchInput.value = this.dataset.name || '';
                if (this.dataset.deptId) deptSelect.value = this.dataset.deptId;
                renderSignerRows();
                toggleClear();
                dropdown.classList.add('hidden');
            });
        });

        clearBtn.addEventListener('click', function () {
            userIdInput.value = '';
            reqByInput.value  = '';
            searchInput.value = '';
            renderSignerRows();
            toggleClear();
            searchInput.focus();
        });

        document.addEventListener('click', function (e) {
            if (!wrapper.contains(e.target)) dropdown.classList.add('hidden');
        });

        toggleClear();
    }

    // ====== ITEMS ======
    function itemRowElements() {
        return document.querySelectorAll('#manualItemContainer .item-row');
    }

    function toggleRequiredSpec() {
        const rows = itemRowElements();
        document.getElementById('requiredSpecSection').style.display = rows.length > 1 ? 'none' : 'block';
        rows.forEach((row) => {
            row.querySelector('.item-remove').style.visibility = rows.length > 1 ? 'visible' : 'hidden';
        });
    }

    function addManualItem() {
        const newRow = itemRowElements()[0].cloneNode(true);
        newRow.querySelectorAll('input').forEach((el) => {
            el.name = el.name.replace(/items\[\d+\]/, `items[${manualItemIndex}]`);
            el.value = el.name.endsWith('[quantity]') ? '1' : (el.name.endsWith('[unit]') ? 'Pcs' : '');
        });
        manualItemIndex++;
        document.getElementById('manualItemContainer').appendChild(newRow);
        toggleRequiredSpec();
    }

    function removeItemRow(button) {
        if (itemRowElements().length === 1) return;
        button.closest('.item-row').remove();
        toggleRequiredSpec();
    }

    // ====== REQUIRED SPEC ======
    const SPEC_LABELS = [
        'Brand', 'Type', 'Model', 'Capacity', 'Frequency', 'Material', 'Dimension',
        'Color', 'Power', 'Voltage', 'Current', 'Weight', 'Size', 'Length', 'Width',
        'Height', 'Thickness', 'Warranty', 'Standard / Certification', 'Origin / Country'
    ];
    const SPEC_CUSTOM = 'Custom (type manually)';
    const DETAIL_LABEL = 'Detail and Reason';

    function getRowLabel(row) {
        if (row.dataset.custom === '1') {
            return row.querySelector('.spec-custom-label').value.trim();
        }
        return row.dataset.label || '';
    }

    // Detail and Reason digabung ke required_spec agar ikut tersimpan
    function syncRequiredSpec() {
        const lines = [];
        document.querySelectorAll('#specRows .spec-row').forEach((row) => {
            const label = getRowLabel(row);
            const value = row.querySelector('.spec-value').value.trim();
            if (value) lines.push(label ? `${label} : ${value}` : value);
        });
        const detail = document.getElementById('detail_and_reason').value.replace(/\s*\n\s*/g, ' ').trim();
        if (detail) lines.push(`${DETAIL_LABEL} : ${detail}`);
        document.getElementById('required_spec').value = lines.join('\n');
    }

    function renderSpecList(row) {
        const list = row.querySelector('.spec-list');
        const q = row.querySelector('.spec-search').value.trim().toLowerCase();

        const used = Array.from(document.querySelectorAll('#specRows .spec-row'))
            .filter((r) => r !== row && r.dataset.custom !== '1' && r.dataset.label)
            .map((r) => r.dataset.label);

        const items = SPEC_LABELS.filter((l) => !used.includes(l) && l.toLowerCase().includes(q));
        const itemClass = 'spec-item px-2.5 py-1.5 text-xs hover:bg-primary-50 dark:hover:bg-gray-700 cursor-pointer';

        list.innerHTML = items.map((l) =>
            `<li data-label="${escapeHtml(l)}" class="${itemClass} text-gray-700 dark:text-gray-200">${escapeHtml(l)}</li>`
        ).join('') +
            `<li data-custom="1" class="${itemClass} font-medium text-primary-600 dark:text-primary-400 border-t border-gray-100 dark:border-gray-700">${SPEC_CUSTOM}</li>`;
    }

    function setRowLabel(row, label, isCustom) {
        const text = row.querySelector('.spec-label-text');
        const custom = row.querySelector('.spec-custom-label');

        row.dataset.custom = isCustom ? '1' : '0';
        row.dataset.label = isCustom ? '' : (label || '');
        custom.classList.toggle('hidden', !isCustom);
        custom.value = isCustom ? (label || '') : '';
        text.textContent = isCustom ? 'Custom' : (label || '-- Select Label --');
        text.classList.toggle('text-gray-400', !isCustom && !label);

        if (isCustom && !label) custom.focus();
    }

    function closeAllSpecPanels() {
        document.querySelectorAll('#specRows .spec-panel').forEach((p) => p.classList.add('hidden'));
    }

    function addSpecRow(label = '', value = '') {
        const row = document.createElement('div');
        row.className = 'spec-row grid grid-cols-12 gap-1.5 items-start';
        row.dataset.label = '';
        row.dataset.custom = '0';

        row.innerHTML = `
            <div class="col-span-12 sm:col-span-5 relative">
                <button type="button" class="spec-label-btn ${INPUT_CLASS} flex items-center justify-between gap-1.5">
                    <span class="spec-label-text truncate text-gray-400">-- Select Label --</span>
                    <span class="text-gray-400">&#9662;</span>
                </button>
                <input type="text" placeholder="Type label name..." class="spec-custom-label hidden mt-1 ${INPUT_CLASS}">
                <div class="spec-panel hidden absolute z-30 left-0 top-9 w-60 max-w-[85vw] rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                    <div class="p-1.5">
                        <input type="text" placeholder="Search label..." class="spec-search ${INPUT_CLASS}">
                    </div>
                    <ul class="spec-list max-h-48 overflow-y-auto pb-1"></ul>
                </div>
            </div>
            <div class="col-span-10 sm:col-span-6">
                <input type="text" placeholder="Value (e.g., 220V)" class="spec-value ${INPUT_CLASS}">
            </div>
            <div class="col-span-2 sm:col-span-1 flex justify-center pt-0.5">
                <button type="button" class="spec-remove p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded transition" title="Remove row">&times;</button>
            </div>
        `;

        document.getElementById('specRows').appendChild(row);

        const panel  = row.querySelector('.spec-panel');
        const search = row.querySelector('.spec-search');
        const valEl  = row.querySelector('.spec-value');

        row.querySelector('.spec-label-btn').addEventListener('click', function (e) {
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
        search.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
        });

        row.querySelector('.spec-list').addEventListener('click', function (e) {
            const li = e.target.closest('.spec-item');
            if (!li) return;
            panel.classList.add('hidden');
            if (li.dataset.custom === '1') {
                setRowLabel(row, '', true);
            } else {
                setRowLabel(row, li.dataset.label, false);
                valEl.focus();
            }
        });

        row.querySelector('.spec-remove').addEventListener('click', function () {
            row.remove();
            if (!document.querySelector('#specRows .spec-row')) addSpecRow();
        });

        if (label) setRowLabel(row, label, !SPEC_LABELS.includes(label));
        if (value) valEl.value = value;
    }

    function initRequiredSpec() {
        const detailEl = document.getElementById('detail_and_reason');
        const raw = document.getElementById('required_spec').value.split('\n').map((l) => l.trim()).filter(Boolean);

        raw.forEach((line) => {
            const m = line.match(/^([^:]{1,40}?)\s*:\s*(.+)$/);
            if (m && m[1] === DETAIL_LABEL) {
                if (!detailEl.value) detailEl.value = m[2];
            } else if (m) {
                addSpecRow(m[1].trim(), m[2].trim());
            } else {
                addSpecRow('', line);
            }
        });

        if (!document.querySelector('#specRows .spec-row')) addSpecRow();
        document.addEventListener('click', closeAllSpecPanels);
    }

    // ====== INIT ======
    document.addEventListener('DOMContentLoaded', function () {
        initRequesterSearchSelect();
        renderSignerRows();
        initRequiredSpec();
        toggleRequiredSpec();

        document.getElementById('customRoleInput').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addCustomRoleRow();
            }
        });

        let submitted = false;
        document.getElementById('prCreateForm').addEventListener('submit', function (e) {
            if (submitted) {
                e.preventDefault(); // cegah PR dobel
                return;
            }
            submitted = true;
            syncSignerStateToInputs();
            syncRequiredSpec();
        });
        window.addEventListener('pageshow', () => { submitted = false; });
    });
</script>
@endpush