<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Barang - {{ $department->name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>* { -webkit-tap-highlight-color: transparent; }</style>
</head>
<body class="bg-slate-50 min-h-screen">

    <header class="bg-blue-600 px-4 py-5 text-white shadow-md sticky top-0 z-40">
        <div class="max-w-md mx-auto">
            <p class="text-blue-200 text-xs mb-1">Lemari / Departemen:</p>
            <h1 class="text-xl font-bold">{{ $department->name }}</h1>
            <p class="text-xs mt-1 text-blue-100">Pilih barang yang ingin Anda ambil.</p>
        </div>
    </header>

    <main class="max-w-md mx-auto p-4 space-y-4">
        @if(session('success'))
            <div class="p-4 bg-emerald-50 text-emerald-700 rounded-xl border border-emerald-200 text-sm font-medium">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="p-4 bg-red-50 text-red-700 rounded-xl border border-red-200 text-sm font-medium">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="p-4 bg-red-50 text-red-700 rounded-xl border border-red-200 text-sm font-medium">{{ $errors->first() }}</div>
        @endif

        @if($stocks->isNotEmpty())
            <input type="search" id="itemSearch" placeholder="Cari nama atau kode barang"
                   class="w-full rounded-xl border border-gray-300 bg-white p-3 text-base">
        @endif

        @forelse($stocks as $stock)
            <div class="item-card bg-white rounded-xl border border-gray-200 p-4 shadow-sm flex items-center justify-between gap-4"
                 data-search="{{ strtolower($stock->item->item_name . ' ' . $stock->item->item_code) }}">
                <div>
                    <h3 class="font-bold text-gray-800 text-sm leading-tight">{{ $stock->item->item_name }}</h3>
                    <p class="text-xs text-gray-500 font-mono mt-0.5">{{ $stock->item->item_code }}</p>
                    <p class="text-xs text-gray-600 mt-1">Sisa:
                        <span class="font-bold {{ $stock->stock > 5 ? 'text-emerald-600' : 'text-red-500' }}">{{ $stock->stock }}</span>
                        {{ $stock->item->unit->name ?? '' }}
                    </p>
                </div>
                <button type="button" onclick="openTakeModal(this)"
                        data-action="{{ \Illuminate\Support\Facades\URL::signedRoute('inventory.scan.item', $stock->id, null, false) }}"
                        data-name="{{ $stock->item->item_name }}"
                        data-max="{{ $stock->stock }}"
                        class="px-5 py-3 bg-blue-600 text-white text-sm font-semibold rounded-lg shrink-0">
                    Ambil
                </button>
            </div>
        @empty
            <div class="text-center py-12">
                <h3 class="text-base font-medium text-gray-800">Stok Kosong</h3>
                <p class="text-gray-500 text-sm mt-1">Belum ada barang yang tersedia di lemari ini.</p>
            </div>
        @endforelse
    </main>

    <div id="takeModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-gray-900/60" onclick="closeTakeModal()"></div>
        <div class="relative z-10 flex items-center justify-center min-h-full p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl">
                <div class="flex justify-between items-start mb-4 gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900" id="modalItemName"></h3>
                        <p class="text-xs text-gray-500">Maksimal: <span id="modalMaxStock">0</span></p>
                    </div>
                    <button type="button" onclick="closeTakeModal()" aria-label="Tutup" class="text-gray-500 bg-gray-100 rounded-full p-1.5">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form id="takeForm" method="POST">
                    @csrf

                    <label for="userSelect" class="block text-sm font-semibold text-gray-700 mb-2">Nama Pengambil</label>
                    <select name="user_id" id="userSelect" required class="w-full mb-4 rounded-xl border border-gray-300 bg-white p-3 text-base">
                        <option value="">-- Pilih nama --</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>
                                {{ $user->name }}{{ $user->department ? ' (' . $user->department->name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>

                    <label for="usedDate" class="block text-sm font-semibold text-gray-700 mb-2">Tanggal</label>
                    <input type="date" name="used_date" id="usedDate" required
                           value="{{ old('used_date', $defaultDate) }}" max="{{ $defaultDate }}"
                           class="w-full mb-4 rounded-xl border border-gray-300 bg-white p-3 text-base">

                    <label for="modalQtyInput" class="block text-sm font-semibold text-gray-700 mb-2">Jumlah</label>
                    <input type="number" name="quantity_used" id="modalQtyInput" value="1" min="1" required inputmode="numeric"
                           class="w-full mb-4 text-center text-2xl font-bold h-14 rounded-xl border-2 border-blue-500 bg-blue-50 text-blue-700">

                    <label for="notes" class="block text-sm font-semibold text-gray-700 mb-2">Keperluan</label>
                    <textarea name="notes" id="notes" rows="2" required maxlength="255" placeholder="Contoh: Untuk cetak dokumen"
                              class="w-full mb-6 rounded-xl border border-gray-300 bg-gray-50 p-3 text-base resize-none">{{ old('notes') }}</textarea>

                    <button type="submit" id="submitBtn" class="w-full bg-blue-600 text-white font-bold h-12 rounded-xl disabled:opacity-60">
                        Konfirmasi Ambil
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        if (window.lucide) lucide.createIcons();

        function openTakeModal(button) {
            document.getElementById('takeForm').action = button.dataset.action;
            document.getElementById('modalItemName').textContent = button.dataset.name;
            document.getElementById('modalMaxStock').textContent = button.dataset.max;

            const qty = document.getElementById('modalQtyInput');
            qty.max = button.dataset.max;
            qty.value = 1;

            document.getElementById('takeModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeTakeModal() {
            document.getElementById('takeModal').classList.add('hidden');
            document.body.style.overflow = '';
        }

        // Cegah dobel klik yang membuat stok terpotong dua kali
        document.getElementById('takeForm').addEventListener('submit', function () {
            document.getElementById('submitBtn').disabled = true;
        });

        document.getElementById('itemSearch')?.addEventListener('input', function () {
            const term = this.value.toLowerCase();
            document.querySelectorAll('.item-card').forEach(card => {
                card.classList.toggle('hidden', !card.dataset.search.includes(term));
            });
        });
    </script>
</body>
</html>