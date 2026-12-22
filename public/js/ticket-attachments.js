document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey
        || event.metaKey || event.shiftKey || !(event.target instanceof Element)) return;

    const link = event.target.closest('a[data-image-preview]');
    if (!link) return;

    event.preventDefault();
    const attachment = link.closest('.ticket-attachment');
    const label = link.querySelector('span');
    let panel = attachment.querySelector('.ticket-attachment-preview');
    if (!panel) {
        panel = document.createElement('div');
        panel.className = 'ticket-attachment-preview';

        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        status.textContent = 'Cargando imagen…';

        const image = document.createElement('img');
        image.alt = attachment.querySelector('.ticket-attachment-name').textContent.trim();
        image.hidden = true;
        image.addEventListener('load', () => {
            image.hidden = false;
            status.hidden = true;
        }, { once: true });
        image.addEventListener('error', () => {
            status.textContent = 'No se pudo mostrar la imagen. Puedes descargar el archivo.';
        }, { once: true });

        panel.append(status, image);
        attachment.append(panel);
        image.src = link.href;
    } else {
        panel.hidden = !panel.hidden;
    }

    link.setAttribute('aria-expanded', String(!panel.hidden));
    label.textContent = panel.hidden ? 'Vista previa' : 'Ocultar vista previa';
});
