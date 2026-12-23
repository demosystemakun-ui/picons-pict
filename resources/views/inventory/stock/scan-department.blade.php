<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0E1B33">
    <title>Katalog Barang - {{ $department->name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; -webkit-tap-highlight-color: transparent; }
        input[type=number] { -moz-appearance: textfield; appearance: textfield; }
        input::-webkit-inner-spin-button, input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        .safe-bottom { padding-bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px)); }
    </style>
</head>
<body class="min-h-screen bg-[#F3F4F7] text-[#0E1B33] antialiased">

    <header class="bg-[#0E1B33] text-white px-5 pt-7 pb-10">
        <div class="max-w-md mx-auto">
            <p class="text-sm text-[#D9BC7A]">Lemari departemen</p>
            <h1 class="mt-1 text-3xl font-extrabold break-words">{{ $department->name }}</h1>
            <p class="mt-2 text-sm text-slate-300">{{ $stocks->count() }} barang. Pilih yang ingin Anda ambil.</p>
        </div>
    </header>

    {{-- PENCARIAN (tetap di atas saat di-scroll) --}}
    @if($stocks->isNotEmpty())
        <div class="sticky top-0 z-30 -mt-6 px-5 py-2">
            <div class="max-w-md mx-auto relative">
                <i data-lucide="search" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-400"></i>
                <input type="search" id="itemSearch" placeholder="Cari nama atau kode barang" aria-label="Cari barang"
                       class="w-full h-14 rounded-2xl bg-white pl-12 pr-4 text-base border border-slate-200 shadow-[0_14px_30px_-16px_rgba(14,27,51,0.45)] focus:outline-none focus:border-[#C9A45C]">
            </div>
        </div>
    @endif

    <main class="max-w-md mx-auto px-5 pt-3 pb-10 space-y-3">
        @if(session('success'))
            <div role="status" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-sm font-medium text-emerald-700">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div role="alert" class="p-4 rounded-2xl bg-red-50 border border-red-200 text-sm font-medium text-red-700">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="p-4 rounded-2xl bg-red-50 border border-red-200 text-sm font-medium text-red-700">{{ $errors->first() }}</div>
        @endif

        @forelse($stocks as $stock)
            <article class="item-card bg-white rounded-2xl border border-slate-200/80 p-4 flex items-center gap-4"
                     data-search="{{ strtolower($stock->item->item_name . ' ' . $stock->item->item_code) }}">
                <div class="min-w-0 flex-1">
                    <h2 class="text-[15px] font-bold leading-snug break-words">{{ $stock->item->item_name }}</h2>
                    <p class="text-xs text-slate-400 mt-0.5">{{ $stock->item->item_code }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-slate-600">Sisa <b class="tabular-nums text-[#0E1B33]">{{ $stock->stock }}</b> {{ $stock->item->unit->name ?? '' }}</span>
                        @if($stock->stock < 1)
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-500">Habis</span>
                        @elseif($stock->stock <= 2)
                            <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">Hampir habis</span>
                        @elseif($stock->stock <= 5)
                            <span class="rounded-full bg-[#F8F1E1] px-2 py-0.5 text-xs font-semibold text-[#8A6A24]">Menipis</span>
                        @endif
                    </div>
                </div>
                <button type="button" onclick="openTakeModal(this)" @disabled($stock->stock < 1)
                        data-action="{{ \Illuminate\Support\Facades\URL::signedRoute('inventory.scan.item', $stock->id, null, false) }}"
                        data-name="{{ $stock->item->item_name }}"
                        data-max="{{ $stock->stock }}"
                        data-unit="{{ $stock->item->unit->name ?? '' }}"
                        class="shrink-0 h-12 px-5 rounded-xl bg-[#0E1B33] text-white text-sm font-bold active:scale-95 disabled:bg-slate-200 disabled:text-slate-400">
                    Ambil
                </button>
            </article>
        @empty
            <div class="text-center py-16">
                <i data-lucide="package-open" class="w-10 h-10 mx-auto text-[#C9A45C]"></i>
                <h2 class="mt-3 text-base font-bold">Stok kosong</h2>
                <p class="mt-1 text-sm text-slate-500">Belum ada barang yang tersedia di lemari ini.</p>
            </div>
        @endforelse

        <p id="noResult" class="hidden text-center py-12 text-sm text-slate-500">Barang tidak ditemukan. Coba kata kunci lain.</p>
    </main>

    {{-- BOTTOM SHEET --}}
    <div id="takeModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="modalItemName">
        <div class="absolute inset-0 bg-[#0E1B33]/70" onclick="closeTakeModal()"></div>
        <div class="absolute inset-x-0 bottom-0 max-w-md mx-auto max-h-[92%] overflow-y-auto bg-white rounded-t-[2rem] px-5 pt-3 safe-bottom shadow-2xl">
            <div class="w-12 h-1.5 rounded-full bg-slate-200 mx-auto mb-4"></div>

            <div class="flex items-start justify-between gap-3 pb-4 mb-5 border-b border-slate-100">
                <div class="min-w-0">
                    <h2 id="modalItemName" class="text-lg font-extrabold leading-snug break-words"></h2>
                    <p class="text-sm text-slate-500 mt-1">Tersedia <span id="modalMaxStock">0</span> <span id="modalUnit"></span></p>
                </div>
                <button type="button" onclick="closeTakeModal()" aria-label="Tutup" class="shrink-0 w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form id="takeForm" method="POST">
                @csrf

                <label for="modalQtyInput" class="block text-sm font-bold mb-2">Jumlah</label>
                <div class="flex items-center gap-3 rounded-2xl border border-slate-200 p-2 mb-5 focus-within:border-[#C9A45C]">
                    <button type="button" onclick="stepQty(-1)" aria-label="Kurangi" class="w-14 h-14 shrink-0 rounded-xl bg-slate-100 flex items-center justify-center active:scale-95">
                        <i data-lucide="minus" class="w-6 h-6"></i>
                    </button>
                    <input type="number" name="quantity_used" id="modalQtyInput" value="1" min="1" required inputmode="numeric"
                           class="min-w-0 flex-1 text-center text-3xl font-extrabold bg-transparent focus:outline-none">
                    <button type="button" onclick="stepQty(1)" aria-label="Tambah" class="w-14 h-14 shrink-0 rounded-xl bg-[#0E1B33] text-white flex items-center justify-center active:scale-95">
                        <i data-lucide="plus" class="w-6 h-6"></i>
                    </button>
                </div>

                <label for="userSelect" class="block text-sm font-bold mb-2">Nama pengambil</label>
                <select name="user_id" id="userSelect" required class="w-full h-14 mb-5 rounded-2xl border border-slate-200 bg-white px-4 text-base focus:outline-none focus:border-[#C9A45C]">
                    <option value="">Pilih nama</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>
                            {{ $user->name }}{{ $user->department ? ' (' . $user->department->name . ')' : '' }}
                        </option>
                    @endforeach
                </select>

                <label for="usedDate" class="block text-sm font-bold mb-2">Tanggal</label>
                <input type="date" name="used_date" id="usedDate" required
                       value="{{ old('used_date', $defaultDate) }}" max="{{ $defaultDate }}"
                       class="w-full h-14 mb-5 rounded-2xl border border-slate-200 bg-white px-4 text-base focus:outline-none focus:border-[#C9A45C]">

                <label for="notes" class="block text-sm font-bold mb-2">Keperluan</label>
                <textarea name="notes" id="notes" rows="2" required maxlength="255" placeholder="Contoh: untuk cetak dokumen"
                          class="w-full mb-6 rounded-2xl border border-slate-200 p-4 text-base resize-none focus:outline-none focus:border-[#C9A45C]">{{ old('notes') }}</textarea>

                <button type="submit" id="submitBtn" class="w-full h-14 rounded-2xl bg-[#0E1B33] text-white text-base font-bold shadow-lg disabled:opacity-60">
                    Konfirmasi ambil
                </button>
            </form>
        </div>
    </div>

    <script>
        if (window.lucide) lucide.createIcons();

        const modal = document.getElementById('takeModal');
        const qty = document.getElementById('modalQtyInput');

        function openTakeModal(button) {
            document.getElementById('takeForm').action = button.dataset.action;
            document.getElementById('modalItemName').textContent = button.dataset.name;
            document.getElementById('modalMaxStock').textContent = button.dataset.max;
            document.getElementById('modalUnit').textContent = button.dataset.unit;
            qty.max = button.dataset.max;
            qty.value = 1;
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeTakeModal() {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }

        function stepQty(delta) {
            qty.value = Math.min(Math.max((Number(qty.value) || 0) + delta, 1), Number(qty.max));
        }

        // Cegah dobel klik yang membuat stok terpotong dua kali
        document.getElementById('takeForm').addEventListener('submit', function () {
            const button = document.getElementById('submitBtn');
            button.disabled = true;
            button.textContent = 'Memproses...';
        });
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });

        document.getElementById('itemSearch')?.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            let visible = 0;
            document.querySelectorAll('.item-card').forEach(card => {
                const match = card.dataset.search.includes(term);
                card.classList.toggle('hidden', !match);
                if (match) visible++;
            });
            document.getElementById('noResult').classList.toggle('hidden', visible > 0);
        });
    </script>
</body>
</html>