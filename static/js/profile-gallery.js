// Stable, handler and pet pages: clicking a picture in the strip under the main image shows it as
// the main image, with its caption (pages/profiles/_gallery.php).
(() => {
    const strip = document.querySelector('[data-image-strip]');
    const main = document.querySelector('[data-gallery-main]');
    const caption = document.querySelector('[data-gallery-caption]');
    if (!strip || !main) return;
    strip.addEventListener('click', (e) => {
        const thumb = e.target.closest('.strip-thumb');
        if (!thumb || e.ctrlKey || e.metaKey || e.shiftKey) return; // let those open the picture on its own
        e.preventDefault();
        main.src = thumb.getAttribute('href');
        caption.textContent = thumb.dataset.caption;
        caption.hidden = !thumb.dataset.caption;
        strip.querySelectorAll('.strip-thumb').forEach((t) => t.classList.toggle('is-active', t === thumb));
    });
})();
