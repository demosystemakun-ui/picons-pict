@extends('layouts.app')

@section('title', 'Edit Procurement Request')
@section('page-title', 'Edit Procurement Request')

@section('content')
<div class="max-w-4xl mx-auto space-y-6 pb-12 pt-6 px-4">

    {{-- ════════════════════════════════════════════════════════════════ --}}
    {{-- ALERT CATATAN REVISI (Hanya muncul jika status = revision)       --}}
    {{-- ════════════════════════════════════════════════════════════════ --}}
    @if($procurementRequest->status === 'revision')
        <div class="bg-amber-50 dark:bg-amber-900/20 border-l-4 border-amber-500 p-4 rounded-r-xl shadow-sm">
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

    {{-- HEADER --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
            <a href="{{ route('procurement.show', $procurementRequest) }}" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 transition">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div>
                <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">Edit PR</h1>
                <p class="text-sm text-gray-500 font-mono">{{ $procurementRequest->no }}</p>
            </div>
        </div>
    </div>

    {{-- FORM EDIT --}}
    <form action="{{ route('procurement.update', $procurementRequest) }}" method="POST" enctype="multipart/form-data" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
        @csrf
        @method('PUT')

        <div class="p-6 space-y-6">
            {{-- BAGIAN 1: INFO UMUM --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Request Date</label>
                    <input type="date" name="date" value="{{ old('date', $procurementRequest->date->format('Y-m-d')) }}" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Division</label>
                    <select name="department_id" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ $procurementRequest->department_id == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Request By</label>
                    <input type="text" name="request_by" value="{{ old('request_by', $procurementRequest->request_by) }}" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Prepared By</label>
                    <input type="text" name="prepared_by" value="{{ old('prepared_by', $procurementRequest->prepared_by) }}" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Description</label>
                    <input type="text" name="description" value="{{ old('description', $procurementRequest->description) }}" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                </div>
            </div>

            <hr class="border-gray-200 dark:border-gray-700">

            {{-- BAGIAN 2: METODE & TYPE --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Procurement Method</label>
                    <select name="procurement_method" required class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                        <option value="po" {{ $procurementRequest->procurement_method === 'po' ? 'selected' : '' }}>Purchase Order (PO)</option>
                        <option value="cash_advance" {{ $procurementRequest->procurement_method === 'cash_advance' ? 'selected' : '' }}>Cash Advance</option>
                        <option value="reimbursement" {{ $procurementRequest->procurement_method === 'reimbursement' ? 'selected' : '' }}>Reimbursement</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Order Type</label>
                    <select name="order_type" class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                        <option value="new_order" {{ $procurementRequest->is_new_order ? 'selected' : '' }}>New Order</option>
                        <option value="repeat_order" {{ $procurementRequest->is_repeat_order ? 'selected' : '' }}>Repeat Order</option>
                        <option value="goods" {{ $procurementRequest->is_goods ? 'selected' : '' }}>Goods</option>
                        <option value="services" {{ $procurementRequest->is_services ? 'selected' : '' }}>Services</option>
                    </select>
                </div>
            </div>

            <hr class="border-gray-200 dark:border-gray-700">

            {{-- BAGIAN 3: JUSTIFIKASI --}}
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Background</label>
                    <textarea name="background" rows="3" class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">{{ old('background', $procurementRequest->background) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Purpose</label>
                    <textarea name="purpose" rows="3" class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">{{ old('purpose', $procurementRequest->purpose) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Required Spec</label>
                    <textarea name="required_spec" rows="3" class="w-full text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">{{ old('required_spec', $procurementRequest->required_spec) }}</textarea>
                </div>
            </div>

            {{-- BAGIAN 4: ITEMS (CONTOH LOOPING SEDERHANA) --}}
            <hr class="border-gray-200 dark:border-gray-700">
            <h3 class="text-sm font-bold text-gray-900 dark:text-white mb-2">Requested Items</h3>
            
            <div class="space-y-4">
                @foreach($procurementRequest->items as $index => $item)
                    <div class="p-4 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 relative">
                        <input type="hidden" name="items[{{ $index }}][existing_picture]" value="{{ $item->picture }}">
                        
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                            <div class="sm:col-span-5">
                                <label class="block text-xs text-gray-500 mb-1">Item Name</label>
                                <input type="text" name="items[{{ $index }}][item_name]" value="{{ $item->item_name }}" required class="w-full text-sm rounded-md border border-gray-300 px-2 py-1.5">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-xs text-gray-500 mb-1">Note / Spec</label>
                                <input type="text" name="items[{{ $index }}][item_requirement_note]" value="{{ $item->item_requirement_note }}" class="w-full text-sm rounded-md border border-gray-300 px-2 py-1.5">
                            </div>
                            <div class="sm:col-span-1">
                                <label class="block text-xs text-gray-500 mb-1">Qty</label>
                                <input type="number" step="0.01" name="items[{{ $index }}][quantity]" value="{{ $item->quantity }}" required class="w-full text-sm rounded-md border border-gray-300 px-2 py-1.5">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs text-gray-500 mb-1">Unit</label>
                                <input type="text" name="items[{{ $index }}][unit]" value="{{ $item->unit }}" class="w-full text-sm rounded-md border border-gray-300 px-2 py-1.5">
                            </div>
                        </div>
                        
                        <div class="mt-2 text-xs">
                            <label class="block text-gray-500 mb-1">Replace Image (Optional)</label>
                            <input type="file" name="items[{{ $index }}][picture]" class="text-xs">
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- FOOTER BUTTONS --}}
        <div class="px-6 py-4 bg-gray-50 dark:bg-gray-900/50 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-3">
            <a href="{{ route('procurement.show', $procurementRequest) }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</a>
            <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700 shadow-sm flex items-center gap-2">
                <i data-lucide="save" class="w-4 h-4"></i> Save & Resubmit
            </button>
        </div>
    </form>
</div>
@endsection