const copyButton = document.getElementById('copyBtn');
const copyLabel = copyButton.querySelector('span');
const copyStatus = document.getElementById('copyStatus');
const reference = document.getElementById('radicadoCode');
let resetCopyFeedback;

copyButton.hidden = false;
copyButton.addEventListener('click', async () => {
    clearTimeout(resetCopyFeedback);
    copyButton.classList.remove('is-copied');
    copyLabel.textContent = 'Copiar';
    copyStatus.textContent = '';

    try {
        await navigator.clipboard.writeText(reference.textContent);
        copyButton.classList.add('is-copied');
        copyLabel.textContent = 'Copiado';
        copyStatus.textContent = 'Número de radicado copiado.';
        resetCopyFeedback = setTimeout(() => {
            copyButton.classList.remove('is-copied');
            copyLabel.textContent = 'Copiar';
        }, 2000);
    } catch {
        const selection = window.getSelection();
        const range = document.createRange();
        range.selectNodeContents(reference);
        selection.removeAllRanges();
        selection.addRange(range);
        copyStatus.textContent = 'Radicado seleccionado. Usa la opción de copiar de tu dispositivo.';
    }
});
