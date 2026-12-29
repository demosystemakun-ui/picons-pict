@extends('layouts.app')

@section('title', 'Request Tracking')
@section('page-title', 'Request Tracking')

@section('content')
<div class="max-w-5xl mx-auto space-y-4 pb-12">
    @if (session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    @forelse ($requests as $req)
        @php
            $track = \App\Services\RequestTracking::for($req);
            $list = $req->items->map(fn ($i) => "- {$i->item_name} ({$i->quantity} {$i->unit})")->implode("\n");
            $message = "Hello {$req->request_by}, your items for request #{$req->id} have arrived. Please pick them up from the Admin.\n\n{$list}";
        @endphp
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="text-sm font-semibold text-gray-900">#{{ $req->id }} &middot; {{ $req->request_by }}</div>
            <div class="mt-1 whitespace-pre-line text-sm text-gray-600">{{ $list }}</div>
            <div class="mt-2 text-sm font-medium text-indigo-700">{{ $track['label'] }}</div>

            <form method="POST" action="{{ route('tracking.update', $req->id) }}" class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                @csrf
                @if ($track['stage'] < 2)
                    <button name="action" value="ordered" class="rounded-lg bg-gray-900 px-4 py-2 text-white">Mark as Ordered</button>
                @elseif ($track['stage'] === 2)
                    <button name="action" value="arrived" class="rounded-lg bg-gray-900 px-4 py-2 text-white">Mark as Arrived</button>
                @elseif ($track['stage'] === 3)
                    <input type="text" name="handed_over_to" value="{{ $req->request_by }}" aria-label="Received by" class="rounded-lg border border-gray-300 text-sm">
                    <button name="action" value="handed_over" class="rounded-lg bg-gray-900 px-4 py-2 text-white">Confirm Handover</button>
                    <a href="https://wa.me/?text={{ rawurlencode($message) }}" target="_blank" rel="noopener" class="rounded-lg border border-green-600 px-4 py-2 text-green-700">Notify via WhatsApp</a>
                @else
                    <span class="text-green-700">Received by {{ $req->handed_over_to }}</span>
                @endif
                @if ($req->ordered_at || $req->arrived_at || $req->handed_over_at)
                    <button name="action" value="reset" class="text-red-600">Reset</button>
                @endif
            </form>
        </div>
    @empty
        <div class="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-500">No converted requests yet.</div>
    @endforelse

    {{ $requests->links() }}
</div>
@endsection