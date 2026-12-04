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

// Horse form: lineage and foal autofill. Typing (or picking) a horse on this site by name, Horse ID
// ("#6447" or "6447") or show name puts in its name and links its page.
// Lineage: its phenotype and genotype fill where empty, and its own known ancestors fill the slots
// behind it that still say "Unknown" (Dunphrey as Sire: his sire goes in SS, his dam in SD...).
// Foals: its sex, phenotype and genotype fill where empty. Nothing you've typed is replaced.
(() => {
    const data = document.getElementById('site-horses-data');
    const note = document.querySelector('[data-lineage-note]');
    if (!data) return;
    const horses = JSON.parse(data.textContent);
    const lower = (s) => (s || '').trim().toLowerCase();

    // Same order as find_site_horse() in includes/pedigree.php: ID, then name, then show name;
    // nothing when two horses share what was typed.
    function find(typed) {
        const key = lower(typed);
        if (!key || key === 'unknown') return null;
        const id = key.replace(/^#/, '');
        for (const test of [(h) => lower(h.horse_id) === id, (h) => lower(h.name) === key, (h) => h.show_name && lower(h.show_name) === key]) {
            const matches = horses.filter(test);
            if (matches.length === 1) return matches[0];
            if (matches.length) return null;
        }
        return null;
    }
    const isUnknown = (value) => ['', 'unknown'].includes(lower(value));
    const fillIfEmpty = (input, value) => {
        if (input && value && input.value.trim() === '') input.value = value;
    };
    const linkTo = (input, horse) => {
        if (input && (input.value.trim() === '' || input.value.startsWith('/horses/'))) input.value = `/horses/${horse.id}`;
    };

    const lineageField = (slot, part) => document.querySelector(`[name="lineage[${slot}][${part}]"]`);
    function fillLineage(nameInput, horse) {
        const slot = nameInput.dataset.slot;
        linkTo(lineageField(slot, 'url'), horse);
        fillIfEmpty(lineageField(slot, 'phenotype'), horse.phenotype);
        fillIfEmpty(lineageField(slot, 'genotype'), horse.genotype);

        // The horse's ancestors, moved back a generation: its "s" becomes this slot + "s".
        let filled = 0;
        Object.entries(horse.lineage || {}).forEach(([theirSlot, entry]) => {
            const target = slot + theirSlot;
            const targetName = lineageField(target, 'name');
            if (target.length > 3 || !targetName || !isUnknown(targetName.value)) return;
            targetName.value = entry.name;
            fillIfEmpty(lineageField(target, 'url'), entry.url);
            fillIfEmpty(lineageField(target, 'phenotype'), entry.phenotype);
            fillIfEmpty(lineageField(target, 'genotype'), entry.genotype);
            filled++;
        });
        if (note) {
            note.textContent = `${horse.name} is linked to their page` + (filled ? `, and ${filled} of their ancestors were filled in.` : '.');
            note.hidden = false;
        }
    }

    function fillFoal(nameInput, horse) {
        const row = nameInput.closest('.foal-row');
        const part = (name) => row.querySelector(`[name$="[${name}]"]`);
        linkTo(part('url'), horse);
        const sex = part('sex');
        if (sex && !sex.value && horse.sex) sex.value = horse.sex;
        fillIfEmpty(part('phenotype'), horse.phenotype);
        fillIfEmpty(part('genotype'), horse.genotype);
    }

    function fill(input) {
        const horse = find(input.value);
        if (!horse) return;
        input.value = horse.name; // the horse's own name, even when its ID was typed
        if (input.classList.contains('lineage-name')) fillLineage(input, horse);
        else fillFoal(input, horse);
    }

    // Delegated, so foal rows added later work too. "change" fires on leaving the box; picking a
    // suggestion fires "input" with the whole value at once.
    const form = document.querySelector('.lineage-name, .foal-name')?.form;
    if (!form) return;
    const isAutofill = (el) => el.matches?.('.lineage-name, .foal-name');
    form.addEventListener('change', (e) => isAutofill(e.target) && fill(e.target));
    form.addEventListener('input', (e) => {
        if (isAutofill(e.target) && (e.inputType === 'insertReplacementText' || e.inputType === undefined)) fill(e.target);
    });
})();
