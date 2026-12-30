<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 — Akses Ditolak | PICONS PICT</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex flex-col justify-between">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-14 max-w-5xl items-center justify-between px-4 sm:px-6">
            <div class="flex items-center gap-2.5 text-sm font-semibold tracking-tight text-slate-800">
                <span>PICONS</span>
                <span class="text-slate-300">/</span>
                <span class="font-normal text-slate-500">PT Patimban International Car Terminal</span>
            </div>
            @if (request()->path() !== '/')
                <span class="hidden sm:inline font-mono text-xs text-slate-400">
                    /{{ ltrim(request()->path(), '/') }}
                </span>
            @endif
        </div>
    </header>

    <main class="mx-auto flex w-full max-w-5xl flex-1 items-center px-4 py-12 sm:px-6">
        <div class="w-full max-w-xl rounded-lg border border-slate-200 bg-white p-6 sm:p-8 shadow-2xs">
            <div class="flex items-center gap-3">
                <span class="font-mono text-2xl font-semibold text-slate-900">403</span>
                <span class="h-5 w-px bg-slate-200"></span>
                <span class="text-xs font-medium uppercase tracking-wider text-slate-500">Forbidden</span>
            </div>

            <h1 class="mt-4 text-lg font-semibold text-slate-900">
                Akun Anda tidak memiliki hak akses ke halaman ini
            </h1>

            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                {{ $exception->getMessage() ?: 'Role akun saat ini belum diizinkan mengakses modul laporan stok inventaris. Hubungi administrator PICONS apabila akses memang diperlukan sesuai tugas jabatan.' }}
            </p>

            @auth
                <dl class="mt-5 grid grid-cols-1 gap-3 rounded-md border border-slate-100 bg-slate-50/70 p-3.5 text-xs sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-400">Pengguna</dt>
                        <dd class="mt-0.5 font-medium text-slate-700 truncate">
                            {{ auth()->user()->name ?? auth()->user()->email }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Role Aktif</dt>
                        <dd class="mt-0.5 font-mono font-medium text-slate-700">
                            @if (method_exists(auth()->user(), 'getRoleNames'))
                                {{ auth()->user()->getRoleNames()->implode(', ') ?: 'Tidak ada role' }}
                            @else
                                {{ auth()->user()->role ?? 'Tidak ditentukan' }}
                            @endif
                        </dd>
                    </div>
                </dl>
            @endauth

            <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}"
                   class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                    Kembali
                </a>

                <a href="{{ url('/') }}"
                   class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800">
                    Ke Beranda PICONS
                </a>
            </div>
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3.5 text-xs text-slate-400 sm:px-6">
            <span>PICONS — PICT Consumable Request</span>
            <span>HTTP 403</span>
        </div>
    </footer>
</body>
</html>
