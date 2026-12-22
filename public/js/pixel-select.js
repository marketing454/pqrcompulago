(() => {
    // Use the browser's original control for submission, validation and keyboard navigation.
    if (!CSS.supports('appearance', 'base-select') || !('HTMLSelectedContentElement' in window)) return;

    const selector = 'select:not([multiple], [size])';
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

    function enhance(select) {
        if (!select.matches(selector) || select.firstElementChild?.tagName === 'BUTTON') return;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.append(document.createElement('selectedcontent'));
        select.prepend(trigger);
    }

    document.querySelectorAll(selector).forEach(enhance);

    new MutationObserver(records => {
        for (const { target, addedNodes } of records) {
            if (target instanceof HTMLSelectElement) enhance(target);
            for (const node of addedNodes) {
                if (!(node instanceof Element)) continue;
                if (node instanceof HTMLSelectElement) enhance(node);
                else node.querySelectorAll(selector).forEach(enhance);
            }
        }
    }).observe(document.body, { childList: true, subtree: true });

    document.addEventListener('change', event => {
        if (!(event.target instanceof HTMLSelectElement) || reducedMotion.matches) return;
        const label = event.target.querySelector(':scope > button > selectedcontent');
        if (!label) return;
        label.getAnimations().forEach(animation => animation.cancel());
        label.animate([
            { transform: 'translateY(6px)', opacity: 0.4 },
            { transform: 'translateY(0)', opacity: 1 },
        ], { duration: 160, easing: 'cubic-bezier(.22, 1, .36, 1)' });
    }, true);
})();
