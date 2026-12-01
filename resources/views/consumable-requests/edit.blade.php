@extends('layouts.app')

@section('title', 'Edit Consumable Request')
@section('page-title', 'Edit Consumable Request #' . str_pad($consumableRequest->id, 4, '0', STR_PAD_LEFT))

@push('styles')
    @if (!file_exists(public_path('build/manifest.json')))
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
@endpush

@section('content')
<div class="max-w-4xl mx-auto space-y-6 pb-12 pt-6 px-4">
    <form id="editConsumableForm"
          method="POST"
          action="{{ route('consumable-requests.update', $consumableRequest) }}"
          enctype="multipart/form-data"
          class="space-y-6">
        @csrf
        @method('PUT')

        {{-- General Info --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-sm">
            <div class="h-1 bg-blue-600"></div>
            <div class="p-5 grid grid-cols-1 sm:grid-cols-12 gap-4">
                <div class="sm:col-span-4">
                    <label for="date" class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">
                        Date <span class="text-red-500">*</span>
                    </label>
                    <input type="date"
                           id="date"
                           name="date"
                           value="{{ old('date', \Carbon\Carbon::parse($consumableRequest->date)->format('Y-m-d')) }}"
                           required
                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                </div>
                <div class="sm:col-span-8">
                    <label for="subject" class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">
                        Subject <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           id="subject"
                           name="subject"
                           value="{{ old('subject', $consumableRequest->subject) }}"
                           required
                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                </div>
            </div>
        </div>

        {{-- Item request --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-sm">
            <div class="h-1 bg-purple-500"></div>
            <div class="p-5 space-y-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse" id="itemsTable">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-2 text-xs font-semibold text-gray-600 dark:text-gray-300 w-1/3">Item Name</th>
                                <th class="py-2 px-2 text-xs font-semibold text-gray-600 dark:text-gray-300 w-1/3">Requirement Note</th>
                                <th class="py-2 px-2 text-xs font-semibold text-gray-600 dark:text-gray-300 w-28">Qty</th>
                                <th class="py-2 pl-2 w-10"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            @foreach($consumableRequest->items as $index => $item)
                            @php
                                $itemQty = $item->quantity ?? $item->quantity_requested ?? 1;
                            @endphp
                            <tr class="border-b border-gray-100 dark:border-gray-700/50">
                                <td class="py-2 pr-2">
                                    <input type="text"
                                           name="items[{{ $index }}][item_name]"
                                           value="{{ old('items.'.$index.'.item_name', $item->item_name) }}"
                                           required
                                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                                </td>
                                <td class="py-2 px-2">
                                    <input type="text"
                                           name="items[{{ $index }}][item_requirement_note]"
                                           value="{{ old('items.'.$index.'.item_requirement_note', $item->item_requirement_note) }}"
                                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                                </td>
                                <td class="py-2 px-2">
                                    <input type="number"
                                           name="items[{{ $index }}][quantity]"
                                           value="{{ old('items.'.$index.'.quantity', $itemQty) }}"
                                           min="0.01"
                                           step="0.01"
                                           required
                                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                                </td>
                                <td class="py-2 pl-2 text-right">
                                    <button type="button"
                                            onclick="this.closest('tr').remove()"
                                            title="Remove item"
                                            class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-red-500 hover:text-red-700 hover:bg-red-50 transition">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <button type="button"
                        onclick="addItemRow()"
                        class="inline-flex items-center gap-2 rounded-lg border border-dashed border-gray-300 dark:border-gray-600 px-4 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 hover:border-blue-400 hover:text-blue-600 transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Add Item</span>
                </button>

                <div>
                    <label for="target_purchase" class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">
                        Target to Purchase
                    </label>
                    <textarea id="target_purchase"
                              name="target_purchase"
                              rows="2"
                              class="w-full p-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">{{ old('target_purchase', $consumableRequest->target_purchase) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Signers --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 shadow-sm">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="request_by" class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Request By</label>
                    <input type="text" id="request_by" name="request_by"
                           value="{{ old('request_by', $consumableRequest->request_by) }}"
                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                </div>
                <div>
                    <label for="approved_by" class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Approved By</label>
                    <input type="text" id="approved_by" name="approved_by"
                           value="{{ old('approved_by', $consumableRequest->approved_by) }}"
                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                </div>
                <div>
                    <label for="verified_by" class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Verified By</label>
                    <input type="text" id="verified_by" name="verified_by"
                           value="{{ old('verified_by', $consumableRequest->verified_by) }}"
                           class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
                </div>
            </div>
        </div>

        {{-- Submit --}}
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('consumable-requests.index') }}"
               class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit"
                    class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium">
                Save Changes
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    let itemIndex = {{ $consumableRequest->items->count() }};

    function escapeHtmlAttr(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function addItemRow(data = null) {
        const tbody = document.getElementById('itemsBody');
        if (!tbody) return;

        const tr = document.createElement('tr');
        tr.className = 'border-b border-gray-100 dark:border-gray-700/50';

        const itemName = data ? (data.item_name ?? '') : '';
        const reqNote  = data ? (data.item_requirement_note ?? '') : '';
        const qty      = data ? (data.quantity ?? data.quantity_requested ?? 1) : 1;

        tr.innerHTML = `
            <td class="py-2 pr-2">
                <input type="text"
                       name="items[${itemIndex}][item_name]"
                       value="${escapeHtmlAttr(itemName)}"
                       required
                       class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
            </td>
            <td class="py-2 px-2">
                <input type="text"
                       name="items[${itemIndex}][item_requirement_note]"
                       value="${escapeHtmlAttr(reqNote)}"
                       class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
            </td>
            <td class="py-2 px-2">
                <input type="number"
                       name="items[${itemIndex}][quantity]"
                       value="${escapeHtmlAttr(qty)}"
                       min="0.01"
                       step="0.01"
                       required
                       class="w-full h-9 px-3 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm">
            </td>
            <td class="py-2 pl-2 text-right">
                <button type="button"
                        onclick="this.closest('tr').remove()"
                        title="Remove item"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-red-500 hover:text-red-700 hover:bg-red-50 transition">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                </button>
            </td>
        `;

        tbody.appendChild(tr);
        itemIndex++;
    }
</script>
@endpush