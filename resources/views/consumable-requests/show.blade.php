{{-- resources/views/consumable-requests/show.blade.php --}}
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
    $docStatus = strtolower((string) ($consumableRequest->status ?? 'pending'));
    $currentStatus = $statusMap[$docStatus] ?? [
        'label'   => ucfirst($docStatus),
        'classes' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
    ];
    $isDraftWatermark = !in_array($docStatus, ['approved', 'pr_created'], true);

    $authUser = auth()->user();
    $canEditRequest = $authUser && (
        $authUser->hasRole('Super Admin')
        || $authUser->hasRole('Admin Utama')
        || ($authUser->hasRole('Admin Departemen') && optional($consumableRequest->user)->department_id === $authUser->department_id)
        || ($consumableRequest->user_id === $authUser->id && $consumableRequest->status === 'revision')
    );

    $backUrl = ($authUser && (
        $authUser->hasRole('Super Admin')
        || $authUser->hasRole('Admin Utama')
        || $authUser->hasRole('Admin Departemen')
    )) ? route('consumable-requests.index') : route('consumable-requests.my');
@endphp

@push('styles')
<style>
    .letter-sheet {
        position: relative;
        max-width: 900px;
        margin: 0 auto;
        border: 1px solid #000;
        background: #fff;
        color: #111827;
        font-family: Arial, sans-serif;
        font-size: 12px;
        overflow: hidden;
    }

    .letter-header {
        display: flex;
        align-items: center;
        border-bottom: 2px solid #000;
        padding: 10px 15px;
    }
    .letter-header .logo { flex-shrink: 0; }
    .letter-header .title { flex-grow: 1; text-align: center; }
    .letter-header h2 {
        margin: 0;
        font-size: 16px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #000;
    }

    .letter-info {
        padding: 10px 15px;
        border-bottom: 1px solid #000;
    }
    .letter-info table { width: 100%; font-size: 12px; border-collapse: collapse; }
    .letter-info td { padding: 2px 0; color: #111827; }

    .letter-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
    }
    .letter-table th,
    .letter-table td {
        border: 1px solid #000;
        padding: 6px;
        vertical-align: top;
        color: #111827;
    }
    .letter-table th {
        background: #f0f0f0;
        text-align: center;
        font-weight: 700;
    }

    .letter-note-red {
        padding: 10px 15px;
        border-top: 1px solid #000;
        font-weight: 700;
        color: #C00000;
        text-transform: uppercase;
        font-size: 11px;
        line-height: 1.4;
    }
    .letter-note {
        padding: 10px 15px;
        border-top: 1px solid #000;
        font-size: 12px;
        color: #111827;
    }

    .letter-signature {
        padding: 15px;
    }
    .letter-signature table {
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        font-size: 12px;
    }
    .letter-signature th,
    .letter-signature td {
        border: 1px solid #000;
        padding: 8px;
        color: #111827;
    }
    .letter-signature th { background: #f0f0f0; font-weight: 700; }
    .letter-signature td { height: 60px; vertical-align: bottom; font-weight: 700; }

    .letter-watermark {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        pointer-events: none;
        z-index: 10;
    }
    .letter-watermark__label {
        font-size: 88px;
        font-weight: 800;
        letter-spacing: 16px;
        text-transform: uppercase;
        color: rgba(200, 30, 30, 0.14);
        border: 7px solid rgba(200, 30, 30, 0.14);
        padding: 12px 42px;
        border-radius: 14px;
        transform: rotate(-30deg);
        user-select: none;
        white-space: nowrap;
    }
</style>
@endpush

@section('content')
<div class="max-w-5xl mx-auto space-y-5 pb-12 pt-4 px-4">
    @if (session('success'))
        <div class="max-w-[900px] mx-auto rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm text-emerald-800 dark:border-emerald-900/50 dark:bg-emerald-900/20 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="max-w-[900px] mx-auto rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs sm:text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if (!empty($consumableRequest->revision_note))
        <div class="max-w-[900px] mx-auto rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-xs sm:text-sm text-orange-800 dark:border-orange-900/50 dark:bg-orange-900/20 dark:text-orange-300">
            <span class="font-semibold">Catatan Revisi:</span> {{ $consumableRequest->revision_note }}
        </div>
    @endif

    {{-- Top Action Bar --}}
    <div class="max-w-[900px] mx-auto bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 px-4 py-3 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ $backUrl }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 dark:border-gray-700 px-2.5 py-1.5 text-xs font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
                Kembali
            </a>

            <span class="font-mono text-xs font-semibold text-gray-500 dark:text-gray-400">
                #{{ str_pad($consumableRequest->id, 4, '0', STR_PAD_LEFT) }}
            </span>

            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $currentStatus['classes'] }}">
                {{ $currentStatus['label'] }}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('consumable-requests.print', $consumableRequest) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                Print
            </a>

            <a href="{{ route('consumable-requests.pdf', $consumableRequest) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                PDF
            </a>

            @if ($canEditRequest)
                <button type="button"
                        onclick="openEditRequestModal()"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                    Edit
                </button>
            @endif
        </div>
    </div>

    {{-- PREVIEW FORMAT SURAT --}}
    <div class="overflow-x-auto">
        <div class="letter-sheet shadow-md">
            @if ($isDraftWatermark)
                <div class="letter-watermark" aria-hidden="true">
                    <div class="letter-watermark__label">DRAFT</div>
                </div>
            @endif

            {{-- HEADER --}}
            <div class="letter-header">
                <div class="logo">
                    <img src="{{ asset('logo/pict.png') }}"
                         alt="Logo PICT"
                         style="max-height: 45px; width: auto; display: block;">
                </div>
                <div class="title">
                    <h2>CONSUMABLE REQUEST</h2>
                </div>
            </div>

            {{-- INFO --}}
            <div class="letter-info">
                <table>
                    <tr>
                        <td style="width: 80px; font-weight: bold;">Date</td>
                        <td style="width: 10px;">:</td>
                        <td>{{ $consumableRequest->date ? \Carbon\Carbon::parse($consumableRequest->date)->format('d/m/Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Subjek</td>
                        <td>:</td>
                        <td>{{ $consumableRequest->subject ?? '-' }}</td>
                    </tr>
                </table>
            </div>

            {{-- TABEL ITEM --}}
            <table class="letter-table">
                <thead>
                    <tr>
                        <th style="width: 30px;">No.</th>
                        <th>Item</th>
                        <th style="width: 35%;">Purpose</th>
                        <th style="width: 60px;">Quantity</th>
                        <th style="width: 60px;">Unit</th>
                        <th style="width: 100px;">Picture</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($consumableRequest->items as $index => $item)
                        @php
                            $details = [];
                            if (!empty($item->item_name)) $details[] = 'Item: ' . $item->item_name;
                            if (!empty($item->brand))     $details[] = 'Brand: ' . $item->brand;
                            if (!empty($item->type))      $details[] = 'Type: ' . $item->type;
                            if (!empty($item->model))     $details[] = 'Model: ' . $item->model;
                            if (!empty($item->capacity))  $details[] = 'Capacity: ' . $item->capacity;
                            if (!empty($item->specs))     $details[] = 'Spec: ' . $item->specs;

                            if (empty($details) && !empty($item->item_details)) {
                                $details[] = $item->item_details;
                            }

                            $purposes = [];
                            if (!empty($item->purpose_1)) {
                                $purposes[] = "1. Why you want to purchase it? :\n" . $item->purpose_1;
                            }
                            if (!empty($item->purpose_2)) {
                                $purposes[] = "2. Which process or activity will the item support? :\n" . $item->purpose_2;
                            }
                            if (!empty($item->purpose_3)) {
                                $purposes[] = "3. What operational or financial efficiency will be gained? :\n" . $item->purpose_3;
                            }
                            $purposeText = !empty($purposes)
                                ? implode("\n\n", $purposes)
                                : ($item->requirement ?? '-');

                            $qtyVal = $item->quantity ?? $item->quantity_requested ?? 0;
                        @endphp
                        <tr>
                            <td style="text-align: center;">{{ $index + 1 }}</td>

                            <td>
                                @if (count($details))
                                    {!! nl2br(e(implode("\n", $details))) !!}
                                @else
                                    -
                                @endif
                            </td>

                            <td>{!! nl2br(e($purposeText)) !!}</td>

                            <td style="text-align: center;">
                                {{ rtrim(rtrim(number_format((float) $qtyVal, 2, '.', ''), '0'), '.') }}
                            </td>

                            <td style="text-align: center;">{{ $item->unit ?? 'Pcs' }}</td>

                            <td style="text-align: center;">
                                @if (!empty($item->picture))
                                    @php
                                        $imageUrl = null;
                                        if (preg_match('/^https?:\/\//i', (string) $item->picture)) {
                                            $imageUrl = $item->picture;
                                        } else {
                                            try {
                                                $imageUrl = \Illuminate\Support\Facades\Storage::disk('r2')->temporaryUrl($item->picture, now()->addMinutes(60));
                                            } catch (\Throwable $e) {
                                                $imageUrl = \Illuminate\Support\Facades\Storage::disk('r2')->url($item->picture);
                                            }
                                        }
                                    @endphp
                                    <a href="{{ $imageUrl }}" target="_blank" title="Klik untuk memperbesar">
                                        <img src="{{ $imageUrl }}"
                                             alt="Picture"
                                             style="max-width: 80px; max-height: 80px; margin: 0 auto; display: block;">
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 20px;">Tidak ada item.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            {{-- NOTE MERAH --}}
            <div class="letter-note-red">
                NOTE : JIKA INGIN ORDER KEMBALI SEPERTI SARUNG TANGAN, SPIDOL, SAPU, PENGKI, HARUS
                MENGURANGI BEKAS YANG TIDAK TERPAKAI
                (IF YOU REPEAT ORDER THE GLOVES, SPIDOL, BROOM, PENGKI, MUST BE RETURN UNUSED ITEM)
            </div>

            {{-- NOTE BIASA --}}
            <div class="letter-note">
                <strong>Note :</strong> {{ $consumableRequest->general_note ?: 'Request to Elsa' }}
            </div>

            {{-- TANDA TANGAN --}}
            <div class="letter-signature">
                <table>
                    <tr>
                        <th style="width: 33%;">Request By</th>
                        <th style="width: 33%;">Approved By</th>
                        <th style="width: 33%;">Verified By</th>
                    </tr>
                    <tr>
                        <td>{{ $consumableRequest->request_by ?? '' }}</td>
                        <td>{{ $consumableRequest->approved_by ?? '' }}</td>
                        <td>{{ $consumableRequest->verified_by ?? '' }}</td>
                    </tr>
                </table>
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

                <div class="flex items-center justify-end gap-3 px-5 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shrink-0">
                    <button type="button"
                            onclick="closeEditRequestModal()"
                            class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-4 py-2 text-xs sm:text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                            form="consumableForm"
                            class="rounded-lg bg-emerald-600 hover:bg-emerald-700 px-5 py-2 text-xs sm:text-sm font-semibold text-white shadow-sm transition-colors">
                        Update Request
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@include('consumable-requests._scripts')
<script>
    function openEditRequestModal() {
        const modal = document.getElementById('editRequestModal');
        if (!modal) return;

        if (typeof initConsumableForm === 'function') {
            initConsumableForm();
        }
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
        if (typeof initConsumableForm === 'function') {
            initConsumableForm();
        }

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