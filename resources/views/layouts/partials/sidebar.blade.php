{{-- ═══════════════════════════════════════════════════════════════
     SIDEBAR — PICONS (Collapsible on Mobile & Desktop)
══════════════════════════════════════════════════════════════ --}}

<style>
    @media (min-width: 1024px) {
        /* Saat sidebar tertutup di desktop: sisakan rail 64px, bukan 0 */
        body.sidebar-collapsed [class*="lg:pl-64"],
        body.sidebar-collapsed [class*="lg:ml-64"] {
            padding-left: 4rem !important;
            margin-left: 4rem !important;
        }
    }

    [class*="lg:pl-64"],
    [class*="lg:ml-64"] {
        transition: padding-left 200ms ease, margin-left 200ms ease;
    }
</style>

{{-- Backdrop mobile saat sidebar terbuka --}}
<div x-show="sidebarOpen"
     x-cloak
     @click="sidebarOpen = false"
     class="fixed inset-0 z-20 bg-black/50 lg:hidden"
     aria-hidden="true"></div>

{{-- Tombol mengambang khusus mobile (desktop pakai rail di dalam sidebar) --}}
<button type="button"
        x-show="!sidebarOpen"
        x-cloak
        @click="sidebarOpen = true"
        class="lg:hidden fixed top-4 left-4 z-40 inline-flex items-center justify-center h-10 w-10 rounded-lg bg-blue-900 text-white shadow-lg hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-400 transition"
        aria-label="Buka sidebar">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
</button>

