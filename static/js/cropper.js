// Thumbnail cropper for the horse form (pages/characters/form.php).
// Shows the picture inside a fixed 5:7 frame; drag (mouse, touch or arrow keys) to move it and use
// the slider or mouse wheel to zoom. The visible area is written to hidden crop_x/y/w/h fields in
// the picture's own pixels, and the server cuts the 600x840 thumbnail from it on save.
(() => {
    const root = document.querySelector('[data-cropper]');
    if (!root) return;

    const frame = root.querySelector('.crop-frame');
    const img = frame.querySelector('img');
    const zoom = root.querySelector('#crop_zoom');
    const reset = root.querySelector('.crop-reset');
    const field = (name) => root.querySelector(`[name="${name}"]`);
    const mainInput = document.getElementById('image');
    const thumbInput = document.getElementById('thumb_file');
    const removeImage = document.getElementById('remove_image');
    const removeCustom = document.getElementById('remove_thumb_source');
    const ratio = parseFloat(root.dataset.ratio) || 600 / 840;
    const saved = {
        main: root.dataset.image || '',
        custom: root.dataset.custom || '',
        crop: root.dataset.crop ? JSON.parse(root.dataset.crop) : null,
    };

    let source = null;      // { key, url, crop }
    let objectUrl = null;
    let nw = 0, nh = 0;     // picture size in its own pixels
    let base = 1;           // scale at which the picture just covers the frame
    let z = 1;              // zoom on top of base (slider value)
    let ox = 0, oy = 0;     // picture's top-left corner, relative to the frame, in screen pixels

    // Which picture the thumbnail is cut from. Must match the server's choice in form.php.
    function pickSource() {
        if (thumbInput?.files[0]) return { key: 'custom-new', file: thumbInput.files[0] };
        if (mainInput?.files[0]) return { key: 'main-new', file: mainInput.files[0] };
        if (removeImage?.checked) return null;
        if (saved.custom && !removeCustom?.checked) return { key: 'existing-custom', url: saved.custom, crop: saved.crop };
        if (saved.main) return { key: 'existing-main', url: saved.main, crop: saved.custom ? null : saved.crop };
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
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        source = next;
        root.classList.toggle('is-empty', !next);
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

    [mainInput, thumbInput, removeImage, removeCustom].forEach((el) => el?.addEventListener('change', refresh));
    refresh();
})();
