<div id="pageLoader" role="status" aria-label="Loading page">
    <img src="{{ asset('images/logo-pict.png') }}" alt="PICT" class="pl-logo">
    <div class="pl-ring"></div>
    <p>Loading...</p>
</div>
<noscript><style>#pageLoader { display: none; }</style></noscript>

<style>
    #pageLoader {
        position: fixed; inset: 0; z-index: 9999;
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px;
        background: #fff; color: #0E1B33;
        font-size: 14px; font-weight: 600;
        transition: opacity .25s ease, visibility .25s ease;
    }
    #pageLoader.pl-hide { opacity: 0; visibility: hidden; }
    #pageLoader .pl-logo { width: 170px; max-width: 60vw; height: auto; }
    #pageLoader .pl-ring {
        width: 36px; height: 36px; border-radius: 50%;
        border: 4px solid #E2E8F0;
        border-top-color: #D71920;
        animation: pl-spin .8s linear infinite;
    }
    @keyframes pl-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { #pageLoader .pl-ring { animation-duration: 2s; } }
</style>

<script>
(() => {
    const loader = document.getElementById('pageLoader');
    let timer;

    const hide = () => { clearTimeout(timer); loader.classList.add('pl-hide'); };
    const show = () => {
        loader.classList.remove('pl-hide');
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