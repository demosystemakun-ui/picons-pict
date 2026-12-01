@extends('layouts.app')

@section('title', 'Consumable Request Detail')
@section('page-title', 'Consumable Request Detail')

@php
    $statusMap = [
        'pending'    => ['label' => 'Pending',    'classes' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'],
        'approved'   => ['label' => 'Approved',   'classes' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'],
        'rejected'   => ['label' => 'Rejected',   'classes' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300'],
        'revision'   => ['label' => 'Revision',   'classes' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300'],
        'pr_created' => ['label' => 'PR Created', 'classes' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300'],
    ];
    $currentStatus = $statusMap[$consumableRequest->status] ?? [
        'label'   => ucfirst((string) $consumableRequest->status),
        'classes' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
    ];

    $authUser = auth()->user();
    $canEditRequest = $authUser && (
        $authUser->hasRole('Super Admin')
        || $authUser->hasRole('Admin Utama')
        || ($authUser->hasRole('Admin Departemen') && optional($consumableRequest->user)->department_id === $authUser->department_id)
        || ($consumableRequest->user_id === $authUser->id && $consumableRequest->status === 'revision')
    );
@endphp

@section('content')
<div class="max-w-6xl mx-auto space-y-6 pb-12 pt-4 px-4">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm text-emerald-800 dark:border-emerald-900/50 dark:bg-emerald-900/20 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs sm:text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if (!empty($consumableRequest->revision_note))
        <div class="rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-xs sm:text-sm text-orange-800 dark:border-orange-900/50 dark:bg-orange-900/20 dark:text-orange-300">
            <span class="font-semibold">Catatan Revisi:</span> {{ $consumableRequest->revision_note }}
        </div>
    @endif

    {{-- Header Card --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 sm:p-5 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <a href="{{ route('consumable-requests.index') }}"
               class="mt-0.5 inline-flex items-center justify-center w-8 h-8 rounded-lg border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors shrink-0">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white">
                        #{{ $consumableRequest->id }} — {{ $consumableRequest->subject }}
                    </h1>
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $currentStatus['classes'] }}">
                        {{ $currentStatus['label'] }}
                    </span>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                    {{ \Carbon\Carbon::parse($consumableRequest->date)->format('d M Y') }}
                    · {{ $consumableRequest->items->count() }} item
                    · Request by {{ $consumableRequest->request_by ?: (optional($consumableRequest->user)->name ?? '-') }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('consumable-requests.print', $consumableRequest) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                Print
            </a>

            <a href="{{ route('consumable-requests.pdf', $consumableRequest) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                PDF
            </a>

            @if ($canEditRequest)
                <button type="button"
                        onclick="openEditRequestModal()"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm transition-colors">
                    Edit
                </button>
            @endif
        </div>
    </div>

    {{-- Content Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Document Info --}}
        <div class="lg:col-span-4 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 shadow-sm space-y-4">
            <h2 class="text-[11px] font-bold tracking-wider text-gray-400 uppercase">Informasi Dokumen</h2>

            <div>
                <p class="text-xs text-gray-400">Document ID</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white mt-0.5">#{{ $consumableRequest->id }}</p>
            </div>

            <div>
                <p class="text-xs text-gray-400">Tanggal Request</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white mt-0.5">
                    {{ \Carbon\Carbon::parse($consumableRequest->date)->format('d F Y') }}
                </p>
            </div>

            <div>
                <p class="text-xs text-gray-400">Request By</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white mt-0.5">
                    {{ $consumableRequest->request_by ?: '-' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-gray-400">Approved By</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white mt-0.5">
                    {{ $consumableRequest->approved_by ?: '-' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-gray-400">Verified By</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white mt-0.5">
                    {{ $consumableRequest->verified_by ?: '-' }}
                </p>
            </div>

            @if (!empty($consumableRequest->general_note))
                <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                    <p class="text-xs text-gray-400">General Note</p>
                    <p class="text-xs sm:text-sm text-gray-700 dark:text-gray-300 mt-0.5">{{ $consumableRequest->general_note }}</p>
                </div>
            @endif
        </div>

        {{-- Items List --}}
        <div class="lg:col-span-8 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach ($consumableRequest->items as $idx => $item)
                    <div class="p-4 sm:p-5 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <span class="text-xs font-medium text-gray-400 pt-0.5">{{ $idx + 1 }}</span>
                                <div>
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $item->item_name }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        Brand: {{ $item->brand ?: '-' }}
                                        · Type: {{ $item->type ?: '-' }}
                                        · Model: {{ $item->model ?: '-' }}
                                        · Capacity: {{ $item->capacity ?: '-' }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-4 pl-6 sm:pl-0">
                                <div class="text-right">
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $item->quantity }}</span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $item->unit }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pl-6 text-xs pt-1">
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">1. Alasan Pembelian</p>
                                <p class="text-gray-700 dark:text-gray-300 mt-0.5">{{ $item->purpose_1 ?: '-' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">2. Proses / Aktivitas</p>
                                <p class="text-gray-700 dark:text-gray-300 mt-0.5">{{ $item->purpose_2 ?: '-' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">3. Efisiensi Operasional</p>
                                <p class="text-gray-700 dark:text-gray-300 mt-0.5">{{ $item->purpose_3 ?: '-' }}</p>
                            </div>
                        </div>

                        @if (!empty($item->specs))
                            <div class="pl-6 text-xs text-gray-600 dark:text-gray-400">
                                <span class="font-semibold text-gray-500 dark:text-gray-400">Specs:</span>
                                <span class="whitespace-pre-line">{{ $item->specs }}</span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

{{-- EDIT REQUEST MODAL WITH BACKDROP BLUR --}}
@if ($canEditRequest)
    <div id="editRequestModal"
         class="fixed inset-0 z-50 hidden overflow-y-auto"
         aria-labelledby="editRequestModalTitle"
         role="dialog"
         aria-modal="true">
        <div id="editRequestBackdrop"
             onclick="closeEditRequestModal()"
             class="fixed inset-0 bg-gray-950/60 backdrop-blur-sm transition-opacity"></div>

        <div class="relative min-h-screen flex items-center justify-center p-4 sm:p-6 pointer-events-none">
            <div class="pointer-events-auto relative w-full max-w-4xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shrink-0">
                    <div>
                        <h3 id="editRequestModalTitle" class="text-sm sm:text-base font-semibold text-gray-900 dark:text-white">
                            Edit Consumable Request #{{ str_pad($consumableRequest->id, 4, '0', STR_PAD_LEFT) }}
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                            Perbarui detail pengajuan, item, maupun penandatangan langsung dari halaman detail.
                        </p>
                    </div>
                    <button type="button"
                            onclick="closeEditRequestModal()"
                            aria-label="Tutup modal"
                            class="rounded-lg p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto flex-1 bg-gray-50/40 dark:bg-gray-900/20">
                    @include('consumable-requests._form', ['consumableRequest' => $consumableRequest])
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
let modalItemIndex = 0;

const EDIT_SPEC_LABELS = [
    'No load speed', 'Drill receptacle', 'Max Impact Rate', 'Weight',
    'Warranty', 'Voltage', 'Frequency', 'Material', 'Dimension',
    'Color', 'Power', 'Capacity', 'Size', 'Type',
];

function escapeEditAttr(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function syncSignerInput(selectEl, targetInputId) {
    const inputEl = document.getElementById(targetInputId);
    if (!inputEl) return;

    if (selectEl.value) {
        inputEl.value = selectEl.value;
    }
}

function initModalSignerSync() {
    ['request_by', 'approved_by', 'verified_by'].forEach((fieldId) => {
        const inputEl = document.getElementById(fieldId);
        const selectEl = document.getElementById(`${fieldId}_select`);
        if (!inputEl || !selectEl) return;

        inputEl.addEventListener('input', function () {
            const matched = Array.from(selectEl.options).some(
                (opt) => opt.value !== '' && opt.value === inputEl.value
            );
            if (!matched) {
                selectEl.value = '';
            }
        });
    });
}

function updateModalRowNumbers() {
    document.querySelectorAll('#editRequestModal #itemsContainer .item-card').forEach((card, index) => {
        const el = card.querySelector('.row-number');
        if (el) el.textContent = index + 1;
    });
}

function addSpecRow(btn, label = '', value = '') {
    const container = btn.closest('.specs-header').nextElementSibling;
    if (!container || !container.classList.contains('specs-container')) return;

    const itemIdx = container.dataset.itemIndex;

    const optionsHtml = EDIT_SPEC_LABELS.map(opt => {
        const selected = (opt === label) ? 'selected' : '';
        return `<option value="${escapeEditAttr(opt)}" ${selected}>${escapeEditAttr(opt)}</option>`;
    }).join('');

    const isCustom = Boolean(label) && !EDIT_SPEC_LABELS.includes(label);

    const row = document.createElement('div');
    row.className = 'spec-row flex flex-col sm:flex-row sm:items-center gap-2';

    row.innerHTML = `
        <select onchange="handleSpecLabelChange(this)"
                class="shrink-0 w-full sm:w-44 rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-2 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 transition-colors">
            <option value="" ${!label ? 'selected' : ''} disabled>-- Select Label --</option>
            ${optionsHtml}
            <option value="__custom__" ${isCustom ? 'selected' : ''}>+ Other...</option>
        </select>

        <input type="text"
               name="items[${itemIdx}][spec_labels][]"
               value="${isCustom ? escapeEditAttr(label) : ''}"
               placeholder="Custom label..."
               data-role="custom-label"
               class="${isCustom ? '' : 'hidden'} shrink-0 w-full sm:w-44 rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 transition-colors">

        <div class="flex items-center gap-2 flex-1">
            <input type="text"
                   name="items[${itemIdx}][spec_values][]"
                   value="${escapeEditAttr(value)}"
                   placeholder="Value (e.g. 220V)"
                   class="flex-1 rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 transition-colors">

            <button type="button"
                    onclick="this.closest('.spec-row').remove(); refreshSpecDropdowns(this.closest('.item-card'))"
                    class="shrink-0 w-8 h-8 inline-flex items-center justify-center rounded-lg text-red-400 hover:text-red-600 dark:hover:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/30 transition">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    `;
    container.appendChild(row);
    refreshSpecDropdowns(container.closest('.item-card'));
}

function handleSpecLabelChange(selectEl) {
    const row = selectEl.closest('.spec-row');
    const customInput = row.querySelector('[data-role="custom-label"]');

    if (selectEl.value === '__custom__') {
        customInput.classList.remove('hidden');
        customInput.value = '';
        customInput.focus();
    } else {
        customInput.classList.add('hidden');
        customInput.value = '';
    }

    refreshSpecDropdowns(selectEl.closest('.item-card'));
}

function refreshSpecDropdowns(itemCard) {
    if (!itemCard) return;

    const allRows = itemCard.querySelectorAll('.spec-row');
    const usedLabels = new Set();

    allRows.forEach(row => {
        const select = row.querySelector('select');
        if (select && select.value && select.value !== '__custom__' && select.value !== '') {
            usedLabels.add(select.value);
        }
    });

    allRows.forEach(row => {
        const select = row.querySelector('select');
        if (!select) return;

        const currentValue = select.value;

        Array.from(select.options).forEach(opt => {
            if (opt.value === '' || opt.value === '__custom__') return;

            const shouldHide = usedLabels.has(opt.value) && opt.value !== currentValue;
            opt.hidden = shouldHide;
            opt.disabled = shouldHide;
        });
    });
}

function parseEditSpecsString(specsText) {
    if (!specsText || typeof specsText !== 'string') return [];

    return specsText
        .split(/\r?\n|;/)
        .map(line => line.trim())
        .filter(Boolean)
        .map(line => {
            const colonIdx = line.indexOf(':');
            if (colonIdx > -1) {
                return {
                    label: line.slice(0, colonIdx).trim(),
                    value: line.slice(colonIdx + 1).trim(),
                };
            }
            return { label: '', value: line };
        });
}

function addItemRow(data = null) {
    const container = document.querySelector('#editRequestModal #itemsContainer');
    if (!container) return;

    const currentIdx = modalItemIndex;
    const itemName = data ? (data.item_name ?? '') : '';
    const brand = data ? (data.brand ?? '') : '';
    const type = data ? (data.type ?? '') : '';
    const model = data ? (data.model ?? '') : '';
    const capacity = data ? (data.capacity ?? '') : '';
    const quantity = data ? (data.quantity ?? 1) : 1;
    const unit = data ? (data.unit ?? 'Pcs') : 'Pcs';
    const purpose1 = data ? (data.purpose_1 ?? '') : '';
    const purpose2 = data ? (data.purpose_2 ?? '') : '';
    const purpose3 = data ? (data.purpose_3 ?? '') : '';
    const existingPicture = data ? (data.existing_picture ?? '') : '';
    const uploadLabel = existingPicture ? 'Replace / Upload' : 'Upload';

    const div = document.createElement('div');
    div.className = 'item-card bg-white dark:bg-gray-900/40 rounded-xl border border-gray-200 dark:border-gray-700 p-3 sm:p-4 relative';

    div.innerHTML = `
        <input type="hidden" name="items[${currentIdx}][existing_picture]" value="${escapeEditAttr(existingPicture)}">

        <div class="flex items-center justify-between mb-3 sm:mb-4">
            <div class="flex items-center gap-2">
                <span class="row-number inline-flex items-center justify-center w-7 h-7 rounded-full bg-primary-100 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300 text-xs font-bold"></span>
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Item</span>
            </div>
            <button type="button" onclick="removeModalItemRow(this)"
                    class="text-red-400 hover:text-red-600 dark:hover:text-red-300 transition-colors p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-900/30 inline-flex">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
            </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
            <div class="md:col-span-2">
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">
                    Item Name <span class="text-red-500">*</span>
                </label>
                <input type="text" name="items[${currentIdx}][item_name]" value="${escapeEditAttr(itemName)}" required
                       placeholder="e.g. Electric Impact Drill"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Brand</label>
                <input type="text" name="items[${currentIdx}][brand]" value="${escapeEditAttr(brand)}" placeholder="e.g. Doliz"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Type</label>
                <input type="text" name="items[${currentIdx}][type]" value="${escapeEditAttr(type)}" placeholder="e.g. BA670"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Model</label>
                <input type="text" name="items[${currentIdx}][model]" value="${escapeEditAttr(model)}" placeholder="e.g. 13mm"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Capacity</label>
                <input type="text" name="items[${currentIdx}][capacity]" value="${escapeEditAttr(capacity)}" placeholder="e.g. 550w"
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
        </div>

        <div class="mb-4">
            <div class="specs-header flex items-center justify-between mb-1.5">
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide">
                    Specs / Material Details <span class="text-gray-400 font-normal normal-case">(optional)</span>
                </label>
                <button type="button" onclick="addSpecRow(this)"
                        class="inline-flex items-center gap-1 text-[11px] font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300 transition">
                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                    Add Row
                </button>
            </div>
            <div class="specs-container space-y-2" data-item-index="${currentIdx}"></div>
            <p class="text-[10px] text-gray-400 mt-1.5">Select a label, then enter its value.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">
                    Quantity <span class="text-red-500">*</span>
                </label>
                <input type="number" name="items[${currentIdx}][quantity]" value="${escapeEditAttr(quantity)}" min="0.01" step="any" required
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">
                    Unit <span class="text-red-500">*</span>
                </label>
                <input type="text" name="items[${currentIdx}][unit]" value="${escapeEditAttr(unit)}" required
                       class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm px-3 py-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-600 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Picture</label>
                <div class="flex justify-center px-3 py-2 border-2 border-gray-300 dark:border-gray-700 border-dashed rounded-lg hover:border-primary-400 dark:hover:border-primary-500 transition-colors group cursor-pointer bg-white dark:bg-gray-900">
                    <div class="space-y-0.5 text-center">
                        <svg class="mx-auto h-5 w-5 text-gray-400 group-hover:text-primary-500" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                            <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <div class="text-[10px] text-gray-600 dark:text-gray-400">
                            <label class="relative cursor-pointer font-medium text-primary-600 dark:text-primary-400 hover:underline">
                                <span>${escapeEditAttr(uploadLabel)}</span>
                                <input type="file" name="items[${currentIdx}][picture]" accept="image/*" class="sr-only">
                            </label>
                        </div>
                        ${existingPicture ? `<p class="text-[10px] text-emerald-600 dark:text-emerald-400 truncate max-w-[140px]">Current file attached</p>` : ''}
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-3 pt-4 border-t border-gray-200 dark:border-gray-700">
            <p class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Purpose</p>
            <div>
                <label class="block text-[11px] italic text-gray-500 mb-1">1. Why you want to purchase it?</label>
                <textarea name="items[${currentIdx}][purpose_1]" rows="2" required
                          class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-xs p-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 resize-none">${escapeEditAttr(purpose1)}</textarea>
            </div>
            <div>
                <label class="block text-[11px] italic text-gray-500 mb-1">2. Which process/activity will it support?</label>
                <textarea name="items[${currentIdx}][purpose_2]" rows="2" required
                          class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-xs p-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 resize-none">${escapeEditAttr(purpose2)}</textarea>
            </div>
            <div>
                <label class="block text-[11px] italic text-gray-500 mb-1">3. What operational/financial efficiency?</label>
                <textarea name="items[${currentIdx}][purpose_3]" rows="2" required
                          class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-xs p-2 focus:ring-1 focus:ring-primary-500 focus:border-primary-500 resize-none">${escapeEditAttr(purpose3)}</textarea>
            </div>
        </div>
    `;
    container.appendChild(div);

    const addBtn = div.querySelector('.specs-header button');
    const parsedSpecs = data ? parseEditSpecsString(data.specs ?? '') : [];
    if (parsedSpecs.length > 0) {
        parsedSpecs.forEach(s => addSpecRow(addBtn, s.label, s.value));
    } else {
        addSpecRow(addBtn);
    }
    refreshSpecDropdowns(div);

    modalItemIndex++;
    updateModalRowNumbers();
}

function removeModalItemRow(btn) {
    btn.closest('.item-card').remove();
    updateModalRowNumbers();
}

function renderEditModalItems() {
    const container = document.querySelector('#editRequestModal #itemsContainer');
    if (!container) return;

    container.innerHTML = '';
    modalItemIndex = 0;

    const initialItems = Array.isArray(window.__INITIAL_ITEMS) ? window.__INITIAL_ITEMS : [];
    if (initialItems.length > 0) {
        initialItems.forEach(item => addItemRow(item));
    } else {
        addItemRow();
    }
}

function openEditRequestModal() {
    const modal = document.getElementById('editRequestModal');
    if (!modal) return;

    renderEditModalItems();
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeEditRequestModal() {
    const modal = document.getElementById('editRequestModal');
    if (!modal) return;

    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

document.addEventListener('DOMContentLoaded', function () {
    renderEditModalItems();
    initModalSignerSync();

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeEditRequestModal();
        }
    });

    @if ($errors->any() && old('_method') === 'PUT')
        openEditRequestModal();
    @endif
});
</script>
@endpush