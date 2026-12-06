// A stable's members grid (pages/profiles/show.php): filter by kind and breed, and sort, in the
// browser. Every tile carries data-kind, data-breed, data-name and data-added.
(() => {
    const box = document.querySelector('[data-members]');
    if (!box) return;
    const grid = box.querySelector('.member-grid');
    const tiles = [...grid.children];
    const kind = box.querySelector('[name="member-kind"]');
    const breed = box.querySelector('[name="member-breed"]');
    const sort = box.querySelector('[name="member-sort"]');
    const count = box.querySelector('[data-member-count]');
    const none = box.querySelector('[data-member-none]');

    function apply() {
        // A breed only applies to horses, so choosing one shows horses only.
        if (breed && breed.value && kind.value !== 'horse' && kind.value !== '') kind.value = 'horse';
        const order = {
            az: (a, b) => a.dataset.name.localeCompare(b.dataset.name),
            za: (a, b) => b.dataset.name.localeCompare(a.dataset.name),
            new: (a, b) => b.dataset.added.localeCompare(a.dataset.added),
            old: (a, b) => a.dataset.added.localeCompare(b.dataset.added),
        }[sort.value];
        tiles.sort(order).forEach((t) => grid.append(t));
        let shown = 0;
        tiles.forEach((t) => {
            const show = (!kind.value || t.dataset.kind === kind.value) && (!breed?.value || t.dataset.breed === breed.value);
            t.hidden = !show;
            if (show) shown++;
        });
        count.textContent = `${shown} of ${tiles.length}`;
        none.hidden = shown > 0;
    }
    [kind, breed, sort].forEach((el) => el?.addEventListener('change', apply));
})();
