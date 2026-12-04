// Horse and gallery forms: add and remove link rows. Without JavaScript the form still shows one blank row.
(() => {
    const rows = document.querySelector('[data-link-rows]');
    const add = document.querySelector('.link-add');
    if (!rows || !add) return;
    const max = parseInt(rows.dataset.max, 10) || 25;
    let next = rows.children.length; // keeps field names unique; the server ignores the numbers' order

    function update() {
        add.hidden = rows.children.length >= max;
    }

    add.addEventListener('click', () => {
        const row = rows.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach((input) => {
            input.value = '';
            input.name = input.name.replace(/links\[\d+\]/, `links[${next}]`);
        });
        next++;
        rows.append(row);
        row.querySelector('input').focus();
        update();
    });

    rows.addEventListener('click', (e) => {
        const button = e.target.closest('.link-remove');
        if (!button) return;
        const row = button.closest('.link-row');
        if (rows.children.length > 1) {
            row.remove();
        } else {
            row.querySelectorAll('input').forEach((input) => (input.value = '')); // keep one empty row
        }
        update();
    });

    update();
})();

// Horse form: foal rows, added one at a time (no limit). Without JavaScript the form shows one blank row.
(() => {
    const rows = document.querySelector('[data-foal-rows]');
    const add = document.querySelector('.foal-add');
    if (!rows || !add) return;
    let next = rows.children.length; // keeps field names unique; the server only keeps their order

    add.addEventListener('click', () => {
        const row = rows.lastElementChild.cloneNode(true);
        row.querySelectorAll('input, select').forEach((field) => {
            field.value = '';
            field.name = field.name.replace(/foals\[\d+\]/, `foals[${next}]`);
        });
        next++;
        rows.append(row);
        row.querySelector('input').focus();
    });

    rows.addEventListener('click', (e) => {
        const button = e.target.closest('.foal-remove');
        if (!button) return;
        const row = button.closest('.foal-row');
        if (rows.children.length > 1) {
            row.remove();
        } else {
            row.querySelectorAll('input, select').forEach((field) => (field.value = '')); // keep one empty row
        }
    });
})();

// Horse form: lineage names start as "Unknown"; clicking into one selects it, so typing replaces it.
document.querySelectorAll('.lineage-name').forEach((input) => {
    input.addEventListener('focus', () => {
        if (input.value.trim().toLowerCase() === 'unknown') input.select();
    });
});
