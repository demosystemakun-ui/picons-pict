{{-- resources/views/consumable-requests/edit.blade.php --}}
@extends('layouts.app')

@section('title', 'Edit Consumable Request')
@section('page-title', 'Edit Consumable Request #' . str_pad($consumableRequest->id, 4, '0', STR_PAD_LEFT))

@section('content')
<div class="max-w-3xl mx-auto space-y-6 pb-12 pt-6 px-4">
    @include('consumable-requests._form', ['consumableRequest' => $consumableRequest])

    <div class="flex items-center justify-end gap-3 pt-2">
        <a href="{{ route('consumable-requests.show', $consumableRequest->id) }}"
           class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
            Cancel
        </a>
        <button type="submit"
                form="consumableForm"
                class="rounded-lg bg-emerald-600 hover:bg-emerald-700 px-5 py-2 text-sm font-semibold text-white shadow-sm transition">
            Update Request
        </button>
    </div>
</div>
@endsection

@push('scripts')
@include('consumable-requests._scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof initConsumableForm === 'function') {
            initConsumableForm();
        }
    });
</script>
@endpush