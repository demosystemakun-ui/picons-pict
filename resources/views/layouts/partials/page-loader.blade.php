<div id="pageLoader" role="status" aria-label="Loading page">
    <img src="{{ asset('images/logo-pict.png') }}" alt="PICT" class="pl-logo">
    <span>Loading...</span>
</div>
<div id="pageBar" aria-hidden="true">
</div>
<noscript><style>#pageLoader, #pageBar { display: none; }</style></noscript>

<style>
    #pageLoader {
        position: fixed; left: 50%; bottom: calc(20px + env(safe-area-inset-bottom, 0px)); z-index: 9999;
        transform: translateX(-50%); pointer-events: none;
        display: flex; align-items: center; gap: 10px; padding: 8px 16px;
        background: #fff; color: #0E1B33; border: 1px solid #E2E8F0; border-radius: 999px;
        box-shadow: 0 10px 30px -10px rgba(14, 27, 51, .35);
        font-size: 13px; font-weight: 600; white-space: nowrap;
        transition: opacity .2s ease, visibility .2s ease;
    }
    #pageLoader .pl-logo { height: 22px; width: auto; }
    #pageBar { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 9999; overflow: hidden; pointer-events: none; }
    #pageBar::before {
        content: ""; position: absolute; top: 0; bottom: 0; width: 40%;
        background: #D71920; animation: pl-slide 1s ease-in-out infinite;
    }
    #pageLoader.pl-hide, #pageBar.pl-hide { opacity: 0; visibility: hidden; }
    @keyframes pl-slide { from { left: -40%; } to { left: 100%; } }
</style>

<script>
(() => {
    const parts = [document.getElementById('pageLoader'), document.getElementById('pageBar')];
    let timer;

    const hide = () => { clearTimeout(timer); parts.forEach(p => p.classList.add('pl-hide')); };
    const show = () => {
        parts.forEach(p => p.classList.remove('pl-hide'));
        timer = setTimeout(hide, 15000); // pengaman supaya tidak nyangkut
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', hide);
    } else {
        hide();
    }
    setTimeout(hide, 8000);
    window.addEventListener('pageshow', hide); // tombol back

    // Link / form yang mengunduh file tidak perlu loading
    const isDownload = url => /export|download|template/i.test(url);

    window.addEventListener('click', e => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
        if (a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-loader')) return;

        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || isDownload(url.pathname)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;

        show();
    });

    window.addEventListener('submit', e => {
        const form = e.target;
        if (e.defaultPrevented || form.target === '_blank' || form.hasAttribute('data-no-loader')) return;
        if (isDownload(form.getAttribute('action') || '')) return;
        show();
    });

    // Filter yang memakai this.form.submit() tidak memicu event submit
    window.addEventListener('beforeunload', () => {
        const active = document.activeElement;
        if (active && active.form && active.matches('select, input')) show();
    });
})();
</script>