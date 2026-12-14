@extends('layouts.app')

@section('title', 'Buat Purchase Order')

@section('content')
<div class="max-w-4xl mx-auto space-y-6 pb-24">
    <div class="bg-white dark:bg-gray-800 p-6 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700">
        <h1 class="text-xl font-bold mb-4">Checkout / Buat Purchase Order (PO)</h1>

        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('procurement.purchases.store', $procurement->id) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium mb-1">Pilih Vendor Pemenang</label>
                <select name="vendor_id" required class="w-full rounded-lg border-gray-300 dark:bg-gray-900">
                    <option value="">-- Pilih Vendor --</option>
                    @foreach($procurement->vendors as $vendor)
                        @php $selectedVendorId = old('vendor_id', $vendor->is_winner ? $vendor->id : null); @endphp
                        <option value="{{ $vendor->id }}" {{ (string) $selectedVendorId === (string) $vendor->id ? 'selected' : '' }}>
                            {{ $vendor->vendor_name }} - Rp {{ number_format($vendor->total_price, 0, ',', '.') }} {{ $vendor->is_winner ? '(Termurah)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Nomor PO</label>
                    <input type="text" name="po_number" value="{{ old('po_number', 'PO-' . date('Ymd') . '-' . $procurement->id) }}" required class="w-full rounded-lg border-gray-300 dark:bg-gray-900">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Tanggal Order</label>
                    <input type="date" name="order_date" value="{{ old('order_date', date('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 dark:bg-gray-900">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Estimasi Barang Datang</label>
                    <input type="date" name="estimated_arrival" value="{{ old('estimated_arrival', date('Y-m-d', strtotime('+7 days'))) }}" class="w-full rounded-lg border-gray-300 dark:bg-gray-900">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Tanggal Barang Sampai (Opsional / Antisipasi)</label>
                    <input type="date" name="received_date" value="{{ old('received_date') }}" class="w-full rounded-lg border-gray-300 dark:bg-gray-900">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Kosongkan jika barang belum datang; isi jika admin menginputkan susulan setelah barang tiba.
                    </p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Catatan</label>
                <textarea name="notes" rows="2" class="w-full rounded-lg border-gray-300 dark:bg-gray-900">{{ old('notes') }}</textarea>
            </div>

            <div class="flex justify-end gap-2 mt-6">
                <a href="{{ route('procurement.comparisons.index', $procurement->id) }}" class="px-4 py-2 bg-gray-200 rounded-lg">Batal</a>
                <button type="submit" class="px-4 py-2 bg-emerald-600 text-white rounded-lg">Proses Checkout (PO)</button>
            </div>
        </form>
    </div>
</div>
@endsection