@extends('layouts.app')

@section('title', 'Create Procurement Request')
@section('page-title', 'New Procurement Request')

@extends('layouts.app')

@section('title', 'Create Procurement Request')
@section('page-title', 'New Procurement Request')

@php
    $userList    = collect($users ?? []);
    $signerList  = collect($signers ?? []);
    $isAdminUser = auth()->user()->hasAnyRole(['Super Admin', 'Admin']);

    // old() menjaga data tetap ada kalau validasi gagal
    $requestIds          = old('consumable_request_ids', $prefill['request_ids'] ?? []);
    $isConsumablePrefill = !empty($requestIds);

    $itemRows = array_values(old('items', !empty($prefill['items']) ? $prefill['items'] : [[]]));

    $initialRequestBy = old('request_by', $prefill['request_by'] ?? auth()->user()->name);
    $initialRequesterUserId = old(
        'requester_user_id',
        $prefill['user_id']
            ?? optional($userList->first(fn ($u) => mb_strtolower(trim($u->name)) === mb_strtolower(trim((string) $initialRequestBy))))->id
            ?? (!$isAdminUser ? auth()->id() : '')
    );

    $masterSigners = $signerList
        ->map(fn ($s) => [
            'name'     => trim((string) ($s->name ?? '')),
            'position' => trim((string) ($s->position ?? $s->title ?? $s->role ?? '')),
        ])
        ->filter(fn ($s) => $s['name'] !== '')
        ->values();

    $findDefaultSigner = function (array $keywords) use ($masterSigners): string {
        $matched = $masterSigners->first(function ($s) use ($keywords) {
            $pos = mb_strtolower($s['position']);
            foreach ($keywords as $kw) {
                // cocokkan per kata, supaya "ga" tidak cocok dengan "keuangan"
                if (preg_match('/(?<![a-z])' . preg_quote($kw, '/') . '(?![a-z])/u', $pos)) return true;
            }
            return false;
        });
        return $matched['name'] ?? '';
    };

    $defaultRoleNames = [
        'HRGA'        => $findDefaultSigner(['hrga', 'hr & ga', 'hrd', 'general affair', 'ga']),
        'PIC'         => $initialRequestBy,
        'Ops Manager' => $findDefaultSigner(['manager operational', 'operational manager', 'ops manager', 'ops. mgr', 'ops mgr']),
        'FEM Manager' => $findDefaultSigner(['fem. mgr', 'fem mgr', 'fem manager', 'fem']),
        'COO'         => $findDefaultSigner(['coo', 'chief operating officer']),
        'Accounting'  => $findDefaultSigner(['accounting', 'finance', 'akuntansi']),
        'CFO'         => $findDefaultSigner(['cfo', 'chief financial officer']),
        'CEO'         => $findDefaultSigner(['ceo', 'director', 'direktur']),
    ];

    $signerPresets = [
        'manual'     => ['PIC', 'Ops Manager', 'FEM Manager', 'COO'],
        'consumable' => ['HRGA', 'PIC', 'Ops Manager'],
    ];

    if (is_array(old('custom_signatures'))) {
        $initialSignatureRows = array_values(old('custom_signatures'));
    } elseif (!empty($prefill['custom_signatures']) && is_array($prefill['custom_signatures'])) {
        $initialSignatureRows = array_values($prefill['custom_signatures']);
    } else {
        $legacyKeys = ['PIC' => 'pic_name', 'Ops Manager' => 'ops_manager_name', 'FEM Manager' => 'fem_manager_name', 'COO' => 'coo_name'];
        $initialSignatureRows = [];
        foreach ($signerPresets[$isConsumablePrefill ? 'consumable' : 'manual'] as $role) {
            $key = $legacyKeys[$role] ?? null;
            $initialSignatureRows[] = [
                'role' => $role,
                'name' => ($key && !empty($prefill[$key])) ? $prefill[$key] : $defaultRoleNames[$role],
            ];
        }
    }

    $input    = 'w-full h-8 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs px-2.5 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 focus:outline-none';
    $area     = str_replace('h-8 ', 'py-2 ', $input) . ' resize-y';
    $label    = 'block text-[11px] font-medium text-gray-600 dark:text-gray-400 mb-1';
    $card     = 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg';
    $cardHead = 'px-4 py-2 border-b border-gray-100 dark:border-gray-700';
    $title    = 'text-xs font-semibold text-gray-700 dark:text-gray-300';
    $req      = '<span class="text-red-500">*</span>';
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 pb-12">

    <div class="mb-4">
        <h1 class="text-base font-semibold text-gray-900 dark:text-white">
            Procurement Request
            <span class="ml-1 text-[11px] font-medium text-gray-500">{{ $isConsumablePrefill ? 'Merged draft' : 'New draft' }}</span>
        </h1>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
            Submit a procurement request for goods or services. Fields marked {!! $req !!} are required.
        </p>
    </div>

    @if($isConsumablePrefill)
        <div class="mb-3 rounded-md border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/20 px-3 py-2 text-xs text-blue-700 dark:text-blue-400">
            Prefilled from a <strong>Consolidated Consumable Request</strong>. Review the items and signers before saving.
        </div>
    @endif

    @if(session('error'))
        <div class="mb-3 rounded-md border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-3 py-2 text-xs text-red-700 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-3 rounded-md border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-3 py-2 text-xs text-red-700 dark:text-red-300">
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $error)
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

        {{-- GENERAL INFORMATION --}}
        <section class="{{ $card }}">
            <div class="{{ $cardHead }}"><h2 class="{{ $title }}">General information</h2></div>

            <div class="p-4 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <label class="{{ $label }}">Reference No.</label>
                        <input type="text" value="DRAFT (auto-generated)" disabled class="{{ $input }} cursor-not-allowed opacity-70">
                        <p class="mt-0.5 text-[10px] text-gray-500">The official number is assigned by Admin during review.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="date" class="{{ $label }}">Date {!! $req !!}</label>
                        <input type="date" id="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="{{ $input }}">
                    </div>
                    <div class="sm:col-span-3">
                        <label for="department_id" class="{{ $label }}">Division / Department {!! $req !!}</label>
                        @php $selectedDept = old('department_id', auth()->user()->department_id ?? ''); @endphp
                        <select name="department_id" id="department_id" required class="{{ $input }}">
                            <option value="" disabled @selected(!$selectedDept)>— Select Department —</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" @selected($selectedDept == $dept->id)>{{ $dept->name }} ({{ $dept->code ?? '-' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label for="prepared_by" class="{{ $label }}">Prepared By {!! $req !!}</label>
                        <input type="text" id="prepared_by" name="prepared_by" value="{{ old('prepared_by', auth()->user()->name) }}" required class="{{ $input }}">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4 relative" id="requesterWrapper">
                        <label for="request_by_search" class="{{ $label }}">Request By {!! $req !!}</label>
                        <input type="hidden" id="requester_user_id" name="requester_user_id" value="{{ $initialRequesterUserId }}">
                        <input type="hidden" id="request_by" name="request_by" value="{{ $initialRequestBy }}">
                        <input type="text" id="request_by_search" value="{{ $initialRequestBy }}" placeholder="Search user name..." autocomplete="off" required class="{{ $input }}">
                        <div id="request_by_dropdown" class="hidden absolute z-30 mt-1 max-h-52 w-full overflow-y-auto rounded-md border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg">
                            @foreach($userList as $u)
                                <button type="button" class="requester-option w-full px-2.5 py-1.5 text-left text-xs flex justify-between gap-2 text-gray-900 dark:text-gray-100 hover:bg-primary-50 dark:hover:bg-gray-700"
                                        data-id="{{ $u->id }}" data-name="{{ $u->name }}" data-dept-id="{{ $u->department_id ?? '' }}"
                                        data-search="{{ mb_strtolower($u->name . ' ' . ($u->department->name ?? '') . ' ' . ($u->email ?? '')) }}">
                                    <span class="truncate">{{ $u->name }}</span>
                                    <span class="text-[10px] text-gray-500">{{ $u->department->name ?? '' }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div class="sm:col-span-8">
                        <label for="description" class="{{ $label }}">Description {!! $req !!}</label>
                        <input type="text" id="description" name="description" required maxlength="255"
                               value="{{ old('description', $isConsumablePrefill ? 'Consolidation of Consumable Requests' : '') }}"
                               placeholder="A short summary of this procurement request" class="{{ $input }}">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1 border-t border-gray-100 dark:border-gray-700">
                    @foreach([
                        'order_type'         => ['Order Type', 'goods', ['new_order' => 'New Order', 'repeat_order' => 'Repeat Order', 'goods' => 'Goods', 'services' => 'Services']],
                        'procurement_method' => ['Procurement Method', 'po', ['po' => 'Purchase Order (PO)', 'cash_advance' => 'Cash Advance', 'reimbursement' => 'Reimbursement']],
                    ] as $field => [$heading, $default, $choices])
                        <div>
                            <span class="{{ $label }}">{{ $heading }} {!! $req !!}</span>
                            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                                @foreach($choices as $value => $text)
                                    <label class="inline-flex items-center gap-1.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                                        <input type="radio" name="{{ $field }}" value="{{ $value }}" @checked(old($field, $default) === $value)>
                                        {{ $text }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- JUSTIFICATION --}}
        <section class="{{ $card }}">
            <div class="{{ $cardHead }}"><h2 class="{{ $title }}">Justification</h2></div>

            <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label for="background" class="{{ $label }}">Background {!! $req !!}</label>
                    <textarea id="background" name="background" rows="2" required placeholder="Why do you want to purchase this?" class="{{ $area }}">{{ old('background', $prefill['background'] ?? '') }}</textarea>
                </div>
                <div>
                    <label for="purpose" class="{{ $label }}">Purpose {!! $req !!}</label>
                    <textarea id="purpose" name="purpose" rows="2" required placeholder="What is the impact? What happens if not purchased?" class="{{ $area }}">{{ old('purpose', $prefill['purpose'] ?? '') }}</textarea>
                </div>

                <div id="requiredSpecSection" class="space-y-2">
                    <div>
                        <div class="flex justify-between">
                            <span class="{{ $label }}">Required Spec (optional)</span>
                            <button type="button" id="addSpecBtn" class="text-[11px] font-semibold text-primary-600">+ Add Row</button>
                        </div>
                        <div id="specRows" class="space-y-1.5"></div>
                        <textarea id="required_spec" name="required_spec" class="hidden">{{ old('required_spec', $prefill['required_spec'] ?? '') }}</textarea>
                        <datalist id="specLabels">
                            @foreach(['Brand', 'Type', 'Model', 'Capacity', 'Frequency', 'Material', 'Dimension', 'Color', 'Power', 'Voltage', 'Current', 'Weight', 'Size', 'Length', 'Width', 'Height', 'Thickness', 'Warranty', 'Standard / Certification', 'Origin / Country'] as $specLabel)
                                <option value="{{ $specLabel }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <div>
                        <label for="detail_and_reason" class="{{ $label }}">Detail and Reason (optional)</label>
                        <textarea id="detail_and_reason" rows="2" placeholder="Explain the reason or details for this specification..." class="{{ $area }}">{{ old('detail_and_reason', $prefill['detail_and_reason'] ?? '') }}</textarea>
                    </div>
                </div>

                <div>
                    <label for="vendor_suggestion" class="{{ $label }}">Vendor Suggestion / Reference Link (optional)</label>
                    <textarea id="vendor_suggestion" name="vendor_suggestion" rows="3" placeholder="PT XYZ Indonesia, Monotaro, Shopee link, etc." class="{{ $area }}">{{ old('vendor_suggestion', $prefill['vendor_suggestion'] ?? '') }}</textarea>
                </div>
            </div>
        </section>

        {{-- ITEM REQUEST --}}
        <section class="{{ $card }}">
            <div class="{{ $cardHead }}"><h2 class="{{ $title }}">Item request {!! $req !!}</h2></div>

            <div class="p-4 space-y-3">
                <div id="itemContainer" class="space-y-2">
                    @foreach($itemRows as $i => $item)
                        <div class="item-row grid grid-cols-12 gap-2 items-end p-2.5 rounded-md border border-gray-200 dark:border-gray-700">
                            @foreach(['brand', 'type', 'model', 'capacity', 'specs', 'consumable_request_item_id', 'department_id'] as $field)
                                <input type="hidden" name="items[{{ $i }}][{{ $field }}]" value="{{ $item[$field] ?? '' }}">
                            @endforeach
                            <div class="col-span-12 sm:col-span-5">
                                <label class="{{ $label }}">Item Name {!! $req !!}</label>
                                <input type="text" name="items[{{ $i }}][item_name]" value="{{ $item['item_name'] ?? '' }}" required maxlength="255" class="{{ $input }}">
                            </div>
                            <div class="col-span-12 sm:col-span-4">
                                <label class="{{ $label }}">Requirement / Reason</label>
                                <input type="text" name="items[{{ $i }}][item_requirement_note]" value="{{ $item['item_requirement_note'] ?? '' }}" class="{{ $input }}">
                            </div>
                            <div class="col-span-5 sm:col-span-1">
                                <label class="{{ $label }}">Qty {!! $req !!}</label>
                                <input type="number" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" min="0.01" step="any" required class="{{ $input }}">
                            </div>
                            <div class="col-span-5 sm:col-span-1">
                                <label class="{{ $label }}">Unit</label>
                                <input type="text" name="items[{{ $i }}][unit]" value="{{ $item['unit'] ?? 'Pcs' }}" class="{{ $input }}">
                            </div>
                            <div class="col-span-2 sm:col-span-1 text-center">
                                <button type="button" class="item-remove h-8 text-rose-500 text-lg" title="Remove row">&times;</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" id="addItemBtn" class="text-xs font-medium text-primary-600">+ Add Another Item</button>
                    <div class="flex items-center gap-2 flex-1 max-w-md">
                        <label for="target_purchase" class="text-[11px] text-gray-600 dark:text-gray-400 whitespace-nowrap">Target to Purchase</label>
                        <input type="text" id="target_purchase" name="target_purchase" value="{{ old('target_purchase', $prefill['target_purchase'] ?? '') }}" placeholder="Consider the installation schedule" class="{{ $input }}">
                    </div>
                </div>
            </div>
        </section>

        {{-- SIGNERS --}}
        <section class="{{ $card }}">
            <div class="{{ $cardHead }} flex flex-wrap items-center justify-between gap-2">
                <h2 class="{{ $title }}">Signers {!! $req !!}</h2>
                <div class="flex gap-1.5">
                    <button type="button" data-preset="manual" class="px-2 py-0.5 text-[11px] rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200">Manual (PIC, Ops, FEM, COO)</button>
                    <button type="button" data-preset="consumable" class="px-2 py-0.5 text-[11px] rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200">Consumable (HRGA, PIC, Ops)</button>
                </div>
            </div>

            <div class="p-4 space-y-3">
                <div class="flex flex-wrap gap-1.5">
                    @foreach(array_keys($defaultRoleNames) as $role)
                        <button type="button" data-role="{{ $role }}" class="signer-chip px-2.5 py-1 rounded-md border text-[11px] font-medium border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300">{{ $role }}</button>
                    @endforeach
                </div>
                <div id="signerRows" class="space-y-1.5"></div>
                <div class="flex gap-2">
                    <input type="text" id="customRoleInput" placeholder="Add custom role (e.g. Dept Head, Legal)..." class="{{ $input }}">
                    <button type="button" id="addRoleBtn" class="h-8 px-3 whitespace-nowrap rounded-md border border-primary-500 text-primary-600 text-xs font-semibold">+ Add Role</button>
                </div>
                <div id="signerFields"></div>
            </div>
        </section>

        {{-- ACTIONS --}}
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
document.addEventListener('DOMContentLoaded', function () {
    const MASTER_SIGNERS = @json($masterSigners);
    const DEFAULT_NAMES  = @json($defaultRoleNames);
    const PRESETS        = @json($signerPresets);
    const INPUT          = @json($input);

    const $ = (id) => document.getElementById(id);
    const form = $('prCreateForm');
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const same = (a, b) => String(a).trim().toLowerCase() === String(b).trim().toLowerCase();
    const requester = () => $('request_by').value;

    /* ── Signers ── */
    let signers = (@json($initialSignatureRows) || [])
        .map((r) => ({ role: String(r.role || '').trim(), name: String(r.name || '').trim() }))
        .filter((r) => r.role !== '');

    function syncSigners() {
        $('signerFields').innerHTML = signers.map((r, i) => {
            if (same(r.role, 'PIC')) r.name = requester();
            return `<input type="hidden" name="custom_signatures[${i}][role]" value="${esc(r.role)}">
                    <input type="hidden" name="custom_signatures[${i}][name]" value="${esc(r.name)}">`;
        }).join('') + [['PIC', 'pic_name'], ['Ops Manager', 'ops_manager_name'], ['FEM Manager', 'fem_manager_name'], ['COO', 'coo_name']]
            .map(([role, field]) => `<input type="hidden" name="${field}" value="${esc(signers.find((r) => same(r.role, role))?.name)}">`)
            .join('');

        document.querySelectorAll('.signer-chip').forEach((chip) => {
            const active = signers.some((r) => same(r.role, chip.dataset.role));
            ['border-primary-500', 'bg-primary-50', 'dark:bg-primary-900/30'].forEach((c) => chip.classList.toggle(c, active));
        });
    }

    function renderSigners() {
        syncSigners();
        $('signerRows').innerHTML = signers.map((r, i) => {
            const isPic = same(r.role, 'PIC');
            const options = MASTER_SIGNERS.map((s) =>
                `<option value="${esc(s.name)}" ${same(s.name, r.name) ? 'selected' : ''}>${esc(s.position ? s.name + ' — ' + s.position : s.name)}</option>`
            ).join('');

            return `<div class="grid grid-cols-12 gap-2 items-center" data-index="${i}">
                <div class="col-span-12 sm:col-span-3"><input type="text" data-field="role" value="${esc(r.role)}" ${isPic ? 'readonly' : ''} class="${INPUT}"></div>
                <div class="col-span-12 sm:col-span-4">${isPic
                    ? '<span class="text-[11px] text-gray-500">Follows Request By</span>'
                    : `<select class="${INPUT}"><option value="">— Select Master Signer —</option>${options}</select>`}</div>
                <div class="col-span-10 sm:col-span-4"><input type="text" data-field="name" value="${esc(r.name)}" ${isPic ? 'readonly' : ''} placeholder="Signer name" class="${INPUT}"></div>
                <div class="col-span-2 sm:col-span-1 text-center"><button type="button" class="signer-remove text-rose-500 text-lg" title="Remove">&times;</button></div>
            </div>`;
        }).join('') || '<p class="text-xs text-gray-500">No signers selected.</p>';
    }

    const rowIndex = (el) => Number(el.closest('[data-index]').dataset.index);

    $('signerRows').addEventListener('input', (e) => {
        if (!e.target.dataset.field) return;
        signers[rowIndex(e.target)][e.target.dataset.field] = e.target.value;
        syncSigners();
    });
    $('signerRows').addEventListener('change', (e) => {
        if (e.target.tagName === 'SELECT' && e.target.value) signers[rowIndex(e.target)].name = e.target.value;
        renderSigners();
    });
    $('signerRows').addEventListener('click', (e) => {
        if (!e.target.classList.contains('signer-remove')) return;
        signers.splice(rowIndex(e.target), 1);
        renderSigners();
    });

    document.querySelectorAll('.signer-chip').forEach((chip) => chip.addEventListener('click', () => {
        const role = chip.dataset.role;
        const i = signers.findIndex((r) => same(r.role, role));
        if (i >= 0) signers.splice(i, 1);
        else signers.push({ role, name: DEFAULT_NAMES[role] || '' });
        renderSigners();
    }));

    document.querySelectorAll('[data-preset]').forEach((btn) => btn.addEventListener('click', () => {
        signers = PRESETS[btn.dataset.preset].map((role) => ({ role, name: DEFAULT_NAMES[role] || '' }));
        renderSigners();
    }));

    function addRole() {
        const role = $('customRoleInput').value.trim();
        if (role && !signers.some((r) => same(r.role, role))) signers.push({ role, name: '' });
        $('customRoleInput').value = '';
        renderSigners();
    }
    $('addRoleBtn').addEventListener('click', addRole);
    $('customRoleInput').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); addRole(); }
    });

    /* ── Request By ── */
    const search = $('request_by_search');
    const dropdown = $('request_by_dropdown');
    const options = Array.from(dropdown.querySelectorAll('.requester-option'));

    function filterUsers() {
        const q = search.value.trim().toLowerCase();
        options.forEach((o) => o.classList.toggle('hidden', !o.dataset.search.includes(q)));
        dropdown.classList.remove('hidden');
    }
    search.addEventListener('focus', () => { search.select(); options.forEach((o) => o.classList.remove('hidden')); dropdown.classList.remove('hidden'); });
    search.addEventListener('input', () => {
        $('request_by').value = search.value;
        $('requester_user_id').value = options.find((o) => same(o.dataset.name, search.value))?.dataset.id || '';
        filterUsers();
        renderSigners();
    });
    options.forEach((o) => o.addEventListener('click', () => {
        search.value = $('request_by').value = o.dataset.name;
        $('requester_user_id').value = o.dataset.id;
        if (o.dataset.deptId) $('department_id').value = o.dataset.deptId;
        dropdown.classList.add('hidden');
        renderSigners();
    }));
    document.addEventListener('click', (e) => {
        if (!$('requesterWrapper').contains(e.target)) dropdown.classList.add('hidden');
    });

    /* ── Items ── */
    const items = $('itemContainer');
    let nextIndex = items.querySelectorAll('.item-row').length;

    function refreshItems() {
        const rows = items.querySelectorAll('.item-row');
        rows.forEach((row) => row.querySelector('.item-remove').classList.toggle('invisible', rows.length === 1));
        $('requiredSpecSection').classList.toggle('hidden', rows.length > 1);
    }
    $('addItemBtn').addEventListener('click', () => {
        const row = items.querySelector('.item-row').cloneNode(true);
        row.querySelectorAll('input').forEach((el) => {
            el.name = el.name.replace(/items\[\d+\]/, `items[${nextIndex}]`);
            el.value = el.name.endsWith('[quantity]') ? 1 : el.name.endsWith('[unit]') ? 'Pcs' : '';
        });
        nextIndex++;
        items.appendChild(row);
        refreshItems();
    });
    items.addEventListener('click', (e) => {
        if (!e.target.classList.contains('item-remove') || items.querySelectorAll('.item-row').length === 1) return;
        e.target.closest('.item-row').remove();
        refreshItems();
    });

    /* ── Required Spec ── */
    const DETAIL = 'Detail and Reason';

    function addSpec(label = '', value = '') {
        const row = document.createElement('div');
        row.className = 'spec-row grid grid-cols-12 gap-1.5';
        row.innerHTML = `
            <div class="col-span-5"><input type="text" list="specLabels" placeholder="Label" value="${esc(label)}" class="spec-label ${INPUT}"></div>
            <div class="col-span-6"><input type="text" placeholder="Value (e.g. 220V)" value="${esc(value)}" class="spec-value ${INPUT}"></div>
            <div class="col-span-1 text-center"><button type="button" class="spec-remove text-rose-500 text-lg" title="Remove row">&times;</button></div>`;
        $('specRows').appendChild(row);
    }
    $('addSpecBtn').addEventListener('click', () => addSpec());
    $('specRows').addEventListener('click', (e) => {
        if (!e.target.classList.contains('spec-remove')) return;
        e.target.closest('.spec-row').remove();
        if (!$('specRows').children.length) addSpec();
    });

    $('required_spec').value.split('\n').map((l) => l.trim()).filter(Boolean).forEach((line) => {
        const m = line.match(/^([^:]{1,40}?)\s*:\s*(.+)$/);
        if (m && m[1] === DETAIL) {
            if (!$('detail_and_reason').value) $('detail_and_reason').value = m[2];
        } else if (m) {
            addSpec(m[1], m[2]);
        } else {
            addSpec('', line);
        }
    });
    if (!$('specRows').children.length) addSpec();

    // Detail and Reason digabung ke required_spec agar ikut tersimpan
    function syncSpec() {
        const lines = [];
        $('specRows').querySelectorAll('.spec-row').forEach((row) => {
            const label = row.querySelector('.spec-label').value.trim();
            const value = row.querySelector('.spec-value').value.trim();
            if (value) lines.push(label ? `${label} : ${value}` : value);
        });
        const detail = $('detail_and_reason').value.replace(/\s*\n\s*/g, ' ').trim();
        if (detail) lines.push(`${DETAIL} : ${detail}`);
        $('required_spec').value = lines.join('\n');
    }

    /* ── Submit ── */
    let submitted = false;
    form.addEventListener('submit', (e) => {
        if (submitted) { e.preventDefault(); return; } // cegah PR dobel
        submitted = true;
        syncSigners();
        syncSpec();
    });
    window.addEventListener('pageshow', () => { submitted = false; });

    renderSigners();
    refreshItems();
});
</script>
@endpush
            </div>
        </div>

        <div id="customSignerRows" class="space-y-1.5"></div>

        <div class="flex flex-wrap items-center gap-2 pt-0.5">
            <input type="text" id="customRoleInput"
                   placeholder="Add custom role if needed (e.g., Dept Head, Legal)..."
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