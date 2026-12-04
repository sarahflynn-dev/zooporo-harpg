		</main>

		<footer id="contact" class="olive">
			<div class="footer-mark caps">
				<a class="tree" href="/" title="Home" aria-label="Zooporo HARPG home"><?= site_logo_svg() ?></a>
				Zooporo HARPG Archive © 2026–2027
			</div>
			<nav class="footer-crumbs caps" aria-label="Site">
				<a href="/">Home</a><a href="/stables">Stables</a><a href="/handlers">Handlers</a><a href="/pets">Pets</a><a href="/gallery">Gallery</a>
			</nav>
			<?php // Social profiles: set each address in FOOTER_SOCIALS (includes/helpers.php). ?>
			<ul class="footer-socials list-unstyled">
				<?php foreach (FOOTER_SOCIALS as $name => [$url, $icon]): ?>
					<li><a href="<?= e($url) ?>" title="<?= e($name) ?>" aria-label="<?= e($name) ?>"<?= $url !== '#' ? ' target="_blank" rel="noopener me"' : '' ?>><?= $icon ?></a></li>
				<?php endforeach ?>
			</ul>
			<div class="footer-bottom caps d-flex flex-wrap justify-content-between gap-2">
				<span>© 2026 Zooporo HARPG</span>
				<span><a href="/about">About</a><a href="/privacy">Privacy</a></span>
			</div>
		</footer>
	</div>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
	<script src="<?= asset('/static/js/site.js') ?>" defer></script>
</body>

</html>
