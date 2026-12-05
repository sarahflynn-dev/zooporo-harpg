// Admin menu editor (/admin/menus): add, move and remove dropdown rows, then number them in
// order before the form is sent (the server keeps the rows in the order of those numbers).
(() => {
    const form = document.querySelector('[data-menus-form]');
    if (!form) return;
    let next = 1000; // unique numbers for new rows until the form is renumbered

    form.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-add], button[data-move], button[data-remove]');
        if (!button) return;
        const column = button.closest('.col-lg-6');
        const list = column.querySelector('.menu-rows');

        if (button.dataset.add) {
            const template = column.querySelector(`template[data-template="${button.dataset.add}"]`);
            const html = template.innerHTML.replaceAll('__n__', String(next++));
            list.insertAdjacentHTML('beforeend', html);
            const row = list.lastElementChild;
            row.querySelector('input:not([type=hidden]), select')?.focus();
            row.scrollIntoView({ block: 'nearest' });
            return;
        }
        const row = button.closest('.menu-row');
        if (button.hasAttribute('data-remove')) {
            row.remove();
        } else if (button.dataset.move === '-1' && row.previousElementSibling) {
            row.previousElementSibling.before(row);
            button.focus();
        } else if (button.dataset.move === '1' && row.nextElementSibling) {
            row.nextElementSibling.after(row);
            button.focus();
        }
    });

    form.addEventListener('submit', () => {
        form.querySelectorAll('.menu-rows').forEach((list) => {
            [...list.children].forEach((row, i) => {
                row.querySelectorAll('[name]').forEach((field) => {
                    field.name = field.name.replace(/^(nav\[[a-z]+\])\[[^\]]+\]/, `$1[${i}]`);
                });
            });
        });
    });
})();
