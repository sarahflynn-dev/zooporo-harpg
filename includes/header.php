<?php
// $path comes from index.php; used to highlight the current nav item.
$current = $path ?? '/';
$isActive = fn(string $prefix): string => ($prefix === '/' ? $current === '/' : str_starts_with($current, $prefix)) ? ' active" aria-current="page' : '';
$user = current_user();
$banner = site_banner($current);
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?= $pageTitle ? e($pageTitle) . ' · ' : '' ?>Zooporo HARPG</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous" />
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;1,400&family=Jost:wght@300;400;500&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="<?= asset('/static/css/style.css') ?>" />
	<link rel="icon" href="<?= asset('/static/favicon.png') ?>" />
	<?php if ($bgCss = site_background_css()): ?>
		<?php // Chosen at /admin/background; colors are validated and the URL escaped in site_background_css(). ?>
		<style>body { <?= $bgCss ?> }</style>
	<?php endif ?>
</head>

<body>
	<div class="site-frame">
		<div class="topbar caps d-flex justify-content-end align-items-center">
			<?php if ($user): ?>
				<?php if ($user['is_admin']): ?>
					<a href="/admin/invites">Admin</a>
				<?php endif ?>
				<a href="/account" class="topbar-user"><?= e($user['username']) ?></a>
				<form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="topbar-btn" type="submit">Log out</button></form>
			<?php else: ?>
				<a href="/login">Log in</a>
				<a href="/register">Register</a>
			<?php endif ?>
		</div>

		<?php if ($banner): ?>
			<?php // Full width; the height follows the image. Set by admins at /admin/banner. ?>
			<div class="site-banner">
				<img src="<?= e($banner['src']) ?>" alt="<?= e($banner['alt']) ?>"<?= $banner['width'] ? ' width="' . $banner['width'] . '" height="' . $banner['height'] . '"' : '' ?><?= $banner['external'] ? ' referrerpolicy="no-referrer"' : '' ?> />
			</div>
		<?php endif ?>

		<nav class="navbar navbar-expand-lg sticky-top">
			<div class="container-fluid px-0">
				<a class="navbar-brand" href="/">
					<span class="logo">Zooporo</span>
					<span class="logo-sub">HARPG</span>
				</a>
				<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNavDropdown" aria-controls="navbarNavDropdown" aria-expanded="false" aria-label="Toggle navigation">
					<span class="navbar-toggler-icon"></span>
				</button>
				<div class="collapse navbar-collapse" id="navbarNavDropdown">
					<ul class="navbar-nav mx-auto">
						<li class="nav-item"><a class="nav-link<?= $isActive('/') ?>" href="/">Home</a></li>
						<?php // The Stables and Breeds dropdowns, edited at /admin/menus (nav_menu() in includes/breeds.php). ?>
						<?php foreach (NAV_MENUS as $menuKey => $menuLabel): ?>
							<?php
							$menuItems = nav_menu($menuKey);
							$menuActive = $menuKey === 'breeds' && $isActive('/breed');
							foreach ($menuItems as $item) {
								if (!isset($item['divider']) && str_starts_with($item['url'], '/') && $item['url'] !== '/' && $isActive($item['url'])) $menuActive = true;
							}
							?>
							<li class="nav-item dropdown">
								<a class="nav-link dropdown-toggle<?= $menuActive ? ' active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><?= e($menuLabel) ?></a>
								<ul class="dropdown-menu">
									<?php foreach ($menuItems as $item): ?>
										<?php if (isset($item['divider'])): ?>
											<li><hr class="dropdown-divider" /></li>
										<?php else: ?>
											<li><a class="dropdown-item" href="<?= e($item['url']) ?>"<?= str_starts_with($item['url'], '/') ? '' : ' target="_blank" rel="noopener"' ?>><?= e($item['label']) ?></a></li>
										<?php endif ?>
									<?php endforeach ?>
								</ul>
							</li>
						<?php endforeach ?>
						<li class="nav-item"><a class="nav-link<?= $isActive('/horses') ?>" href="/horses">Horses</a></li>
						<li class="nav-item"><a class="nav-link<?= $isActive('/gallery') ?>" href="/gallery">Gallery</a></li>
					</ul>
					<a class="nav-star d-none d-lg-inline-block" href="/" title="Home" aria-label="Zooporo HARPG home"><?= site_logo_svg() ?></a>
				</div>
			</div>
		</nav>

		<main class="paper">
			<?php foreach (take_flashes() as $message): ?>
				<div class="flash caps" role="status"><?= e($message) ?></div>
			<?php endforeach ?>
