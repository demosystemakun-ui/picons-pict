<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0E1B33">
    <title>Ambil Barang - {{ $stock->item->item_name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; -webkit-tap-highlight-color: transparent; }
        input[type=number] { -moz-appearance: textfield; appearance: textfield; }
        input::-webkit-inner-spin-button, input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        .safe-bottom { padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px)); }
    </style>
</head>
<body class="min-h-screen bg-[#F3F4F7] text-[#0E1B33] antialiased">

<div class="max-w-md mx-auto min-h-screen flex flex-col">

    {{-- HEADER --}}
    <header class="bg-[#0E1B33] text-white px-6 pt-6 pb-24 rounded-b-[2rem]">
        <div class="flex items-center gap-3">
            <a href="{{ url()->previous() }}" aria-label="Kembali"
               class="w-11 h-11 rounded-full border border-white/15 flex items-center justify-center active:bg-white/10">
                <i data-lucide="chevron-left" class="w-5 h-5"></i>
            </a>
            <h1 class="text-base font-semibold">Ambil Barang</h1>
        </div>

        <div class="mt-7">
            <h2 class="text-2xl font-extrabold leading-snug break-words">{{ $stock->item->item_name }}</h2>
            <p class="mt-1 text-sm text-[#D9BC7A] tracking-wide">{{ $stock->item->item_code }}</p>
        </div>
    </header>

    <main class="flex-1 flex flex-col px-5 -mt-16">

        {{-- SISA STOK --}}
        <div class="bg-white rounded-2xl px-5 py-4 flex items-center justify-between shadow-[0_18px_40px_-18px_rgba(14,27,51,0.35)] border-t-2 border-[#C9A45C]">
            <div>
                <p class="text-sm text-slate-500">Sisa stok</p>
                <p class="text-4xl font-extrabold tabular-nums leading-tight">{{ $stock->stock }}</p>
            </div>
            <div class="w-12 h-12 rounded-full bg-[#F8F1E1] flex items-center justify-center">
                <i data-lucide="package" class="w-6 h-6 text-[#9A7830]"></i>
            </div>
        </div>

        {{-- ALERT --}}
        @if(session('error'))
            <div role="alert" class="mt-4 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div role="alert" class="mt-4 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <form id="takeForm" action="{{ route('inventory.scan.submit', $stock->id) }}" method="POST" class="flex-1 flex flex-col mt-6">
            @csrf

            {{-- JUMLAH --}}
            <label for="used_stock" class="text-sm font-bold mb-2">Jumlah yang diambil</label>
            <div class="flex items-center gap-3 bg-white rounded-2xl border border-slate-200 p-2 focus-within:border-[#C9A45C]">
                <button type="button" id="btnMinus" aria-label="Kurangi"
                        class="w-14 h-14 shrink-0 rounded-xl bg-slate-100 flex items-center justify-center active:scale-95 disabled:opacity-30">
                    <i data-lucide="minus" class="w-6 h-6"></i>
                </button>
                <input type="number" id="used_stock" name="used_stock" inputmode="numeric"
                       value="{{ old('used_stock', 1) }}" min="1" max="{{ $stock->stock }}" required
                       class="min-w-0 flex-1 text-center text-4xl font-extrabold tabular-nums bg-transparent border-0 focus:ring-0 focus:outline-none">
                <button type="button" id="btnPlus" aria-label="Tambah"
                        class="w-14 h-14 shrink-0 rounded-xl bg-[#0E1B33] text-white flex items-center justify-center active:scale-95 disabled:opacity-30">
                    <i data-lucide="plus" class="w-6 h-6"></i>
                </button>
            </div>

            {{-- KEPERLUAN --}}
            <label for="purpose" class="text-sm font-bold mt-5 mb-2">Keperluan</label>
            <textarea id="purpose" name="purpose" rows="3" required placeholder="Contoh: untuk cetak laporan bulanan"
                      class="w-full rounded-2xl bg-white border border-slate-200 p-4 text-base placeholder:text-slate-400 focus:outline-none focus:ring-0 focus:border-[#C9A45C]">{{ old('purpose') }}</textarea>

            {{-- PENGAMBIL --}}
            <div class="mt-5 flex items-center gap-3 py-4 border-y border-slate-200">
                <div class="w-11 h-11 rounded-full bg-[#0E1B33] text-[#D9BC7A] flex items-center justify-center font-bold shrink-0">
                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <p class="text-xs text-slate-500">Diambil oleh</p>
                    <p class="text-sm font-bold truncate">{{ auth()->user()->name }}</p>
                </div>
            </div>

            {{-- TOMBOL --}}
            <div class="mt-auto sticky bottom-0 bg-[#F3F4F7] pt-4 safe-bottom">
                <button type="submit" id="btnSubmit" @disabled($stock->stock < 1)
                        class="w-full h-14 rounded-2xl bg-[#0E1B33] text-white text-base font-bold shadow-lg active:scale-[0.99] focus-visible:ring-4 focus-visible:ring-[#C9A45C]/50 disabled:bg-slate-300 disabled:shadow-none">
                    {{ $stock->stock < 1 ? 'Stok habis' : 'Konfirmasi ambil' }}
                </button>
                <a href="{{ url()->previous() }}" class="block text-center py-3 mt-1 text-sm font-semibold text-slate-500">
                    Batal
                </a>
            </div>
        </form>
    </main>
</div>

<script>
    if (window.lucide) lucide.createIcons();

    const qty = document.getElementById('used_stock');
    const minus = document.getElementById('btnMinus');
    const plus = document.getElementById('btnPlus');
    const max = Number(qty.max);

    function sync() {
        const value = Number(qty.value);
        minus.disabled = value <= 1;
        plus.disabled = value >= max;
    }

    function step(delta) {
        qty.value = Math.min(Math.max((Number(qty.value) || 0) + delta, 1), Math.max(max, 1));
        sync();
    }

    minus.addEventListener('click', () => step(-1));
    plus.addEventListener('click', () => step(1));
    qty.addEventListener('input', sync);
    sync();

    // Cegah data terkirim dua kali
    const form = document.getElementById('takeForm');
    const submit = document.getElementById('btnSubmit');
    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.textContent = 'Memproses...';
    });
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) location.reload();
    });
</script>
</body>
</html>