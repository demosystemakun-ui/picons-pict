{{-- Save to: resources/views/layouts/partials/notification-bell.blade.php --}}
@auth
<div x-data="notifBell()" class="sm:relative">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()"
            :aria-label="'Notifications, ' + unread + ' unread'"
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
            <p class="text-sm font-semibold text-gray-900">Notifications</p>
            <button type="button" x-show="unread > 0" @click="readAll()" class="text-xs text-teal-600 hover:underline">Mark all as read</button>
        </div>
        <div class="max-h-96 overflow-y-auto">
            <template x-for="n in items" :key="n.id">
                <a :href="n.open_url" class="block px-4 py-3 border-b border-gray-100 hover:bg-gray-50"
                   :class="n.read ? '' : 'bg-emerald-50'">
                    <p class="text-sm font-medium text-gray-900" x-text="n.title"></p>
                    <p class="text-xs text-gray-600" x-text="n.message"></p>
                    <p class="text-[11px] text-gray-400 mt-1" x-text="n.time"></p>
                </a>
            </template>
            <p x-show="items.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">No notifications yet.</p>
        </div>
    </div>
</div>

<script>
function notifBell() {
    return {
        open: false, unread: 0, items: [],
        init() {
            this.load();
            // check every 30s, also in background tabs so the tab badge stays current
            setInterval(() => this.load(), 30000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.load(); });
        },
        async load() {
            try {
                const r = await fetch(@js(route('notifications.index', [], false)), { headers: { 'Accept': 'application/json' } });
                if (!r.ok) return;
                const d = await r.json();
                this.unread = d.unread;
                this.items = d.items;
                this.updateBadge();
            } catch (e) { /* retry on the next tick */ }
        },
        // WhatsApp-style counter on the tab title, favicon and installed app icon
        updateBadge() {
            const count = this.unread;
            const label = count > 99 ? '99+' : String(count);

            const title = document.title.replace(/^\(\d+\+?\)\s*/, '');
            document.title = count ? `(${label}) ${title}` : title;

            if ('setAppBadge' in navigator) {
                (count ? navigator.setAppBadge(count) : navigator.clearAppBadge()).catch(() => {});
            }

            let link = document.querySelector('link[rel~="icon"]');
            if (!link) {
                link = Object.assign(document.createElement('link'), { rel: 'icon' });
                document.head.appendChild(link);
            }
            this.originalIcon ??= link.getAttribute('href') || '/favicon.ico';

            if (!count) { link.href = this.originalIcon; return; }

            const img = new Image();
            img.onload = () => {
                const c = Object.assign(document.createElement('canvas'), { width: 64, height: 64 });
                const g = c.getContext('2d');
                g.drawImage(img, 0, 0, 64, 64);
                g.fillStyle = '#dc2626';
                g.beginPath();
                g.arc(43, 21, 21, 0, Math.PI * 2);
                g.fill();
                g.fillStyle = '#fff';
                g.font = `bold ${label.length > 2 ? 20 : 30}px sans-serif`;
                g.textAlign = 'center';
                g.textBaseline = 'middle';
                g.fillText(label, 43, 23);
                // skip if the count changed while the image was loading
                if (count === this.unread) {
                    try { link.href = c.toDataURL('image/png'); } catch (e) { /* cross-origin icon */ }
                }
            };
            img.src = this.originalIcon;
        },
        async readAll() {
            await fetch(@js(route('notifications.readAll', [], false)), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
            });
            this.load();
        },
    };
}
</script>
@endauth