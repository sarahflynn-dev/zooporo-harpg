// Rich text editor for gallery literature (pages/gallery/form.php), plus the upload-or-link image
// switch used by the gallery form and the admin banner page.
// The textarea holds the HTML and is what gets posted; with JavaScript off it is shown as-is.
// The server cleans whatever arrives (sanitize_literature in includes/gallery.php); the paste
// cleanup here only keeps the editor tidy while typing.
(() => {
    // Keep in step with LITERATURE_TAGS in includes/gallery.php.
    const KEEP = {
        P: 'p', DIV: 'p', BR: 'br', HR: 'hr', H1: 'h2', H2: 'h2', H3: 'h3', H4: 'h4', H5: 'h4', H6: 'h4',
        STRONG: 'strong', B: 'strong', EM: 'em', I: 'em', U: 'u', S: 's', STRIKE: 's', DEL: 's',
        BLOCKQUOTE: 'blockquote', UL: 'ul', OL: 'ol', LI: 'li', A: 'a',
    };
    const DROP = new Set(['SCRIPT', 'STYLE', 'TEMPLATE', 'IFRAME', 'OBJECT', 'EMBED', 'SVG', 'MATH', 'NOSCRIPT',
        'HEAD', 'TITLE', 'TEXTAREA', 'SELECT', 'BUTTON', 'INPUT', 'FORM', 'IMG', 'VIDEO', 'AUDIO', 'CANVAS', 'META', 'LINK']);

    /** Copies only allowed tags (no attributes but a checked href) from `from` into `to`. */
    function cleanInto(from, to) {
        for (const node of from.childNodes) {
            if (node.nodeType === Node.TEXT_NODE) {
                to.append(node.data);
            } else if (node.nodeType === Node.ELEMENT_NODE && !DROP.has(node.tagName.toUpperCase())) {
                const tag = KEEP[node.tagName.toUpperCase()];
                if (!tag) { cleanInto(node, to); continue; }
                if (tag === 'a') {
                    const href = (node.getAttribute('href') || '').trim();
                    if (!/^(https?:\/\/|mailto:)/i.test(href)) { cleanInto(node, to); continue; }
                    const a = document.createElement('a');
                    a.href = href;
                    cleanInto(node, a);
                    to.append(a);
                    continue;
                }
                const el = document.createElement(tag);
                if (tag !== 'br' && tag !== 'hr') cleanInto(node, el);
                to.append(el);
            }
        }
    }

    function textToHtml(text) {
        const box = document.createElement('div');
        for (const para of text.replace(/\r/g, '').split(/\n{2,}/)) {
            const p = document.createElement('p');
            para.split('\n').forEach((line, i) => {
                if (i) p.append(document.createElement('br'));
                p.append(line);
            });
            box.append(p);
        }
        return box.innerHTML;
    }

    for (const root of document.querySelectorAll('[data-rich-editor]')) {
        const textarea = root.querySelector('textarea');
        const area = root.querySelector('.rich-area');
        const toolbar = root.querySelector('.rich-toolbar');

        area.innerHTML = textarea.value; // already cleaned by the server
        if (!area.textContent.trim() && !area.querySelector('hr')) area.innerHTML = '<p><br></p>';
        textarea.hidden = true;
        area.hidden = false;
        toolbar.hidden = false;
        document.execCommand('defaultParagraphSeparator', false, 'p');

        const sync = () => {
            const empty = !area.textContent.trim() && !area.querySelector('hr');
            textarea.value = empty ? '' : area.innerHTML;
            area.classList.toggle('is-empty', empty);
        };
        sync();
        area.addEventListener('input', sync);
        root.closest('form')?.addEventListener('submit', sync);

        // Keep the text selection when a toolbar button is pressed.
        toolbar.addEventListener('mousedown', (e) => { if (e.target.closest('button')) e.preventDefault(); });
        toolbar.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-cmd]');
            if (!btn) return;
            area.focus();
            const cmd = btn.dataset.cmd;
            if (cmd === 'formatBlock') {
                // Pressing H2 inside an H2 (or Quote inside a quote) turns it back into a paragraph.
                const current = (document.queryCommandValue('formatBlock') || '').toLowerCase();
                document.execCommand('formatBlock', false, current === btn.dataset.value ? 'p' : btn.dataset.value);
            } else if (cmd === 'createLink') {
                let url = prompt('Link address (https://…)');
                if (!url) return;
                url = url.trim();
                if (!/^(https?:\/\/|mailto:)/i.test(url)) url = 'https://' + url;
                document.execCommand('createLink', false, url);
            } else if (cmd === 'removeFormat') {
                document.execCommand('removeFormat');
                document.execCommand('formatBlock', false, 'p');
            } else {
                document.execCommand(cmd);
            }
            sync();
            updateState();
        });

        area.addEventListener('paste', (e) => {
            e.preventDefault();
            const html = e.clipboardData.getData('text/html');
            let clean;
            if (html) {
                const box = document.createElement('div');
                cleanInto(new DOMParser().parseFromString(html, 'text/html').body, box);
                clean = box.innerHTML;
            } else {
                clean = textToHtml(e.clipboardData.getData('text/plain'));
            }
            document.execCommand('insertHTML', false, clean);
            sync();
        });

        // Show which formats apply where the cursor is.
        function updateState() {
            if (!area.contains(document.getSelection()?.anchorNode)) return;
            const block = (document.queryCommandValue('formatBlock') || '').toLowerCase();
            for (const btn of toolbar.querySelectorAll('button[data-cmd]')) {
                const { cmd, value } = btn.dataset;
                let on = false;
                if (cmd === 'formatBlock') on = block === value && value !== 'p';
                else if (['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'].includes(cmd)) {
                    on = document.queryCommandState(cmd);
                }
                btn.classList.toggle('active', on);
                btn.setAttribute('aria-pressed', on);
            }
        }
        document.addEventListener('selectionchange', updateState);
    }

    // Featuring: add and remove horse / handler / pet rows. Without JavaScript each type shows
    // one blank row per save.
    for (const group of document.querySelectorAll('[data-subject-rows]')) {
        const rows = group.querySelector('.subject-rows');
        const add = group.querySelector('.subject-add');
        if (!rows || !add) continue;
        const max = parseInt(group.dataset.max, 10) || 50;
        let next = rows.children.length; // keeps field names unique
        const update = () => { add.hidden = rows.children.length >= max; };

        add.addEventListener('click', () => {
            const row = rows.firstElementChild.cloneNode(true);
            row.querySelectorAll('select').forEach((select) => {
                select.selectedIndex = 0;
                select.name = select.name.replace(/\]\[\d+\]\[/, `][${next}][`);
            });
            next++;
            rows.append(row);
            row.querySelector('select').focus();
            update();
        });
        rows.addEventListener('click', (e) => {
            const row = e.target.closest('.subject-remove')?.closest('.subject-row');
            if (!row) return;
            if (rows.children.length > 1) row.remove();
            else row.querySelectorAll('select').forEach((s) => (s.selectedIndex = 0)); // keep one empty row
            update();
        });
        update();
    }

    // Image source: upload a file, or link to one.
    const form = document.querySelector('[data-image-mode-form]');
    if (form) {
        const panels = form.querySelectorAll('[data-mode-panel]');
        const showMode = () => {
            const mode = form.querySelector('input[name="image_mode"]:checked')?.value || 'upload';
            panels.forEach((p) => { p.hidden = p.dataset.modePanel !== mode; });
        };
        form.querySelectorAll('input[name="image_mode"]').forEach((r) => r.addEventListener('change', showMode));
        showMode();

        const urlInput = form.querySelector('#image_url');
        const preview = form.querySelector('.link-preview');
        const previewImg = preview?.querySelector('img');
        const showPreview = () => {
            const url = urlInput.value.trim();
            if (!/^https?:\/\/\S+$/i.test(url)) { preview.hidden = true; return; }
            previewImg.onload = () => { preview.hidden = false; preview.classList.remove('is-broken'); };
            previewImg.onerror = () => { preview.hidden = false; preview.classList.add('is-broken'); };
            previewImg.src = url;
        };
        if (urlInput && preview) {
            urlInput.addEventListener('change', showPreview);
            urlInput.addEventListener('input', () => { clearTimeout(urlInput._t); urlInput._t = setTimeout(showPreview, 500); });
            showPreview();
        }
    }
})();
