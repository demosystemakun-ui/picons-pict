@extends('layouts.app')

@section('title', 'Profil Saya')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold text-slate-800 dark:text-slate-100">Profil & Rekening Bank</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Kelola informasi akun dan data rekening untuk kebutuhan reimbursement / pencairan.</p>
        </div>
        <a href="{{ route('reimbursement.index') }}" class="inline-flex items-center px-3.5 py-2 text-sm font-medium rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
            Kembali ke Reimbursement
        </a>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('profile.update') }}" class="space-y-6">
        @csrf
        @method('PATCH')

        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 space-y-5">
            <h2 class="text-base font-semibold text-slate-800 dark:text-slate-100 border-b border-slate-200 dark:border-slate-800 pb-3">
                Informasi Akun
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm focus:border-blue-600 focus:ring-blue-600">
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm focus:border-blue-600 focus:ring-blue-600">
                </div>

                <div>
                    <label for="phone_number" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">No. WhatsApp / Telepon</label>
                    <input id="phone_number" name="phone_number" type="text" value="{{ old('phone_number', $user->phone_number) }}" placeholder="08xxxxxxxxxx"
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm tabular-nums focus:border-blue-600 focus:ring-blue-600">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Departemen / ID Pegawai</label>
                    <input type="text" disabled
                        value="{{ $user->department->name ?? '-' }}{{ !empty($user->employee_id) ? ' (' . $user->employee_id . ')' : '' }}"
                        class="w-full rounded-lg border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400 text-sm cursor-not-allowed">
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 space-y-5">
            <h2 class="text-base font-semibold text-slate-800 dark:text-slate-100 border-b border-slate-200 dark:border-slate-800 pb-3">
                Informasi Rekening Bank
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="bank_name" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Nama Bank</label>
                    <input id="bank_name" name="bank_name" type="text" list="bank-list"
                        value="{{ old('bank_name', $user->bank_name) }}" placeholder="Contoh: BCA, Mandiri, BRI, BNI"
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm focus:border-blue-600 focus:ring-blue-600">
                    <datalist id="bank-list">
                        <option value="BCA">
                        <option value="Bank Mandiri">
                        <option value="BRI">
                        <option value="BNI">
                        <option value="Bank Syariah Indonesia (BSI)">
                        <option value="CIMB Niaga">
                        <option value="Bank Permata">
                    </datalist>
                </div>

                <div>
                    <label for="bank_account_number" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Nomor Rekening</label>
                    <input id="bank_account_number" name="bank_account_number" type="text"
                        value="{{ old('bank_account_number', $user->bank_account_number) }}" placeholder="Contoh: 1234567890"
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm tabular-nums focus:border-blue-600 focus:ring-blue-600">
                </div>

                <div>
                    <label for="bank_account_name" class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Atas Nama Rekening</label>
                    <input id="bank_account_name" name="bank_account_name" type="text"
                        value="{{ old('bank_account_name', $user->bank_account_name ?? $user->name) }}" placeholder="Nama pemilik rekening"
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-sm focus:border-blue-600 focus:ring-blue-600">
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="inline-flex items-center px-5 py-2.5 text-sm font-medium rounded-lg bg-blue-700 hover:bg-blue-800 text-white shadow-sm">
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>
@endsection