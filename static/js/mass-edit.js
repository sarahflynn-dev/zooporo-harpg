// Admin Mass Edit and Mass Upload of horses (pages/characters/_mass_page.php): the More panels,
// link rows, the search box, adding and removing new-horse rows, and posting only the rows that
// were changed (each row is a <tbody data-mass-row>; data-dirty marks a changed one). Unchanged
// rows are disabled just before posting so they aren't sent, which keeps a big table under PHP's
// max_input_vars (and skips blank new rows).
(() => {
    const form = document.querySelector('[data-mass-form]');
    if (!form) return;
    let rows = [...form.querySelectorAll('[data-mass-row]')];
    const counts = document.querySelectorAll('[data-mass-count]');
    let submitting = false;

    const dirtyRows = () => rows.filter((row) => row.dataset.dirty);
    const showCount = () => {
        const n = dirtyRows().length;
        counts.forEach((el) => { el.textContent = n ? `${n} horse${n === 1 ? '' : 's'} changed` : ''; });
    };
    const watch = (row) => {
        const mark = () => { row.dataset.dirty = '1'; showCount(); };
        row.addEventListener('input', mark);
        row.addEventListener('change', mark);
    };
    rows.forEach(watch);
    showCount();

    // Mass Upload: "+ Add a horse" copies the blank row; × removes one.
    const template = form.querySelector('[data-mass-template]');
    const table = form.querySelector('.mass-table');
    let nextKey = Math.max(-1, ...rows.map((row) => Number((row.querySelector('[name^="h[n"]')?.name.match(/^h\[n(\d+)\]/) || [])[1] ?? -1))) + 1;
    form.querySelector('[data-mass-add]')?.addEventListener('click', () => {
        const key = `n${nextKey++}`;
        const html = template.innerHTML.replaceAll('__KEY__', key);
        const box = document.createElement('table');
        box.innerHTML = html;
        const row = box.querySelector('tbody');
        table.append(row);
        rows.push(row);
        watch(row);
        row.querySelectorAll('[data-rich-editor]').forEach((editor) => window.initRichEditor?.(editor));
        row.querySelector('input[name$="[name]"]').focus();
    });
    form.addEventListener('click', (e) => {
        const remove = e.target.closest('[data-mass-remove]');
        if (!remove) return;
        const row = remove.closest('[data-mass-row]');
        row.remove();
        rows = rows.filter((r) => r !== row);
        showCount();
    });

    // More: the row's personality, other, story and links.
    form.addEventListener('click', (e) => {
        const button = e.target.closest('[data-mass-more]');
        if (!button) return;
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        const open = button.getAttribute('aria-expanded') !== 'true';
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        button.textContent = open ? 'Less' : 'More';
    });

    // Link rows, per horse: names are h[id][links][n][title|url].
    form.addEventListener('click', (e) => {
        const add = e.target.closest('[data-link-add]');
        const remove = e.target.closest('.link-remove');
        if (add) {
            const list = add.previousElementSibling;
            const all = list.querySelectorAll('.link-row');
            if (all.length >= Number(list.dataset.max || 25)) return;
            const copy = all[all.length - 1].cloneNode(true);
            const next = Math.max(...[...list.querySelectorAll('input')].map((i) => Number(i.name.match(/\[links\]\[(\d+)\]/)[1]))) + 1;
            copy.querySelectorAll('input').forEach((input) => {
                input.name = input.name.replace(/\[links\]\[\d+\]/, `[links][${next}]`);
                input.value = '';
            });
            list.append(copy);
            copy.querySelector('input').focus();
        } else if (remove) {
            const row = remove.closest('.link-row');
            const list = row.parentElement;
            if (list.querySelectorAll('.link-row').length > 1) row.remove();
            else row.querySelectorAll('input').forEach((input) => { input.value = ''; });
            const tbody = list.closest('[data-mass-row]');
            tbody.dataset.dirty = '1';
            showCount();
        }
    });

    // Search: hide rows that don't match (they keep their changes).
    const filter = document.querySelector('[data-mass-filter]');
    const none = form.querySelector('[data-mass-none]');
    filter?.addEventListener('input', () => {
        const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        let shown = 0;
        rows.forEach((row) => {
            const match = words.every((w) => row.dataset.search.includes(w));
            row.hidden = !match;
            if (match) shown++;
        });
        none.hidden = shown > 0;
    });

    form.addEventListener('submit', (e) => {
        const dirty = dirtyRows();
        if (!dirty.length) {
            e.preventDefault();
            counts.forEach((el) => { el.textContent = 'Nothing has been changed yet.'; });
            return;
        }
        // A changed row hidden by the search, or with its More panel closed, is still checked by
        // the browser's own validation, so show any row that has a problem.
        const invalid = dirty.find((row) => row.querySelector(':invalid'));
        if (invalid) {
            e.preventDefault();
            invalid.hidden = false;
            invalid.querySelector(':invalid').reportValidity();
            return;
        }
        rows.filter((row) => !row.dataset.dirty).forEach((row) => {
            row.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = true; });
        });
        submitting = true;
    });

    window.addEventListener('beforeunload', (e) => {
        if (!submitting && dirtyRows().length) e.preventDefault();
    });
})();
