// Picture fields (picture_input() in includes/image_fields.php): switch between the Upload and
// Link panels, and preview a typed link.
(() => {
    document.querySelectorAll('[data-picture-input]').forEach((box) => {
        const radios = box.querySelectorAll('input[type="radio"]');
        const show = () => {
            const mode = [...radios].find((r) => r.checked)?.value || 'upload';
            box.querySelectorAll('[data-source-panel]').forEach((p) => { p.hidden = p.dataset.sourcePanel !== mode; });
        };
        radios.forEach((r) => r.addEventListener('change', show));
        show();

        const urlInput = box.querySelector('[data-source-panel="link"] input');
        const preview = box.querySelector('.link-preview');
        if (!urlInput || !preview) return;
        const previewImg = preview.querySelector('img');
        const showPreview = () => {
            const url = normalizeImageUrl(urlInput.value);
            if (!url) { preview.hidden = true; return; }
            previewImg.onload = () => { preview.hidden = false; preview.classList.remove('is-broken'); };
            previewImg.onerror = () => { preview.hidden = false; preview.classList.add('is-broken'); };
            previewImg.src = url;
        };
        urlInput.addEventListener('change', showPreview);
        urlInput.addEventListener('input', () => { clearTimeout(urlInput._t); urlInput._t = setTimeout(showPreview, 500); });
        showPreview();
    });
})();

