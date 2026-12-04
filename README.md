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

## Deploying to DreamHost

The site runs on DreamHost shared hosting as-is: Apache reads the `.htaccess` files, and the
database is the SQLite file in `data/`, so no MySQL database is needed.

1. **Pick PHP 8.4** for the domain in the DreamHost panel (Websites → Manage → PHP), and turn on
   **SSH** for the domain's user (Websites → SFTP Users).
2. **Upload the site** into the domain's folder (e.g. `~/harpg.zooporo.com/`) with SFTP or
   `rsync`. Include the hidden `.htaccess` files (`/.htaccess`, `data/.htaccess`,
   `uploads/.htaccess`). Some SFTP apps skip hidden files unless you turn that on. Don't upload your
   local `data/zooporo.sqlite` or `uploads/horses/` unless you want to copy your local content over.
3. **Create the database** over SSH:
   ```
   cd ~/harpg.zooporo.com
   /usr/local/php84/bin/php bin/init-db.php
   ```
   It checks PHP and its extensions, creates `data/` and `uploads/`, creates every table, and
   checks that the database can't be downloaded. Run it again after every upload of a new version
   to apply new migrations; it never deletes data.
   (If `/usr/local/php84` doesn't exist, `ls /usr/local | grep php` shows the PHP versions installed.)
4. **Create your admin account**:
   ```
   /usr/local/php84/bin/php bin/user.php add <username>
   /usr/local/php84/bin/php bin/user.php admin <username>
   ```
   Then log in on the site and use **Admin → Invites** to invite people.
5. **Discord (optional):** copy `config.example.php` to `config.php` on the server, fill it in, and
   add `https://harpg.zooporo.com/account/discord/callback` as a redirect in the Discord app.
6. **HTTPS:** turn on the free Let's Encrypt certificate for the domain in the panel.

### Updating the site with `git push`

Instead of uploading by hand, you can push to a bare repository on the server; a hook copies the
files into the domain's folder and runs `bin/init-db.php`. `data/`, `uploads/` and `config.php`
aren't tracked, so a push never touches the database, uploaded images or your settings.

1. **SSH key** (once, on your computer, so pushes don't ask for a password):
   ```
   ssh-keygen -t ed25519
   type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh USER@HOST "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
   ```
   (The second line is PowerShell; on macOS/Linux use `ssh-copy-id USER@HOST`.)
2. **Repository and hook** (once, on the server over SSH):
   ```
   mkdir -p ~/repos/harpg.git && cd ~/repos/harpg.git && git init --bare
   cat > hooks/post-receive <<'HOOK'
   #!/bin/sh
   TARGET="$HOME/harpg.zooporo.com"
   BRANCH="php-site"
   while read old new ref; do
     if [ "$ref" = "refs/heads/$BRANCH" ]; then
       mkdir -p "$TARGET"
       git --work-tree="$TARGET" --git-dir="$HOME/repos/harpg.git" checkout -f "$BRANCH"
       cd "$TARGET" && /usr/local/php84/bin/php bin/init-db.php
     fi
   done
   HOOK
   chmod +x hooks/post-receive
   ```
   Change `TARGET` if the domain's folder is named differently (`ls ~` lists them).
3. **Remote** (once, on your computer):
   ```
   git remote add dreamhost USER@HOST:repos/harpg.git
   ```
4. **Deploy** whenever you want the live site updated:
   ```
   git push dreamhost php-site
   ```
   The push output includes what `init-db.php` reports.

`USER` is the domain's SSH user and `HOST` the domain (or the server name shown in the panel). Only
committed work is deployed. The live database starts empty: create your admin account (step 4
above), or upload `data/zooporo.sqlite` and `uploads/horses/` once by SFTP to copy your local
content over.

Back up `data/zooporo.sqlite` and `uploads/horses/` together; between them they hold everything users added.
