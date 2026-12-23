<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0E1B33">
    <title>Item Catalog - {{ $department->name }}</title>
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
            <p class="text-sm text-[#D9BC7A]">Department cabinet</p>
            <h1 class="mt-1 text-3xl font-extrabold break-words">{{ $department->name }}</h1>
            <p class="mt-2 text-sm text-slate-300">{{ $stocks->count() }} items. Add everything you need, then submit once.</p>
        </div>
    </header>

    @if($stocks->isNotEmpty())
        <div class="sticky top-0 z-30 -mt-6 px-5 py-2">
            <div class="max-w-md mx-auto relative">
                <i data-lucide="search" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-400"></i>
                <input type="search" id="itemSearch" placeholder="Search by item name or code" aria-label="Search items"
                       class="w-full h-14 rounded-2xl bg-white pl-12 pr-4 text-base border border-slate-200 shadow-[0_14px_30px_-16px_rgba(14,27,51,0.45)] focus:outline-none focus:border-[#C9A45C]">
            </div>
        </div>
    @endif

    <main class="max-w-md mx-auto px-5 pt-3 pb-32 space-y-3">
        @if(session('success'))
            <div role="status" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-sm font-medium text-emerald-700">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="p-4 rounded-2xl bg-red-50 border border-red-200 text-sm font-medium text-red-700">{{ $errors->first() }}</div>
        @endif

        @forelse($stocks as $stock)
            <article class="item-card bg-white rounded-2xl border border-slate-200/80 p-4 flex items-center gap-4"
                     data-search="{{ strtolower($stock->item->item_name . ' ' . $stock->item->item_code) }}"
                     data-id="{{ $stock->id }}"
                     data-name="{{ $stock->item->item_name }}"
                     data-max="{{ $stock->stock }}"
                     data-unit="{{ $stock->item->unit->name ?? '' }}">
                <div class="min-w-0 flex-1">
                    <h2 class="text-[15px] font-bold leading-snug break-words">{{ $stock->item->item_name }}</h2>
                    <p class="text-xs text-slate-400 mt-0.5">{{ $stock->item->item_code }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-slate-600"><b class="tabular-nums text-[#0E1B33]">{{ $stock->stock }}</b> {{ $stock->item->unit->name ?? '' }} left</span>
                        @if($stock->stock <= 2)
                            <span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700">Almost out</span>
                        @elseif($stock->stock <= 5)
                            <span class="rounded-full bg-[#F8F1E1] px-2 py-0.5 text-xs font-semibold text-[#8A6A24]">Low stock</span>
                        @endif
                    </div>
                </div>
                <button type="button" class="add-btn shrink-0 h-12 px-5 rounded-xl bg-[#0E1B33] text-white text-sm font-bold active:scale-95">Add</button>
            </article>
        @empty
            <div class="text-center py-16">
                <i data-lucide="package-open" class="w-10 h-10 mx-auto text-[#C9A45C]"></i>
                <h2 class="mt-3 text-base font-bold">Cabinet is empty</h2>
                <p class="mt-1 text-sm text-slate-500">There are no items available here yet.</p>
            </div>
        @endforelse

        <p id="noResult" class="hidden text-center py-12 text-sm text-slate-500">No items found. Try another keyword.</p>
    </main>

    <div id="cartBar" class="hidden fixed inset-x-0 bottom-0 z-40 px-5 pt-3 safe-bottom bg-[#F3F4F7]">
        <button type="button" id="openSheet" class="block w-full max-w-md mx-auto h-14 rounded-2xl bg-[#0E1B33] text-white text-base font-bold shadow-lg"></button>
    </div>

    <div id="takeModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="sheetTitle">
        <div class="absolute inset-0 bg-[#0E1B33]/70" data-close></div>
        <div class="absolute inset-x-0 bottom-0 max-w-md mx-auto max-h-[92%] overflow-y-auto bg-white rounded-t-[2rem] px-5 pt-5 safe-bottom shadow-2xl">
            <div class="flex items-center justify-between gap-3 pb-4 border-b border-slate-100">
                <h2 id="sheetTitle" class="text-lg font-extrabold">Your request</h2>
                <button type="button" data-close aria-label="Close" class="shrink-0 w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form id="takeForm" method="POST" action="{{ route('inventory.scan.item', $department->id) }}">
                @csrf

                <ul id="cartList" class="divide-y divide-slate-100 mb-5"></ul>

                <label for="userSelect" class="block text-sm font-bold mb-2">Your name</label>
                <select name="user_id" id="userSelect" required class="w-full h-14 mb-5 rounded-2xl border border-slate-200 bg-white px-4 text-base focus:outline-none focus:border-[#C9A45C]">
                    <option value="">Select your name</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>
                            {{ $user->name }}{{ $user->department ? ' (' . $user->department->name . ')' : '' }}
                        </option>
                    @endforeach
                </select>

                <label for="usedDate" class="block text-sm font-bold mb-2">Date</label>
                <input type="date" name="used_date" id="usedDate" required
                       value="{{ old('used_date', $defaultDate) }}" max="{{ $defaultDate }}"
                       class="w-full h-14 mb-5 rounded-2xl border border-slate-200 bg-white px-4 text-base focus:outline-none focus:border-[#C9A45C]">

                <label for="notes" class="block text-sm font-bold mb-2">Purpose</label>
                <textarea name="notes" id="notes" rows="2" required maxlength="255" placeholder="e.g. for printing documents"
                          class="w-full mb-6 rounded-2xl border border-slate-200 p-4 text-base resize-none focus:outline-none focus:border-[#C9A45C]">{{ old('notes') }}</textarea>

                <button type="submit" id="submitBtn" class="w-full h-14 rounded-2xl bg-[#0E1B33] text-white text-base font-bold shadow-lg disabled:opacity-60">
                    Confirm request
                </button>
            </form>
        </div>
    </div>

    <script>
        if (window.lucide) lucide.createIcons();

        const modal = document.getElementById('takeModal');
        const list = document.getElementById('cartList');
        const cards = [...document.querySelectorAll('.item-card')];
        const cart = new Map(); // id stok => jumlah
        const oldItems = {!! json_encode((object) old('items', []), JSON_HEX_TAG) !!};

        const cardById = id => cards.find(c => c.dataset.id === id);
        const clamp = (value, max) => Math.min(Math.max(parseInt(value, 10) || 1, 1), max);

        function el(tag, className, text) {
            const node = document.createElement(tag);
            node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function render() {
            list.replaceChildren();

            cart.forEach((qty, id) => {
                const { name, max, unit } = cardById(id).dataset;
                const row = el('li', 'py-4');
                row.append(el('p', 'text-sm font-bold break-words', name));
                row.append(el('p', 'text-xs text-slate-500 mb-2', `${max} ${unit} available`));

                const controls = el('div', 'flex items-center gap-2');
                const input = el('input', 'w-20 h-11 rounded-xl border border-slate-200 text-center text-lg font-bold');
                Object.assign(input, { type: 'number', name: `items[${id}]`, value: qty, min: 1, max, required: true, inputMode: 'numeric' });
                input.setAttribute('aria-label', `Quantity of ${name}`);
                input.addEventListener('change', () => {
                    input.value = clamp(input.value, Number(max));
                    cart.set(id, Number(input.value));
                });

                const step = (label, delta) => {
                    const b = el('button', 'w-11 h-11 rounded-xl bg-slate-100 text-xl font-bold', label);
                    b.type = 'button';
                    b.setAttribute('aria-label', (delta > 0 ? 'Increase ' : 'Decrease ') + name);
                    b.addEventListener('click', () => {
                        input.value = clamp(Number(input.value) + delta, Number(max));
                        cart.set(id, Number(input.value));
                    });
                    return b;
                };

                const remove = el('button', 'ml-auto h-11 px-3 text-sm font-semibold text-red-700', 'Remove');
                remove.type = 'button';
                remove.addEventListener('click', () => { cart.delete(id); render(); });

                controls.append(step('−', -1), input, step('+', 1), remove);
                row.append(controls);
                list.append(row);
            });

            cards.forEach(card => {
                const added = cart.has(card.dataset.id);
                const btn = card.querySelector('.add-btn');
                btn.textContent = added ? 'Added ✓' : 'Add';
                btn.setAttribute('aria-pressed', added);
                btn.classList.toggle('bg-[#0E1B33]', !added);
                btn.classList.toggle('bg-emerald-600', added);
            });

            document.getElementById('cartBar').classList.toggle('hidden', cart.size === 0);
            document.getElementById('openSheet').textContent = `Review request (${cart.size})`;
            if (cart.size === 0) toggleSheet(false);
        }

        function toggleSheet(open) {
            modal.classList.toggle('hidden', !open);
            document.body.style.overflow = open ? 'hidden' : '';
        }

        cards.forEach(card => card.querySelector('.add-btn').addEventListener('click', () => {
            const id = card.dataset.id;
            cart.has(id) ? cart.delete(id) : cart.set(id, 1);
            render();
        }));

        document.getElementById('openSheet').addEventListener('click', () => toggleSheet(true));
        document.querySelectorAll('[data-close]').forEach(n => n.addEventListener('click', () => toggleSheet(false)));

        // Kembalikan isi keranjang kalau validasi gagal
        Object.entries(oldItems).forEach(([id, qty]) => {
            const card = cardById(id);
            if (card) cart.set(id, clamp(qty, Number(card.dataset.max)));
        });
        render();

        // Cegah dobel klik yang membuat stok terpotong dua kali
        document.getElementById('takeForm').addEventListener('submit', () => {
            const button = document.getElementById('submitBtn');
            button.disabled = true;
            button.textContent = 'Processing...';
        });
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });

        document.getElementById('itemSearch')?.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            let visible = 0;
            cards.forEach(card => {
                const match = card.dataset.search.includes(term);
                card.classList.toggle('hidden', !match);
                if (match) visible++;
            });
            document.getElementById('noResult').classList.toggle('hidden', visible > 0);
        });
    </script>
</body>
</html>