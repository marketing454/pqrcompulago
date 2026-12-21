(() => {
    const adminPath = new URL('.', location.href).pathname;
    const modulePages = new Set([
        'dashboard.php', 'tickets.php', 'clients.php', 'reports.php',
        'users.php', 'settings.php', 'view_ticket.php'
    ]);
    const chartSource = 'https://cdn.jsdelivr.net/npm/chart.js';
    let chartLoad;
    let pendingNavigation;

    function isModule(url) {
        return url.origin === location.origin && url.pathname.startsWith(adminPath)
            && modulePages.has(url.pathname.slice(adminPath.length));
    }

    function loadCharts() {
        if (window.Chart) return Promise.resolve();
        if (!chartLoad) {
            chartLoad = new Promise(resolve => {
                const script = document.createElement('script');
                script.src = chartSource;
                const finish = () => {
                    clearTimeout(timeout);
                    if (!window.Chart) {
                        script.remove();
                        chartLoad = undefined;
                    }
                    resolve();
                };
                const timeout = setTimeout(finish, 7000);
                script.onload = script.onerror = finish;
                document.head.append(script);
            });
        }
        return chartLoad;
    }

    async function navigate(url, fromHistory = false) {
        pendingNavigation?.abort();
        const request = new AbortController();
        pendingNavigation = request;
        const main = document.querySelector('main.main-content');
        const menu = document.querySelector('.sidebar-menu');
        main.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, { cache: 'no-store', signal: request.signal });
            const destination = new URL(response.url);
            if (!response.ok || !isModule(destination)) {
                location.assign(response.redirected ? destination.href : url.href);
                return;
            }

            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextMain = next.querySelector('main.main-content');
            const nextMenu = next.querySelector('.sidebar-menu');
            if (!nextMain || !nextMenu) {
                location.assign(url.href);
                return;
            }

            const scripts = [...nextMain.querySelectorAll('script[data-admin-page-script]:not([src])')];
            if ([...nextMain.querySelectorAll('script[src]')].some(script => script.src === chartSource)) {
                await loadCharts();
            }
            if (request.signal.aborted) return;

            nextMain.querySelectorAll('script').forEach(script => script.remove());
            document.dispatchEvent(new Event('pqr:moduleleave'));
            document.querySelectorAll('style[data-admin-page-style]').forEach(style => style.remove());
            main.before(...next.querySelectorAll('style[data-admin-page-style]'));
            main.replaceWith(nextMain);
            menu.replaceChildren(...nextMenu.childNodes);
            document.title = next.title;

            if (!fromHistory && url.href !== location.href) {
                history.pushState(null, '', url);
            }

            for (const source of scripts) {
                const script = document.createElement('script');
                script.textContent = source.textContent;
                nextMain.append(script);
            }

            window.scrollTo(0, 0);
            const heading = nextMain.querySelector('.top-title');
            if (heading) {
                heading.tabIndex = -1;
                heading.focus({ preventScroll: true });
            }
        } catch (error) {
            if (!request.signal.aborted) location.assign(url.href);
        } finally {
            if (pendingNavigation === request) {
                pendingNavigation = undefined;
                main.removeAttribute('aria-busy');
            }
        }
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey
            || event.metaKey || event.shiftKey || !(event.target instanceof Element)) return;

        const link = event.target.closest('.sidebar-menu a[href], main.main-content a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        const url = new URL(link.href);
        if (!isModule(url) || url.hash) return;

        event.preventDefault();
        navigate(url);
    }, true);

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form[data-admin-get]')) return;
        const url = new URL(form.action);
        if (!isModule(url)) return;

        event.preventDefault();
        url.search = new URLSearchParams(new FormData(form, event.submitter));
        navigate(url);
    }, true);

    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (isModule(url)) navigate(url, true);
    });
})();
