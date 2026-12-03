# Zooporo HARPG Showcase
A website to display all of my HARPG breeds, worlds, and achievements. HARPG sites come and go, and DeviantArt is a whole other story, so I needed a place to permanently house all of my critters.

## Running locally
This is a plain PHP site (PHP 8+, no dependencies). `index.php` routes every URL to a page in `pages/`, wrapped in `includes/header.php` and `includes/footer.php`.

```sh
php -S localhost:8000 index.php
```

On Apache hosting, the included `.htaccess` sends all non-file requests to `index.php`.
