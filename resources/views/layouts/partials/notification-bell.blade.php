{{-- Simpan di: resources/views/partials/notification-bell.blade.php --}}
@auth
<div x-data="notifBell()" class="sm:relative">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()"
            :aria-label="'Notifikasi, ' + unread + ' belum dibaca'"
            class="relative inline-flex items-center justify-center w-9 h-9 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-gray-100 transition">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
        <span x-show="unread > 0" x-cloak x-text="unread > 99 ? '99+' : unread"
              class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center"></span>
    </button>

    <div x-show="open" x-cloak x-transition @click.outside="open = false"
         class="absolute left-2 right-2 top-full sm:left-auto sm:right-0 sm:mt-2 sm:w-80 rounded-xl bg-white border border-gray-200 shadow-lg overflow-hidden z-30">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-900">Notifikasi</p>
            <button type="button" x-show="unread > 0" @click="readAll()" class="text-xs text-teal-600 hover:underline">Tandai semua dibaca</button>
        </div>
        <div class="max-h-96 overflow-y-auto">
            <template x-for="n in items" :key="n.id">
                <a :href="n.open_url" class="block px-4 py-3 border-b border-gray-100 hover:bg-gray-50"
                   :class="n.read ? '' : 'bg-emerald-50'">
                    <p class="text-sm font-medium text-gray-900" x-text="n.judul"></p>
                    <p class="text-xs text-gray-600" x-text="n.pesan"></p>
                    <p class="text-[11px] text-gray-400 mt-1" x-text="n.waktu"></p>
                </a>
            </template>
            <p x-show="items.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">Belum ada notifikasi.</p>
        </div>
    </div>
</div>

<script>
function notifBell() {
    return {
        open: false, unread: 0, items: [],
        init() {
            this.load();
            // cek tiap 30 detik, berhenti saat tab tidak dilihat (hemat limit hosting)
            setInterval(() => { if (!document.hidden) this.load(); }, 30000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.load(); });
        },
        async load() {
            try {
                const r = await fetch(@js(route('notifikasi.index', [], false)), { headers: { 'Accept': 'application/json' } });
                if (!r.ok) return;
                const d = await r.json();
                this.unread = d.unread;
                this.items = d.items;
            } catch (e) { /* coba lagi di putaran berikutnya */ }
        },
        async readAll() {
            await fetch(@js(route('notifikasi.readAll', [], false)), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
            });
            this.load();
        },
    };
}
</script>
@endauth