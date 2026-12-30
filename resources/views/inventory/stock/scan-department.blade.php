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
        .app { height: 100vh; height: 100dvh; }
        .safe-bottom { padding-bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px)); }
    </style>
</head>
<body class="bg-[#F3F4F7] text-[#0E1B33] antialiased">

    <div class="app flex flex-col overflow-hidden">
    <header class="shrink-0 bg-[#0E1B33] text-white px-4 pt-4 pb-4">
        <div class="max-w-md mx-auto">
            <div class="flex items-baseline justify-between gap-3">
                <h1 class="text-xl font-extrabold truncate">{{ $department->name }}</h1>
                <p class="shrink-0 text-xs text-[#D9BC7A]">{{ $stocks->count() }} items</p>
            </div>
            @if($stocks->isNotEmpty())
                <div class="relative mt-3">
                    <i data-lucide="search" class="absolute left-3.5 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-400"></i>
                    <input type="search" id="itemSearch" placeholder="Search by item name or code" aria-label="Search items"
                           class="w-full h-12 rounded-xl bg-white text-[#0E1B33] pl-11 pr-3 text-base focus:outline-none focus:ring-2 focus:ring-[#C9A45C]">
                </div>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div role="status" class="shrink-0 mx-4 mt-3 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-sm font-medium text-emerald-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="shrink-0 mx-4 mt-3 p-3 rounded-xl bg-red-50 border border-red-200 text-sm font-medium text-red-700">{{ $errors->first() }}</div>
    @endif

    <main class="flex-1 min-h-0 w-full max-w-md mx-auto flex flex-col">
        @if($stocks->isEmpty())
            <div class="text-center py-16">
                <i data-lucide="package-open" class="w-10 h-10 mx-auto text-[#C9A45C]"></i>
                <h2 class="mt-3 text-base font-bold">Cabinet is empty</h2>
                <p class="mt-1 text-sm text-slate-500">There are no items available here yet.</p>
            </div>
        @endif

        <p id="noResult" class="hidden text-center py-12 text-sm text-slate-500">No items found. Try another keyword.</p>

        <div id="grid" class="flex-1 min-h-0 overflow-y-auto grid grid-cols-2 gap-2 p-2 content-start">
            @foreach($stocks as $stock)
                @php($image = $stock->item->image_url)
                <article class="item-card bg-white rounded-xl border border-slate-200 p-3 flex flex-col"
                         data-search="{{ strtolower($stock->item->item_name . ' ' . $stock->item->item_code) }}"
                         data-id="{{ $stock->id }}"
                         data-name="{{ $stock->item->item_name }}"
                         data-max="{{ $stock->stock }}"
                         data-image="{{ $image }}"
                         data-unit="{{ $stock->item->unit->name ?? '' }}">
                    @if($image)
                        <button type="button" class="photo-btn shrink-0 mb-2" aria-label="View photo of {{ $stock->item->item_name }}">
                            <img src="{{ $image }}" alt="" loading="lazy" class="w-full aspect-square rounded-lg object-contain bg-slate-50">
                        </button>
                    @else
                        <div class="w-full aspect-square shrink-0 mb-2 rounded-lg bg-slate-100 flex items-center justify-center text-xs text-slate-400">No photo</div>
                    @endif
                    <h2 class="text-sm font-bold leading-snug line-clamp-2 break-words">{{ $stock->item->item_name }}</h2>
                    <p class="text-[11px] text-slate-400 truncate">{{ $stock->item->item_code }}</p>
                    <p class="mt-auto py-1.5 text-xs font-semibold truncate {{ $stock->stock <= 2 ? 'text-red-700' : ($stock->stock <= 5 ? 'text-[#8A6A24]' : 'text-slate-600') }}">
                        {{ $stock->stock }} {{ $stock->item->unit->name ?? '' }} left
                    </p>
                    <button type="button" class="add-btn shrink-0 w-full h-10 rounded-xl bg-[#0E1B33] text-white text-sm font-bold active:scale-95">Add</button>
                </article>
            @endforeach
        </div>
    </main>

    <footer class="shrink-0 w-full max-w-md mx-auto px-4 pt-2 safe-bottom">
        <button type="button" id="openSheet" class="w-full h-14 rounded-2xl bg-[#0E1B33] text-white text-base font-bold disabled:bg-slate-300"></button>
    </footer>
    </div>

    {{-- Foto ukuran penuh --}}
    <div id="photoModal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-[#0E1B33]/90 p-4" role="dialog" aria-modal="true" aria-label="Item photo">
        <img id="photoFull" src="" alt="" class="max-h-full max-w-full rounded-xl bg-white object-contain">
        <button type="button" class="absolute top-4 right-4 w-11 h-11 rounded-full bg-white text-xl font-bold" aria-label="Close photo">×</button>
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

                <label for="userSearch" class="block text-sm font-bold mb-2">Your name</label>
                <div class="mb-5">
                    <input type="text" id="userSearch" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="userList"
                           autocomplete="off" required placeholder="Type to search your name"
                           class="w-full h-14 rounded-2xl border border-slate-200 bg-white px-4 text-base focus:outline-none focus:border-[#C9A45C]">
                    <input type="hidden" name="user_id" id="userId" value="{{ old('user_id') }}">

                    <ul id="userList" role="listbox" aria-label="Names" class="hidden mt-2 max-h-56 overflow-y-auto rounded-2xl border border-slate-200 divide-y divide-slate-100">
                        @foreach($users as $user)
                            <li id="user-{{ $user->id }}" role="option" data-id="{{ $user->id }}" class="px-4 py-3 text-base cursor-pointer">{{ $user->name }}{{ $user->department ? ' (' . $user->department->name . ')' : '' }}</li>
                        @endforeach
                    </ul>
                    <p id="userEmpty" class="hidden mt-2 text-sm text-slate-500">No matching name.</p>
                </div>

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

        // Lihat foto ukuran penuh
        const photoModal = document.getElementById('photoModal');
        const showPhoto = src => {
            document.getElementById('photoFull').src = src;
            photoModal.classList.replace('hidden', 'flex');
        };
        photoModal.addEventListener('click', e => {
            if (e.target.id !== 'photoFull') photoModal.classList.replace('flex', 'hidden');
        });
        cards.forEach(card => card.querySelector('.photo-btn')?.addEventListener('click', () => showPhoto(card.dataset.image)));

        function render() {
            list.replaceChildren();

            cart.forEach((qty, id) => {
                const { name, max, unit, image } = cardById(id).dataset;
                const row = el('li', 'py-4');
                const head = el('div', 'flex items-center gap-3 mb-2');

                if (image) {
                    const thumb = el('img', 'w-14 h-14 shrink-0 rounded-lg object-contain bg-slate-50 cursor-pointer');
                    thumb.src = image;
                    thumb.alt = name;
                    thumb.addEventListener('click', () => showPhoto(image));
                    head.append(thumb);
                }

                const info = el('div', 'min-w-0');
                info.append(el('p', 'text-sm font-bold break-words', name));
                info.append(el('p', 'text-xs text-slate-500', `${max} ${unit} available`));
                head.append(info);
                row.append(head);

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

            const openSheet = document.getElementById('openSheet');
            openSheet.disabled = cart.size === 0;
            openSheet.textContent = cart.size ? `Review request (${cart.size})` : 'Add items to your request';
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

        // Pencarian nama pengambil
        const userSearch = document.getElementById('userSearch');
        const userId = document.getElementById('userId');
        const userList = document.getElementById('userList');
        const userEmpty = document.getElementById('userEmpty');
        const options = [...userList.children];
        let active = null;

        const visibleOptions = () => options.filter(o => !o.classList.contains('hidden'));
        const validateUser = () => userSearch.setCustomValidity(userId.value ? '' : 'Please choose a name from the list.');

        function setActive(option) {
            active?.classList.remove('bg-[#F8F1E1]');
            active = option || null;
            active?.classList.add('bg-[#F8F1E1]');
            active?.scrollIntoView({ block: 'nearest' });
            active ? userSearch.setAttribute('aria-activedescendant', active.id) : userSearch.removeAttribute('aria-activedescendant');
        }

        function showList(open) {
            userList.classList.toggle('hidden', !open || visibleOptions().length === 0);
            userEmpty.classList.toggle('hidden', !open || visibleOptions().length > 0);
            userSearch.setAttribute('aria-expanded', open);
            if (!open) setActive(null);
        }

        function filterUsers(term) {
            const words = term.toLowerCase().split(/\s+/).filter(Boolean);
            options.forEach(o => o.classList.toggle('hidden', !words.every(w => o.textContent.toLowerCase().includes(w))));
            setActive(null);
            showList(true);
        }

        function chooseUser(option) {
            userId.value = option.dataset.id;
            userSearch.value = option.textContent.trim();
            options.forEach(o => o.setAttribute('aria-selected', o === option));
            validateUser();
            showList(false);
        }

        userSearch.addEventListener('focus', () => filterUsers(''));
        userSearch.addEventListener('click', () => { if (userSearch.getAttribute('aria-expanded') !== 'true') filterUsers(''); });
        userSearch.addEventListener('input', () => {
            userId.value = '';
            validateUser();
            filterUsers(userSearch.value);
        });
        userSearch.addEventListener('blur', () => showList(false));
        userSearch.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const shown = visibleOptions();
                if (!shown.length) return;
                const step = e.key === 'ArrowDown' ? 1 : -1;
                const index = shown.indexOf(active);
                const next = index < 0 ? (step > 0 ? 0 : shown.length - 1) : (index + step + shown.length) % shown.length;
                showList(true);
                setActive(shown[next]);
            } else if (e.key === 'Enter' && userSearch.getAttribute('aria-expanded') === 'true') {
                e.preventDefault();
                const pick = active || (visibleOptions().length === 1 ? visibleOptions()[0] : null);
                if (pick) chooseUser(pick);
            } else if (e.key === 'Escape') {
                showList(false);
            }
        });

        userList.addEventListener('mousedown', e => e.preventDefault()); // fokus tetap di input saat memilih
        userList.addEventListener('click', e => {
            const option = e.target.closest('[role="option"]');
            if (option) chooseUser(option);
        });

        const oldUser = options.find(o => o.dataset.id === userId.value);
        if (oldUser) chooseUser(oldUser); else userId.value = '';
        validateUser();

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
            document.getElementById('grid').scrollTop = 0;
            document.getElementById('noResult').classList.toggle('hidden', visible > 0);
        });
    </script>
</body>
</html>