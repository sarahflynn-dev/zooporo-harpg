// Copy buttons: <button data-copy="#some-input-or-element">…</button>
// Icon buttons (.btn-icon) swap to a check mark when copied; text buttons say "Copied".
const CHECK_ICON = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';

document.addEventListener('click', async (e) => {
    const button = e.target.closest('[data-copy]');
    if (!button) return;
    const source = document.querySelector(button.dataset.copy);
    const text = source ? ('value' in source ? source.value : source.textContent).trim() : '';
    if (!text) return;
    const isIcon = button.classList.contains('btn-icon');
    if (button._original === undefined) button._original = button.innerHTML;
    try {
        await navigator.clipboard.writeText(text);
        button.innerHTML = isIcon ? CHECK_ICON : 'Copied';
        button.classList.add('is-copied');
    } catch {
        // Clipboard blocked (e.g. not https): select the text so it can be copied by hand.
        if ('select' in source) source.select();
        else window.getSelection().selectAllChildren(source);
        button.textContent = isIcon ? 'Ctrl+C' : 'Press Ctrl+C';
    }
    clearTimeout(button._reset);
    button._reset = setTimeout(() => {
        button.innerHTML = button._original;
        button.classList.remove('is-copied');
    }, 1800);
});

// Horse pages: the toggle at the artwork's top right switches between the art and the base artwork.
// Its label stays the same; aria-pressed (styled as filled) shows whether the base is on.
document.addEventListener('click', (e) => {
    const button = e.target.closest('[data-art-toggle]');
    if (!button) return;
    const figure = button.closest('[data-art-switch]');
    const showBase = button.getAttribute('aria-pressed') !== 'true';
    figure.querySelector('[data-art="main"]').hidden = showBase;
    figure.querySelector('[data-art="base"]').hidden = !showBase;
    button.setAttribute('aria-pressed', String(showBase));
});

// Tooltips (Bootstrap), e.g. a foal's phenotype and genotype on the horse page.
if (window.bootstrap) {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => new bootstrap.Popover(el)); // lineage genetics
}

// An abbreviation field (a breed's, a pet species') is required while the name it shortens is over
// 16 characters (SHORT_LABEL_MAX in includes/breeds.php); the server checks this too.
document.querySelectorAll('[data-abbr-of]').forEach((abbr) => {
    const source = document.getElementById(abbr.dataset.abbrOf);
    if (!source) return;
    const update = () => {
        abbr.required = [...source.value.trim()].length > 16;
        if (!abbr.required || abbr.value.trim()) abbr.classList.remove('is-invalid');
    };
    source.addEventListener('input', update);
    abbr.addEventListener('input', update);
    update();
});
