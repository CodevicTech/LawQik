document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const main = document.querySelector('.admin-main > main');
    const scripts = document.getElementById('adminPageScripts');
    const key = 'lawqik.admin.sidebar.scroll';
    let pending;
    let workUrl = location.pathname + location.search;

    function remember() {
        try { sessionStorage.setItem(key, String(sidebar.scrollTop)); } catch {}
    }

    function dismissAlerts() {
        const alerts = document.querySelectorAll('[data-auto-dismiss]');
        if (!alerts.length) return;
        setTimeout(() => alerts.forEach(element => {
            element.classList.add('fade');
            element.classList.remove('show');
            setTimeout(() => element.remove(), 300);
        }), 5000);
    }
    dismissAlerts();
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-confirm]');
        if (button && !window.confirm(button.dataset.confirm || 'Are you sure?')) event.preventDefault();
    });

    if (!sidebar || !main || !scripts) return;
    try { sidebar.scrollTop = Number(sessionStorage.getItem(key)) || 0; } catch {}
    window.addEventListener('pagehide', () => {
        remember();
        pending?.abort();
    });

    function closeSidebar() {
        sidebar.classList.remove('is-open');
        backdrop?.classList.remove('is-visible');
    }
    document.getElementById('sidebarToggle')?.addEventListener('click', () => {
        sidebar.classList.toggle('is-open');
        backdrop?.classList.toggle('is-visible');
    });
    backdrop?.addEventListener('click', closeSidebar);

    function syncMenu(page, url) {
        const fresh = new Map(Array.from(page.querySelectorAll('#adminSidebar a.nav-link'), a => [a.href, a]));
        const links = Array.from(sidebar.querySelectorAll('a.nav-link'));
        const exact = links.some(a => a.href === url.href);
        const position = sidebar.scrollTop;
        for (const a of links) {
            const incoming = fresh.get(a.href);
            const active = exact ? a.href === url.href : incoming.classList.contains('active');
            a.classList.toggle('active', active);
            if (active) a.setAttribute('aria-current', 'page');
            else a.removeAttribute('aria-current');
            const count = incoming.querySelector('.badge');
            const old = a.querySelector('.badge');
            if (!count) old?.remove();
            else if (old) old.textContent = count.textContent;
            else a.append(count.cloneNode(true));
        }
        sidebar.scrollTop = position;
    }

    async function navigate(url, push) {
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        main.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: controller.signal, cache: 'no-store', headers: {Accept: 'text/html'} });
            if (response.redirected) {
                const destination = new URL(response.url);
                if (destination.origin !== location.origin || !destination.pathname.startsWith('/admin/')) {
                    throw new Error('Outside the console');
                }
                url = destination;
            }
            if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) {
                throw new Error('Full navigation required');
            }
            const html = await response.text();
            if (controller.signal.aborted) return;
            const page = new DOMParser().parseFromString(html, 'text/html');
            const next = page.querySelector('.admin-main > main');
            const links = Array.from(page.querySelectorAll('#adminSidebar a.nav-link'));
            const current = Array.from(sidebar.querySelectorAll('a.nav-link'));
            if (!next || !page.getElementById('adminPageScripts') ||
                links.length !== current.length || links.some((a,i) => a.href !== current[i].href) ||
                page.querySelector('meta[name="csrf-token"]')?.content !== document.querySelector('meta[name="csrf-token"]')?.content) {
                throw new Error('Admin session or menu changed');
            }
            const initializers = Array.from(page.querySelectorAll('script[data-admin-page]'));
            document.dispatchEvent(new Event('admin:leave'));
            main.querySelectorAll('canvas').forEach(canvas => window.Chart?.getChart(canvas)?.destroy());
            if (push && url.href !== location.href) history.pushState({admin:true}, '', url);
            workUrl = url.pathname + url.search;
            document.title = page.title;
            syncMenu(page, url);
            main.replaceChildren(...next.childNodes);
            const search = document.querySelector('.admin-topbar input[name="term"]');
            if (search) search.value = url.searchParams.get('term') || '';
            scripts.replaceChildren();
            for (const source of initializers) {
                const script = document.createElement('script');
                if (source.src) {
                    script.async = false;
                    script.src = source.src;
                } else {
                    script.textContent = '(() => {\n' + source.textContent + '\n})();';
                }
                scripts.append(script);
            }
            dismissAlerts();
            window.scrollTo(0, 0);
            if (url.hash) document.getElementById(url.hash.slice(1))?.scrollIntoView();
            main.tabIndex = -1;
            main.focus({preventScroll:true});
        } catch (error) {
            if (!controller.signal.aborted) {
                remember();
                if (push) location.assign(url.href);
                else location.reload();
            }
        } finally {
            if (pending === controller) {
                main.removeAttribute('aria-busy');
                pending = null;
            }
        }
    }

    sidebar.addEventListener('click', event => {
        const link = event.target.closest('a.nav-link');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
            event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || !/^\/admin(?:\/|$)/.test(url.pathname)) return;
        event.preventDefault();
        remember();
        closeSidebar();
        navigate(url, true);
    });
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (url.pathname + url.search !== workUrl) navigate(url, false);
        else {
            pending?.abort();
            for (const link of sidebar.querySelectorAll('a.nav-link')) {
                if (link.pathname !== url.pathname || link.search !== url.search) continue;
                link.classList.toggle('active', link.href === url.href);
                if (link.href === url.href) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            }
        }
    });
});
