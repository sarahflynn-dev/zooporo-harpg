// Admin background page: show the fields for the chosen style, and a live preview.
// Must match site_background_css() in includes/settings.php.
(() => {
    const form = document.querySelector('[data-bg-form]');
    if (!form) return;
    const preview = form.querySelector('[data-bg-preview]');
    const field = (name) => form.querySelector(`[name="${name}"]`);
    let fileUrl = null; // object URL of a newly chosen file

    function update() {
        const type = form.querySelector('input[name="type"]:checked')?.value || 'default';
        form.querySelectorAll('[data-bg-panel]').forEach((el) => { el.hidden = !el.dataset.bgPanel.split(' ').includes(type); });
        form.querySelectorAll('[data-bg-only]').forEach((el) => { el.hidden = el.dataset.bgOnly !== type; });

        const color = field('color').value;
        const style = preview.style;
        style.background = '';
        if (type === 'default') {
            style.background = 'radial-gradient(ellipse at 10% 20%, rgba(66,79,52,.55), transparent 55%), radial-gradient(ellipse at 90% 70%, rgba(66,79,52,.45), transparent 55%), linear-gradient(180deg, #1B1D14, #12140D)';
        } else if (type === 'color') {
            style.background = color;
        } else if (type === 'gradient') {
            const dir = field('direction').value;
            const c2 = field('color2').value;
            style.background = dir === 'radial' ? `radial-gradient(circle at center, ${color}, ${c2})` : `linear-gradient(${dir}, ${color}, ${c2})`;
        } else if (type === 'image') {
            const linking = form.querySelector('input[name="image_mode"]:checked')?.value === 'link';
            const src = linking ? field('image_url').value.trim() : (fileUrl || preview.dataset.image);
            const fit = field('fit').value;
            style.backgroundColor = color;
            if (src) {
                style.backgroundImage = `url("${src.replace(/["\\]/g, '')}")`;
                style.backgroundSize = fit === 'tile' ? 'auto' : fit;
                style.backgroundRepeat = fit === 'tile' ? 'repeat' : 'no-repeat';
                style.backgroundPosition = fit === 'tile' ? 'top left' : 'center';
            }
        }
    }

    form.addEventListener('input', update);
    form.addEventListener('change', (e) => {
        if (e.target.name === 'image' && e.target.files[0]) {
            if (fileUrl) URL.revokeObjectURL(fileUrl);
            fileUrl = URL.createObjectURL(e.target.files[0]);
        }
        update();
    });
    update();
})();