<aside
    x-cloak
    x-init="
        if (window.innerWidth >= 1024) {
            const saved = localStorage.getItem('picons_sidebar_open');
            sidebarOpen = saved === null ? true : saved === '1';
        }
        $watch('sidebarOpen', value => {
            if (window.innerWidth >= 1024) {
                localStorage.setItem('picons_sidebar_open', value ? '1' : '0');
            }
        });
        window.setSidebarOpen = value => { sidebarOpen = !!value; };
    "
    x-effect="
        if (window.innerWidth >= 1024) {
            document.body.classList.toggle('sidebar-collapsed', !sidebarOpen);
        } else {
            document.body.classList.remove('sidebar-collapsed');
        }
    "
    class="fixed inset-y-0 left-0 z-30 h-screen bg-blue-900 text-white
           transform transition-all duration-200 ease-in-out
           flex flex-col"
    :class="sidebarOpen
        ? 'w-64 translate-x-0 visible'
        : 'w-64 lg:w-16 -translate-x-full lg:translate-x-0 invisible lg:visible'"
    aria-label="Sidebar navigation">

    {{-- ═══ BRAND / LOGO + TOGGLE BUTTON ═══ --}}
    <div class="relative flex items-center justify-center h-20 bg-white border-b border-gray-200 shrink-0 px-2">
        {{-- Logo & tombol tutup saat terbuka --}}
        <img x-show="sidebarOpen"
             src="{{ asset('logo/pict.png') }}"
             alt="PICONS Logo"
             class="w-36 h-16 object-contain rounded-lg shrink-0">

        <button type="button"
                x-show="sidebarOpen"
                @click="sidebarOpen = false"
                class="absolute right-3 p-1.5 rounded-lg text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition"
                title="Tutup sidebar"
                aria-label="Close sidebar">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>

        {{-- Tombol buka saat collapsed (mini rail desktop) --}}
        <button type="button"
                x-show="!sidebarOpen"
                @click="sidebarOpen = true"
                class="hidden lg:inline-flex items-center justify-center h-10 w-10 rounded-lg bg-blue-900 text-white shadow-sm hover:bg-blue-800 transition"
                title="Buka sidebar"
                aria-label="Open sidebar">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>
    </div>

    {{-- ═══ NAVIGATION ═══ --}}
    <nav x-show="sidebarOpen"
         class="flex-1 px-3 py-4 space-y-1 overflow-y-auto text-sm"
         aria-label="Main navigation"
         id="sidebarNav">

        {{-- ─── Search Box ─── --}}
        <div class="relative mb-3">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-white/60"
                 fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M21 21l-4.35-4.35m1.35-5.65a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text"
                   id="sidebarSearch"
                   oninput="filterSidebarMenu(this.value)"
                   placeholder="Search..."
                   autocomplete="off"
                   class="w-full bg-white/10 text-white placeholder-white/50 text-sm
                          rounded-lg pl-9 pr-8 py-2 border border-white/10
                          focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
            <button type="button"
                    id="sidebarSearchClear"
                    onclick="document.getElementById('sidebarSearch').value=''; filterSidebarMenu('');"
                    class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-white/60 hover:text-white">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <p id="sidebarNoResult" class="hidden text-xs text-white/60 px-2 py-4 text-center">
            Menu not found. Try a different keyword.
        </p>

        {{-- ─── Dashboard ─── --}}
        @include('layouts.partials.sidebar-link', [
            'route' => 'dashboard',
            'icon'  => 'home',
            'label' => 'Dashboard',
        ])

        {{-- ─── Master Data (Super Admin only) ─── --}}
        @if(auth()->check() && auth()->user()->hasRole('Super Admin'))
            @include('layouts.partials.sidebar-group', [
                'label'  => 'Master Data',
                'icon'   => 'archive',
                'active' => request()->routeIs(['items.*', 'categories.*', 'units.*', 'vendors.*', 'departments.*', 'signers.*', 'users.*']),
                'links'  => [
                    ['route' => 'departments.index', 'label' => 'Departments'],
                    ['route' => 'signers.index',     'label' => 'Signers'],
                    ['route' => 'users.index',       'label' => 'Users'],
                ],
            ])
        @endif

        {{-- ─── Inventory (Admin & Admin Departemen) ─── --}}
        @if(auth()->check() && auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Admin Departemen']))
            @include('layouts.partials.sidebar-group', [
                'label'  => 'Inventory',
                'icon'   => 'box',
                'active' => request()->routeIs('inventory.*'),
                'links'  => [
                    ['route' => 'inventory.stock.index', 'label' => 'Stock'],
                ],
            ])
        @endif

        {{-- ─── Consumable Request ─── --}}
        @php
            $consumableLinks = [];
            if (auth()->check()) {
                $consumableLinks[] = auth()->user()->hasAnyRole(['Super Admin', 'Admin'])
                    ? ['route' => 'consumable-requests.index',    'label' => 'Request List']
                    : ['route' => 'consumable-requests.my-index', 'label' => 'My Requests'];
            }
        @endphp

        @include('layouts.partials.sidebar-group', [
            'label'  => 'Consumable Request',
            'icon'   => 'clipboard-list',
            'active' => request()->routeIs('consumable-requests.*'),
            'links'  => $consumableLinks,
        ])

        {{-- ─── Procurement ─── --}}
        @php
            $procurementLinks = [];

            if (auth()->check()) {
                $procurementLinks[] = ['route' => 'procurement.index', 'label' => 'Procurement Request'];

                if (auth()->user()->hasAnyRole(['Super Admin', 'Admin'])) {
                    $procurementLinks[] = ['route' => 'procurement.comparisons.global', 'label' => 'Vendor Comparison'];
                }

                $procurementLinks[] = ['route' => 'procurement.purchases.index', 'label' => 'Purchase Orders (PO)'];
                $procurementLinks[] = ['route' => 'cash-advances.index',         'label' => 'Cash Advance'];
                $procurementLinks[] = ['route' => 'reimbursement.index',         'label' => 'Reimbursement'];
                $procurementLinks[] = ['route' => 'liquidations.index',          'label' => 'Liquidation'];
            }
        @endphp

        @if(count($procurementLinks) > 0)
            @include('layouts.partials.sidebar-group', [
                'label'  => 'Procurement',
                'icon'   => 'envelope',
                'active' => request()->routeIs(['procurement.*', 'reimbursement.*', 'cash-advances.*', 'liquidations.*']),
                'links'  => $procurementLinks,
            ])
        @endif

        {{-- ─── Reports ─── --}}
        @include('layouts.partials.sidebar-group', [
            'label'  => 'Reports',
            'icon'   => 'bar-chart-3',
            'active' => request()->routeIs('reports.*'),
            'links'  => [
                ['route' => 'reports.index',               'label' => 'Purchase & Vendor Report'],
                ['route' => 'reports.consumable-summary',  'label' => 'Consumable Summary'],
                ['route' => 'reports.inventory-stock',     'label' => 'Inventory Stock Report'],
                ['route' => 'reports.outgoing-consumable', 'label' => 'Outgoing Consumable Report'],
            ],
        ])

        {{-- ─── Settings (Super Admin only) ─── --}}
        @if(auth()->check() && auth()->user()->hasRole('Super Admin'))
            @include('layouts.partials.sidebar-group', [
                'label'  => 'Settings',
                'icon'   => 'settings',
                'active' => request()->routeIs('system.backup.*'),
                'links'  => [
                    ['route' => 'system.backup.sql', 'label' => 'Backup Database (.SQL)'],
                ],
            ])
        @endif

        {{-- ─── Debug & JSON (Super Admin only) ─── --}}
        @if(auth()->check() && auth()->user()->hasRole('Super Admin'))
            @include('layouts.partials.sidebar-group', [
                'label'  => 'Debug & JSON',
                'icon'   => 'code',
                'active' => request()->routeIs('debug.*'),
                'links'  => [
                    ['route' => 'debug.inspector', 'label' => 'JSON & Log Viewer'],
                ],
            ])
        @endif

    </nav>
</aside>

{{-- ═══ SIDEBAR SEARCH & AUTO-CLOSE SCRIPT ═══ --}}
<script>
    function filterSidebarMenu(query) {
        query = query.trim().toLowerCase();

        const nav        = document.getElementById('sidebarNav');
        const clearBtn   = document.getElementById('sidebarSearchClear');
        const noResultEl = document.getElementById('sidebarNoResult');
        if (!nav) return;

        clearBtn.classList.toggle('hidden', query === '');

        const links = nav.querySelectorAll('a[href]');
        let anyVisible = false;

        links.forEach(link => {
            const text  = link.textContent.trim().toLowerCase();
            const match = query === '' || text.includes(query);

            const row = link.closest('li') || link;
            row.style.display = match ? '' : 'none';

            if (match) {
                anyVisible = true;

                if (query !== '') {
                    let parent = link.parentElement;
                    while (parent && parent !== nav) {
                        if (parent.hasAttribute('x-show')) {
                            parent.style.display = '';
                            parent.style.removeProperty('display');
                            parent.removeAttribute('x-cloak');
                        }
                        if (parent.__x && parent.__x.$data && ('open' in parent.__x.$data)) {
                            parent.__x.$data.open = true;
                        }
                        parent = parent.parentElement;
                    }
                }
            }
        });

        if (query === '') {
            nav.querySelectorAll('[x-show]').forEach(el => el.style.removeProperty('display'));
        }

        noResultEl.classList.toggle('hidden', anyVisible || query === '');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const nav = document.getElementById('sidebarNav');
        if (!nav) return;

        // Tutup otomatis saat klik link di mobile
        nav.addEventListener('click', function (e) {
            if (window.innerWidth < 1024 && e.target.closest('a[href]')) {
                if (typeof window.setSidebarOpen === 'function') {
                    window.setSidebarOpen(false);
                }
            }
        });

        // Sinkronkan status saat resize melewati breakpoint
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1024) {
                const saved = localStorage.getItem('picons_sidebar_open');
                if (saved !== null && typeof window.setSidebarOpen === 'function') {
                    window.setSidebarOpen(saved === '1');
                }
            } else {
                document.body.classList.remove('sidebar-collapsed');
            }
        });
    });
</script>