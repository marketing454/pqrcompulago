(() => {
    let request;
    let opener;

    document.addEventListener('click', async event => {
        if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey
            || event.metaKey || event.shiftKey || !(event.target instanceof Element)) return;

        const interactive = event.target.closest('a, button, input, select, textarea, label');
        const link = interactive
            ? interactive.closest('a[data-ticket-preview]')
            : event.target.closest('[data-ticket-row]')?.querySelector('a[data-ticket-preview]');
        const dialog = document.getElementById('ticket-preview');
        if (!link || typeof dialog?.showModal !== 'function') return;
        if (!interactive && window.getSelection()?.toString()) return;

        event.preventDefault();
        request?.abort();
        const controller = new AbortController();
        request = controller;
        opener = link;

        const content = dialog.querySelector('[data-ticket-content]');
        const message = dialog.querySelector('.ticket-drawer-message');
        dialog.querySelector('[data-ticket-full-link]').href = link.href;
        content.replaceChildren();
        content.setAttribute('aria-busy', 'true');
        message.textContent = 'Cargando solicitud…';
        message.classList.remove('is-sr-only');
        if (!dialog.open) dialog.showModal();
        dialog.querySelector('.ticket-drawer-body').scrollTop = 0;

        const url = new URL(link.href);
        url.searchParams.set('preview', '1');
        try {
            const response = await fetch(url, { signal: controller.signal, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error('Preview unavailable');
            const { html } = await response.json();
            if (typeof html !== 'string') throw new Error('Invalid preview');
            if (request !== controller) return;
            content.innerHTML = html;
            message.textContent = 'Resumen cargado.';
            message.classList.add('is-sr-only');
        } catch {
            if (request !== controller) return;
            message.textContent = 'No se pudo cargar el resumen. Puedes abrir la ficha completa o cerrar y volver a intentarlo.';
        } finally {
            if (request === controller) content.removeAttribute('aria-busy');
        }
    });

    document.addEventListener('click', event => {
        const dialog = event.target;
        if (!(dialog instanceof HTMLDialogElement) || dialog.id !== 'ticket-preview') return;
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
            dialog.close();
        }
    });

    document.addEventListener('close', event => {
        if (event.target !== document.getElementById('ticket-preview') || event.target.open) return;
        request?.abort();
        request = undefined;
        event.target.querySelector('[data-ticket-content]').replaceChildren();
        if (opener?.isConnected) {
            opener.focus({ preventScroll: true });
        } else {
            document.querySelector('#searchInput')?.focus({ preventScroll: true });
        }
        opener = undefined;
    }, true);

    document.addEventListener('pqr:moduleleave', () => {
        request?.abort();
        request = undefined;
        opener = undefined;
        const dialog = document.getElementById('ticket-preview');
        if (dialog?.open) dialog.close();
    });
})();
