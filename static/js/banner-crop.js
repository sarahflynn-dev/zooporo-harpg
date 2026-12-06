// The optional banner crop on the stable form (pages/profiles/form.php). Shows the banner in a 3:1
// frame like the stable's page; drag (mouse, touch, arrow keys) and zoom to choose what shows. The
// shown part goes into banner_crop as fractions of the picture ({x, y, w, h, r}, see
// parse_banner_crop()), or '' to keep the banner centered. A second preview shows the stables list
// card, which keeps the middle of the crop in view.
(() => {
    const root = document.querySelector('[data-banner-cropper]');
    if (!root) return;
    const form = root.closest('form');
    const frame = root.querySelector('.banner-crop-frame');
    const img = frame.querySelector('img');
    const zoom = root.querySelector('#banner_zoom');
    const field = root.querySelector('[name="banner_crop"]');
    const card = root.querySelector('.banner-card-preview img');
    const cardName = root.querySelector('[data-banner-card-name]');
    const saved = { src: root.dataset.src || '', crop: root.dataset.crop ? JSON.parse(root.dataset.crop) : null };
    const RATIO = 3;

    let src = null, objectUrl = null;
    let nw = 0, nh = 0, base = 1, z = 1, ox = 0, oy = 0;
    let touched = false; // only a crop the user chose (or the saved one) is saved

    const W = () => frame.clientWidth;
    const H = () => frame.clientWidth / RATIO;
    const s = () => base * z;

    // Which picture the banner is now, like read_picture() on the server.
    function current() {
        const el = (name) => form.querySelector(`[name="${name}"]`);
        if (el('remove_banner')?.checked) return null;
        if (form.querySelector('[name="banner_mode"]:checked')?.value === 'link') {
            let url = (el('banner_image_url')?.value || '').trim();
            if (!url) return null;
            if (!/^https?:\/\//i.test(url)) url = 'https://' + url;
            return { url };
        }
        const file = el('banner_image')?.files[0];
        return file ? { file } : (saved.src ? { url: saved.src } : null);
    }

    function crop() {
        const k = s();
        return { x: -ox / (nw * k), y: -oy / (nh * k), w: W() / (nw * k), h: H() / (nh * k), r: nh / nw };
    }

    function render() {
        const k = s();
        ox = Math.min(0, Math.max(W() - nw * k, ox));
        oy = Math.min(0, Math.max(H() - nh * k, oy));
        img.style.width = `${nw * k}px`;
        img.style.height = `${nh * k}px`;
        img.style.transform = `translate(${ox}px, ${oy}px)`;
        const c = crop();
        const focus = (start, size) => (size >= 1 ? 50 : Math.max(0, Math.min(100, (start / (1 - size)) * 100)));
        card.style.objectPosition = `${focus(c.x, c.w)}% ${focus(c.y, c.h)}%`;
        const round = (v) => Math.round(v * 100000) / 100000;
        field.value = touched ? JSON.stringify({ x: round(c.x), y: round(c.y), w: round(c.w), h: round(c.h), r: round(c.r) }) : '';
    }

    function place(c) {
        base = Math.max(W() / nw, H() / nh);
        if (c && c.w > 0) {
            z = Math.max(1, W() / (c.w * nw) / base);
            zoom.max = Math.max(4, Math.ceil(z));
            ox = -c.x * nw * s();
            oy = -c.y * nh * s();
        } else {
            z = 1;
            ox = (W() - nw * s()) / 2;
            oy = (H() - nh * s()) / 2;
        }
        zoom.value = z;
        render();
    }

    function setZoom(next) {
        next = Math.min(parseFloat(zoom.max), Math.max(1, next));
        const cx = (W() / 2 - ox) / s(), cy = (H() / 2 - oy) / s();
        z = next;
        ox = W() / 2 - cx * s();
        oy = H() / 2 - cy * s();
        zoom.value = z;
        touched = true;
        render();
    }

    function refresh() {
        const next = current();
        const nextSrc = next ? (next.file ? next.file : next.url) : null;
        if (nextSrc === src) return;
        src = nextSrc;
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        root.classList.toggle('is-empty', !next);
        if (!next) { field.value = ''; return; }
        const url = next.file ? (objectUrl = URL.createObjectURL(next.file)) : next.url;
        const isSaved = !next.file && next.url === saved.src;
        img.onload = () => {
            nw = img.naturalWidth;
            nh = img.naturalHeight;
            zoom.max = 4;
            touched = isSaved && !!saved.crop;
            root.classList.remove('is-empty');
            place(isSaved ? saved.crop : null);
        };
        img.onerror = () => { root.classList.add('is-empty'); field.value = ''; };
        img.src = card.src = url;
    }

    let drag = null;
    frame.addEventListener('pointerdown', (e) => {
        if (!nw) return;
        drag = { x: e.clientX, y: e.clientY, ox, oy };
        frame.setPointerCapture(e.pointerId);
        frame.classList.add('is-dragging');
    });
    frame.addEventListener('pointermove', (e) => {
        if (!drag) return;
        ox = drag.ox + (e.clientX - drag.x);
        oy = drag.oy + (e.clientY - drag.y);
        touched = true;
        render();
    });
    const endDrag = () => { drag = null; frame.classList.remove('is-dragging'); };
    frame.addEventListener('pointerup', endDrag);
    frame.addEventListener('pointercancel', endDrag);
    frame.addEventListener('wheel', (e) => {
        if (!nw) return;
        e.preventDefault();
        setZoom(z * Math.exp(-e.deltaY * 0.0015));
    }, { passive: false });
    frame.addEventListener('keydown', (e) => {
        if (!nw) return;
        const step = e.shiftKey ? 40 : 8;
        const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
        if (moves[e.key]) {
            e.preventDefault();
            ox += moves[e.key][0];
            oy += moves[e.key][1];
            touched = true;
            render();
        } else if (e.key === '+' || e.key === '=') setZoom(z * 1.1);
        else if (e.key === '-') setZoom(z / 1.1);
    });
    zoom.addEventListener('input', () => setZoom(parseFloat(zoom.value)));
    root.querySelector('[data-banner-reset]').addEventListener('click', () => { if (nw) { touched = false; place(null); } });

    // Keep the same crop when the frame changes size; it has no size while hidden.
    let lastWidth = 0;
    new ResizeObserver(() => {
        if (!nw || W() === 0 || W() === lastWidth) return;
        const c = lastWidth ? crop() : null; // the same part of the picture, at the new size
        lastWidth = W();
        if (c) place(c);
    }).observe(frame);

    const names = ['banner_mode', 'banner_image', 'banner_image_url', 'remove_banner'];
    form.addEventListener('change', (e) => { if (names.includes(e.target.name)) refresh(); });
    let typing;
    form.addEventListener('input', (e) => {
        if (e.target.name === 'banner_image_url') { clearTimeout(typing); typing = setTimeout(refresh, 500); }
        if (e.target.name === 'name') cardName.textContent = e.target.value.trim() || 'Stable name';
        if (e.target.name === 'facility') root.querySelector('[data-banner-card-facility]').textContent = e.target.value.trim();
    });
    refresh();
})();
