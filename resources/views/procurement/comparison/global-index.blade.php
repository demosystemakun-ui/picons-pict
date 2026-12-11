@extends('layouts.app')

@section('title', 'All Vendor Comparisons')
@section('page-title', 'All Vendor Comparisons')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 pb-12">

    {{-- PAGE HEADER --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                All Vendor Comparisons
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Overview of all procurement requests with vendor comparisons and SAW recommendations.
            </p>
        </div>
    </div>

    {{-- TABLE --}}
    <section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        <header class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Procurement Requests with Vendors</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $procurements->total() }} procurement requests found</p>
        </header>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50">
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">PR No.</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Division</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Description</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Vendors</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-center">Status</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">Winner (SAW)</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse($procurements as $procurement)
                        @php
                            $finalNo = $procurement->finalComparison?->final_number;
                            $draftRefNo = $procurement->draft_no
                                ?? $procurement->draft_number
                                ?? (str_starts_with((string) $procurement->no, 'DRAFT-') ? $procurement->no : null);
                            $refNo = $finalNo ?: $draftRefNo;
                            $isDraftRef = !$finalNo && !empty($draftRefNo);
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <td class="px-5 py-4">
                                <div class="flex flex-col gap-1">
                                    {{-- Nomor PR Awal / Draft --}}
                                    <span class="font-mono font-semibold text-gray-900 dark:text-white">
                                        {{ $procurement->no }}
                                    </span>

                                    {{-- Nomor PR Final; jika belum ada, pakai nomor Draft sebagai referensi --}}
                                    @if($finalNo)
                                        <span class="inline-flex items-center gap-1 text-xs font-mono text-indigo-600 dark:text-indigo-400 font-semibold bg-indigo-50 dark:bg-indigo-900/30 px-1.5 py-0.5 rounded w-max">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                                            {{ $finalNo }}
                                        </span>
                                    @elseif($isDraftRef)
                                        <span class="inline-flex items-center gap-1 text-[11px] font-mono text-amber-700 dark:text-amber-300 font-medium bg-amber-50 dark:bg-amber-900/30 px-1.5 py-0.5 rounded w-max">
                                            Ref Draft: {{ $draftRefNo }}
                                        </span>
                                    @else
                                        <span class="text-[10px] text-gray-400 italic">No Final PR yet</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-4 text-gray-700 dark:text-gray-300">{{ $procurement->division }}</td>
                            <td class="px-5 py-4 text-gray-700 dark:text-gray-300 max-w-xs truncate">{{ $procurement->description }}</td>
                            <td class="px-5 py-4 text-center">
                                <span class="inline-flex items-center rounded-full bg-teal-50 dark:bg-teal-900/30 px-2.5 py-1 text-xs font-semibold text-teal-700 dark:text-teal-400">
                                    {{ $procurement->vendors->count() }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-center">
                                @php
                                    $statusPR1 = $procurement->status;
                                    $statusPR2 = $procurement->finalComparison?->status;
                                    $currentStatus = (string) ($statusPR2 ?: $statusPR1 ?: 'draft');

                                    $statusColors = [
                                        'draft'                => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                                        'approved'             => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
                                        'ready_to_print'       => 'bg-teal-50 text-teal-700 dark:bg-teal-900/30 dark:text-teal-400',
                                        'ready_for_vendor'     => 'bg-teal-50 text-teal-700 dark:bg-teal-900/30 dark:text-teal-400',
                                        'processed'            => 'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
                                        'pending_review_final' => 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
                                        'pending_final_sign'   => 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
                                        'final_approved'       => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400',
                                        'received'             => 'bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
                                        'completed'            => 'bg-slate-50 text-slate-700 dark:bg-slate-900/30 dark:text-slate-400',
                                        'revision'             => 'bg-orange-50 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400',
                                        'rejected'             => 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
                                    ];
                                    $statusLabels = [
                                        'draft'                => 'Draft',
                                        'approved'             => 'PR Awal Approved',
                                        'ready_to_print'       => 'Ready for Vendor',
                                        'ready_for_vendor'     => 'Ready for Vendor',
                                        'processed'            => 'PR Awal Validated',
                                        'pending_review_final' => 'Pending Review Final',
                                        'pending_final_sign'   => 'Pending Final Sign',
                                        'final_approved'       => 'Final Approved',
                                        'received'             => 'Received',
                                        'completed'            => 'Completed',
                                        'revision'             => 'Needs Revision',
                                        'rejected'             => 'Rejected',
                                    ];
                                    $colorClass = $statusColors[$currentStatus] ?? 'bg-gray-50 text-gray-700 dark:bg-gray-800 dark:text-gray-300';
                                    $label = $statusLabels[$currentStatus] ?? ucfirst(str_replace('_', ' ', $currentStatus));
                                @endphp
                                <span class="inline-flex items-center rounded-md {{ $colorClass }} px-2.5 py-1 text-xs font-semibold">
                                    {{ $label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                @if($procurement->winnerVendor)
                                    @php
                                        $winnerRating = (float) ($procurement->winnerVendor->rating_star ?? $procurement->winnerVendor->saw_rating ?? 0);
                                    @endphp
                                    <div class="font-semibold text-emerald-700 dark:text-emerald-400">{{ $procurement->winnerVendor->vendor_name }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">
                                        Rp {{ number_format((float) $procurement->winnerVendor->total_price, 0, ',', '.') }}
                                        <span class="ml-1 text-amber-600 dark:text-amber-400 font-medium">· ★ {{ number_format($winnerRating, 1) }}</span>
                                    </div>
                                @else
                                    <span class="text-xs text-gray-400 italic">Not selected</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('procurement.comparisons.index', $procurement) }}"
                                   class="inline-flex items-center gap-1.5 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition">
                                    View Comparison
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-16 text-center text-gray-500 dark:text-gray-400">
                                <div class="flex flex-col items-center justify-center">
                                    <p class="text-sm font-medium">No vendor comparisons yet</p>
                                    <p class="mt-1 text-xs">Start by creating a PR and performing vendor comparison.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($procurements->hasPages())
            <div class="px-4 py-3 border-t border-gray-100 dark:border-gray-700">
                {{ $procurements->links() }}
            </div>
        @endif
    </section>
</div>
@endsection