/** A typed image link as the server stores it (parse_image_url): trimmed, https:// added. '' if it isn't one. */
function normalizeImageUrl(typed) {
    let url = typed.trim();
    if (!url) return '';
    if (!/^https?:\/\//i.test(url)) url = 'https://' + url;
    return /^https?:\/\/[^\s/]+\.[^\s]*$/i.test(url) ? url : '';
}

// Thumbnail cropper (pages/_image_fields.php).
// Shows the picture inside a fixed 5:7 frame; drag (mouse, touch or arrow keys) to move it and use
// the slider or mouse wheel to zoom. The visible area is written to hidden crop_x/y/w/h fields in
// the picture's own pixels, and the server cuts the 600x840 thumbnail from it on save. A linked
// picture is shown straight from its site; the server downloads it to cut the same area.
(() => {
    const root = document.querySelector('[data-cropper]');
    if (!root) return;

    const frame = root.querySelector('.crop-frame');
    const img = frame.querySelector('img');
    const zoom = root.querySelector('#crop_zoom');
    const reset = root.querySelector('.crop-reset');
    const field = (name) => root.querySelector(`[name="${name}"]`);
    const form = root.closest('form');
    const empty = root.querySelector('.crop-empty');
    const emptyText = empty.textContent;
    const ratio = parseFloat(root.dataset.ratio) || 600 / 840;
    const saved = {
        main: root.dataset.image || '',
        custom: root.dataset.custom || '',
        crop: root.dataset.crop ? JSON.parse(root.dataset.crop) : null,
    };

    // One picture's state, like read_picture() on the server: what it is now and whether it changed.
    function picture(names, savedSrc, savedIsFile) {
        const el = (name) => form.querySelector(`[name="${name}"]`);
        const keep = { src: savedSrc, has: !!savedSrc, changed: false };
        const none = { has: false, changed: !!savedSrc };
        if (el(names.remove)?.checked) return none;
        if (form.querySelector(`[name="${names.mode}"]:checked`)?.value === 'link') {
            const typed = el(names.url)?.value.trim() || '';
            if (!typed) return savedSrc && !savedIsFile ? none : keep;
            const url = normalizeImageUrl(typed);
            if (!url) return none; // not a web address (yet): nothing to show
            if (url === savedSrc && !savedIsFile) return keep;
            return { src: url, has: true, changed: true, kind: 'link' };
        }
        const file = el(names.file)?.files[0];
        return file ? { file, has: true, changed: true, kind: 'new' } : keep;
    }

    let source = null;      // { key, url, crop }
    let objectUrl = null;
    let nw = 0, nh = 0;     // picture size in its own pixels
    let base = 1;           // scale at which the picture just covers the frame
    let z = 1;              // zoom on top of base (slider value)
    let ox = 0, oy = 0;     // picture's top-left corner, relative to the frame, in screen pixels

    // Which picture the thumbnail is cut from. Must match process_image_fields() on the server.
    function pickSource() {
        const main = picture({ mode: 'image_mode', file: 'image', url: 'image_url', remove: 'remove_image' }, saved.main, !!root.dataset.imageFile);
        const custom = picture({ mode: 'thumb_mode', file: 'thumb_file', url: 'thumb_url', remove: 'remove_thumb_source' }, saved.custom, !!root.dataset.customFile);
        const as = (key, p, crop = null) => ({ key, file: p.file, url: p.src, crop });
        if (custom.changed && custom.has) return as(`custom-${custom.kind}`, custom);
        if (main.changed) return main.has ? as(`main-${main.kind}`, main) : null;
        if (custom.has) return as('existing-custom', custom, saved.crop);
        if (main.has) return as('existing-main', main, saved.custom ? null : saved.crop);
        return null;
    }

    const frameW = () => frame.clientWidth;
    const frameH = () => frame.clientWidth / ratio;
    const scale = () => base * z;

    function clamp() {
        const s = scale();
        ox = Math.min(0, Math.max(frameW() - nw * s, ox));
        oy = Math.min(0, Math.max(frameH() - nh * s, oy));
    }

    function render() {
        clamp();
        const s = scale();
        img.style.width = `${nw * s}px`;
        img.style.height = `${nh * s}px`;
        img.style.transform = `translate(${ox}px, ${oy}px)`;
        const crop = currentCrop();
        field('crop_x').value = crop.x;
        field('crop_y').value = crop.y;
        field('crop_w').value = crop.w;
        field('crop_h').value = crop.h;
        field('crop_source').value = source?.key ?? '';
    }

    function currentCrop() {
        const s = scale();
        return {
            x: Math.round(-ox / s),
            y: Math.round(-oy / s),
            w: Math.round(frameW() / s),
            h: Math.round(frameH() / s),
        };
    }

    // Position the picture to show `crop` (picture pixels), or centered and fully zoomed out.
    function place(crop) {
        base = Math.max(frameW() / nw, frameH() / nh);
        if (crop && crop.w > 0) {
            z = Math.max(1, frameW() / crop.w / base);
            zoom.max = Math.max(4, Math.ceil(z));
            ox = -crop.x * scale();
            oy = -crop.y * scale();
        } else {
            z = 1;
            ox = (frameW() - nw * scale()) / 2;
            oy = (frameH() - nh * scale()) / 2;
        }
        zoom.value = z;
        render();
    }

    function setZoom(next) {
        next = Math.min(parseFloat(zoom.max), Math.max(1, next));
        // Zoom around the frame's center so the middle of the picture stays put.
        const cx = (frameW() / 2 - ox) / scale();
        const cy = (frameH() / 2 - oy) / scale();
        z = next;
        ox = frameW() / 2 - cx * scale();
        oy = frameH() / 2 - cy * scale();
        zoom.value = z;
        render();
    }

    function refresh() {
        const next = pickSource();
        if (next && source && next.key === source.key && next.file === source.file && next.url === source.url) return; // same picture
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        source = next;
        root.classList.toggle('is-empty', !next);
        empty.textContent = emptyText;
        if (!next) {
            img.removeAttribute('src');
            ['crop_x', 'crop_y', 'crop_w', 'crop_h', 'crop_source'].forEach((n) => (field(n).value = ''));
            return;
        }
        const url = next.file ? (objectUrl = URL.createObjectURL(next.file)) : next.url;
        img.onload = () => {
            // naturalWidth/Height already account for EXIF rotation, like the server does.
            nw = img.naturalWidth;
            nh = img.naturalHeight;
            zoom.max = 4;
            place(next.crop);
        };
        img.onerror = () => {
            root.classList.add('is-empty');
            if (!next.file) empty.textContent = "That link didn't load as a picture. Use the link to the image file itself (right-click the picture, then Copy image address).";
            field('crop_source').value = '';
        };
        img.src = url;
    }

    // Dragging (mouse, pen and touch).
    let drag = null;
    frame.addEventListener('pointerdown', (e) => {
        if (!source) return;
        drag = { x: e.clientX, y: e.clientY, ox, oy };
        frame.setPointerCapture(e.pointerId);
        frame.classList.add('is-dragging');
    });
    frame.addEventListener('pointermove', (e) => {
        if (!drag) return;
        ox = drag.ox + (e.clientX - drag.x);
        oy = drag.oy + (e.clientY - drag.y);
        render();
    });
    const endDrag = () => { drag = null; frame.classList.remove('is-dragging'); };
    frame.addEventListener('pointerup', endDrag);
    frame.addEventListener('pointercancel', endDrag);

    frame.addEventListener('wheel', (e) => {
        if (!source) return;
        e.preventDefault();
        setZoom(z * Math.exp(-e.deltaY * 0.0015));
    }, { passive: false });

    frame.addEventListener('keydown', (e) => {
        if (!source) return;
        const step = e.shiftKey ? 40 : 8;
        const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
        if (moves[e.key]) {
            e.preventDefault();
            ox += moves[e.key][0];
            oy += moves[e.key][1];
            render();
        } else if (e.key === '+' || e.key === '=') {
            setZoom(z * 1.1);
        } else if (e.key === '-') {
            setZoom(z / 1.1);
        }
    });

    zoom.addEventListener('input', () => setZoom(parseFloat(zoom.value)));
    reset.addEventListener('click', () => source && place(null));

    // Keep the same crop when the frame changes size (window resize, layout change).
    let lastWidth = 0;
    new ResizeObserver(() => {
        if (!source || !nw || frameW() === 0 || frameW() === lastWidth) return;
        const crop = lastWidth ? currentCrop() : null;
        lastWidth = frameW();
        if (crop) place(crop);
    }).observe(frame);

    // Any change to the picture fields (files, Upload/Link, links, Remove checkboxes) may change the picture.
    const fieldNames = ['image', 'image_mode', 'image_url', 'remove_image', 'thumb_file', 'thumb_mode', 'thumb_url', 'remove_thumb_source'];
    form.addEventListener('change', (e) => { if (fieldNames.includes(e.target.name)) refresh(); });
    let typing;
    form.addEventListener('input', (e) => {
        if (e.target.name === 'image_url' || e.target.name === 'thumb_url') { clearTimeout(typing); typing = setTimeout(refresh, 500); }
    });
    refresh();
})();
