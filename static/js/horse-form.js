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

// Horse form: lineage autofill. Picking (or typing) the exact name of a horse on this site links it
// to that horse's page and fills in its phenotype and genotype where they're empty. Its own known
// ancestors fill the slots behind it that still say "Unknown": choosing Dunphrey as Sire fills SS
// with Dunphrey's sire, SD with his dam, and so on. Nothing you've typed is replaced.
(() => {
    const data = document.getElementById('site-horses-data');
    const note = document.querySelector('[data-lineage-note]');
    if (!data) return;
    const horses = JSON.parse(data.textContent);
    const byName = new Map();
    horses.forEach((h) => {
        const key = h.name.trim().toLowerCase();
        if (!byName.has(key)) byName.set(key, h); // the first horse with that name
    });
    const field = (slot, part) => document.querySelector(`[name="lineage[${slot}][${part}]"]`);
    const isUnknown = (value) => ['', 'unknown'].includes(value.trim().toLowerCase());
    const fillIfEmpty = (input, value) => {
        if (input && value && input.value.trim() === '') input.value = value;
    };

    function fill(nameInput) {
        const horse = byName.get(nameInput.value.trim().toLowerCase());
        if (!horse) return;
        const slot = nameInput.dataset.slot;
        nameInput.value = horse.name; // the horse's own spelling
        const url = field(slot, 'url');
        if (url && (url.value.trim() === '' || url.value.startsWith('/horses/'))) url.value = `/horses/${horse.id}`;
        fillIfEmpty(field(slot, 'phenotype'), horse.phenotype);
        fillIfEmpty(field(slot, 'genotype'), horse.genotype);

        // The horse's ancestors, moved back a generation: its "s" becomes this slot + "s".
        let filled = 0;
        Object.entries(horse.lineage || {}).forEach(([theirSlot, entry]) => {
            const target = slot + theirSlot;
            const targetName = field(target, 'name');
            if (target.length > 3 || !targetName || !isUnknown(targetName.value)) return;
            targetName.value = entry.name;
            fillIfEmpty(field(target, 'url'), entry.url);
            fillIfEmpty(field(target, 'phenotype'), entry.phenotype);
            fillIfEmpty(field(target, 'genotype'), entry.genotype);
            filled++;
        });
        if (note) {
            note.textContent = `${horse.name} is linked to their page` + (filled ? `, and ${filled} of their ancestors were filled in.` : '.');
            note.hidden = false;
        }
    }

    document.querySelectorAll('.lineage-name').forEach((input) => {
        input.addEventListener('change', () => fill(input));
        // Choosing from the suggestion list fires "input" with the whole name at once.
        input.addEventListener('input', (e) => {
            if (e.inputType === 'insertReplacementText' || e.inputType === undefined) fill(input);
        });
    });
})();
