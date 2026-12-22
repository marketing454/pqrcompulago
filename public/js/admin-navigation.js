(() => {
    const adminPath = new URL('.', location.href).pathname;
    const modulePages = new Set([
        'dashboard.php', 'tickets.php', 'clients.php', 'reports.php',
        'users.php', 'roles.php', 'settings.php', 'view_ticket.php'
    ]);
    let pendingNavigation;

    const sidebar = document.querySelector('.sidebar');
    const toggle = sidebar?.querySelector('.admin-menu-toggle');
    if (toggle) {
        const mobile = matchMedia('(max-width: 850px)');
        const setMenu = open => {
            sidebar.toggleAttribute('data-menu-collapsed', !open);
            toggle.setAttribute('aria-expanded', String(open));
        };
        setMenu(!mobile.matches);
        toggle.hidden = false;
        mobile.addEventListener('change', event => setMenu(!event.matches));
        toggle.addEventListener('click', () => setMenu(toggle.getAttribute('aria-expanded') !== 'true'));
        sidebar.addEventListener('keydown', event => {
            if (event.key === 'Escape' && mobile.matches && toggle.getAttribute('aria-expanded') === 'true') {
                setMenu(false);
                toggle.focus();
            }
        });
        document.addEventListener('pqr:moduleleave', () => {
            if (mobile.matches) setMenu(false);
        });
    }

    function isModule(url) {
        return url.origin === location.origin && url.pathname.startsWith(adminPath)
            && modulePages.has(url.pathname.slice(adminPath.length));
    }

    async function navigate(url, fromHistory = false) {
        pendingNavigation?.abort();
        const request = new AbortController();
        pendingNavigation = request;
        const main = document.querySelector('main.main-content');
        const menu = document.querySelector('.sidebar-menu');
        const settings = document.querySelector('.sidebar-settings');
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
            const nextSettings = next.querySelector('.sidebar-settings');
            if (!nextMain || !nextMenu || !nextSettings) {
                location.assign(url.href);
                return;
            }

            const scripts = [...nextMain.querySelectorAll('script[data-admin-page-script]:not([src])')];
            if (request.signal.aborted) return;

            nextMain.querySelectorAll('script').forEach(script => script.remove());
            document.dispatchEvent(new Event('pqr:moduleleave'));
            document.querySelectorAll('style[data-admin-page-style]').forEach(style => style.remove());
            main.before(...next.querySelectorAll('style[data-admin-page-style]'));
            main.replaceWith(nextMain);
            menu.replaceChildren(...nextMenu.childNodes);
            settings.replaceWith(nextSettings);
            document.querySelector('.sidebar-logo').href = next.querySelector('.sidebar-logo').href;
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
            const notificationSort = nextMain.querySelector('.dashboard-notifications[open] [data-notification-sort]');
            const heading = notificationSort ?? nextMain.querySelector('.top-title');
            if (heading) {
                if (!notificationSort) heading.tabIndex = -1;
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

        const notifications = document.querySelector('.dashboard-notifications[open]');
        if (notifications && !notifications.contains(event.target) && !event.target.closest('dialog')) {
            notifications.open = false;
        }

        const link = event.target.closest('.sidebar-menu a[href], a.sidebar-settings[href], main.main-content a[href]');
        if (!link || link.hasAttribute('download') || link.hasAttribute('data-ticket-preview')
            || (link.target && link.target !== '_self')) return;
        const url = new URL(link.href);
        if (!isModule(url) || url.hash) return;

        event.preventDefault();
        navigate(url);
    }, true);

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || document.querySelector('dialog[open]')) return;
        const notifications = document.querySelector('.dashboard-notifications[open]');
        if (!notifications) return;
        notifications.open = false;
        notifications.querySelector('summary').focus();
    });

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
