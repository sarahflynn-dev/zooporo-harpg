# Zooporo HARPG Showcase
A website to display all of my HARPG breeds, worlds, and achievements. HARPG sites come and go, and DeviantArt is a whole other story, so I needed a place to permanently house all of my critters.

## Running locally
This is a plain PHP site (requires PHP 8.4, no dependencies). `index.php` routes every URL to a page in `pages/`, wrapped in `includes/header.php` and `includes/footer.php`.

```sh
php -S localhost:8000 index.php
```

On Apache hosting, the included `.htaccess` sends all non-file requests to `index.php`.

## Horses database
Horses are stored in a local SQLite database at `data/zooporo.sqlite`. It's created automatically the first time the site runs, and it's git-ignored along with uploaded images (`uploads/`). PHP needs the `pdo_sqlite` and `fileinfo` extensions turned on in `php.ini`.

Registration is **invite-only**. Admins create single-use invite codes at `/admin/invites` (the "Admin" link in the top bar) or with `bin/user.php invite`, and send people the invite link (`/register?code=XXXXX-XXXXX`). To register you need the code plus email, username, password and birthday (13 or older); a Toyhouse username is optional. Invited accounts are approved straight away. Admins can revoke an account at `/admin/users`, which stops it adding or editing horses (its horses stay up). Logged-in users manage their details, password, and connections at `/account`, and can log in with their username or email.

Manage accounts from the command line (`<user>` is a username or an email address):

```sh
php bin/user.php add <username>          # create an approved account (asks for a password)
php bin/user.php admin <user>            # make an account an admin (also approves it)
php bin/user.php unadmin <user>          # remove admin rights
php bin/user.php approve <user>          # let an account add and edit horses
php bin/user.php revoke <user>           # stop an account adding or editing horses
php bin/user.php invite [count] [note]   # print single-use invite codes
php bin/user.php password <user>         # change a password
php bin/user.php delete <user>           # delete an account and its horses
php bin/user.php list
```

Approved users can add horses at `/horses/new` (name, breed, sex, age, coat, personality, story, and an image up to 5 MB). Horses show at `/horses`, `/horses/<id>`, and on their breed's page. Only the account that added a horse can edit or delete it.

To change the schema later, append a new entry to the `$migrations` list in `includes/db.php`; it runs once on the next request.

## Discord connection
The Connect Discord button on `/account` uses Discord OAuth and only reads the account's ID and username. To turn it on:

1. Create an application at https://discord.com/developers/applications.
2. Under **OAuth2**, add the redirect `http://localhost:8000/account/discord/callback` (and your live site's `https://.../account/discord/callback`).
3. Copy `config.example.php` to `config.php` and fill in the client ID and secret. `config.php` is git-ignored.

Toyhouse has no public login API, so the Toyhouse connection is the username the person enters, linked to their toyhou.se profile.
