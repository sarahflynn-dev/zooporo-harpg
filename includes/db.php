<?php
// SQLite database stored in data/zooporo.sqlite (created on first use).

const DB_PATH = __DIR__ . '/../data/zooporo.sqlite';

require_once __DIR__ . '/breeds.php'; // migration 17 seeds the breeds and menus from it

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        db_migrate($pdo);
    }
    return $pdo;
}

// Each entry runs once, in order; PRAGMA user_version tracks how many have run.
// To change the schema later, append a new entry — never edit an old one.
function db_migrate(PDO $pdo): void
{
    $migrations = [
        <<<SQL
        CREATE TABLE users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE characters (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name        TEXT NOT NULL,
            breed       TEXT NOT NULL,
            sex         TEXT,
            age         TEXT,
            coat        TEXT,
            personality TEXT,
            story       TEXT,
            image       TEXT,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX characters_breed ON characters(breed);
        CREATE INDEX characters_user ON characters(user_id);
        SQL,

        // 2: registration fields and account connections.
        // Columns stay nullable so accounts made with bin/user.php still work.
        <<<SQL
        ALTER TABLE users ADD COLUMN email TEXT;
        ALTER TABLE users ADD COLUMN birthday TEXT;
        ALTER TABLE users ADD COLUMN discord_id TEXT;
        ALTER TABLE users ADD COLUMN discord_username TEXT;
        ALTER TABLE users ADD COLUMN toyhouse_username TEXT;
        CREATE UNIQUE INDEX users_email ON users(email COLLATE NOCASE);
        CREATE UNIQUE INDEX users_discord ON users(discord_id);
        SQL,

        // 3: approval and admin flags. Only approved accounts can add or edit horses;
        // accounts that already exist are treated as approved.
        <<<SQL
        ALTER TABLE users ADD COLUMN approved_at TEXT;
        ALTER TABLE users ADD COLUMN is_admin INTEGER NOT NULL DEFAULT 0;
        UPDATE users SET approved_at = CURRENT_TIMESTAMP;
        SQL,

        // 4: single-use invite codes; registering needs one.
        <<<SQL
        CREATE TABLE invites (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            code       TEXT NOT NULL UNIQUE,
            note       TEXT,
            created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at TEXT,
            used_by    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            used_at    TEXT
        );
        SQL,

        // 5: cropped 600x840 thumbnails. thumb is the generated file (replaced on every save);
        // thumb_source is an optional custom upload to crop instead of the main image;
        // thumb_crop is the last crop box (JSON, source pixels) so re-cropping starts from it.
        <<<SQL
        ALTER TABLE characters ADD COLUMN thumb TEXT;
        ALTER TABLE characters ADD COLUMN thumb_source TEXT;
        ALTER TABLE characters ADD COLUMN thumb_crop TEXT;
        SQL,

        // 6: genotype, and any number of titled external links per horse.
        // (The "coat" column is shown as "Phenotype".)
        <<<SQL
        ALTER TABLE characters ADD COLUMN genotype TEXT;
        CREATE TABLE character_links (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            character_id INTEGER NOT NULL REFERENCES characters(id) ON DELETE CASCADE,
            position     INTEGER NOT NULL,
            title        TEXT NOT NULL,
            url          TEXT NOT NULL
        );
        CREATE INDEX character_links_character ON character_links(character_id, position);
        SQL,

        // 7: stables, handlers and pets (each with an image + thumbnail like horses).
        // Horses, handlers and pets can belong to a stable; deleting a stable leaves them unassigned.
        <<<SQL
        CREATE TABLE stables (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name         TEXT NOT NULL,
            description  TEXT,
            image        TEXT,
            thumb        TEXT,
            thumb_source TEXT,
            thumb_crop   TEXT,
            created_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE handlers (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            stable_id    INTEGER REFERENCES stables(id) ON DELETE SET NULL,
            name         TEXT NOT NULL,
            role         TEXT,
            bio          TEXT,
            image        TEXT,
            thumb        TEXT,
            thumb_source TEXT,
            thumb_crop   TEXT,
            created_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE pets (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            stable_id    INTEGER REFERENCES stables(id) ON DELETE SET NULL,
            name         TEXT NOT NULL,
            species      TEXT,
            bio          TEXT,
            image        TEXT,
            thumb        TEXT,
            thumb_source TEXT,
            thumb_crop   TEXT,
            created_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX stables_user ON stables(user_id);
        CREATE INDEX handlers_stable ON handlers(stable_id);
        CREATE INDEX pets_stable ON pets(stable_id);
        ALTER TABLE characters ADD COLUMN show_name TEXT;
        ALTER TABLE characters ADD COLUMN stable_id INTEGER REFERENCES stables(id) ON DELETE SET NULL;
        CREATE INDEX characters_stable ON characters(stable_id);
        SQL,

        // 8: admin-only audit log of who added, edited or deleted what. The username and record name
        // are copied in so entries still read correctly after the account or record is gone.
        // Records that already exist get an "added" entry from their created_at.
        <<<SQL
        CREATE TABLE audit_log (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id     INTEGER REFERENCES users(id) ON DELETE SET NULL,
            username    TEXT NOT NULL,
            action      TEXT NOT NULL,
            entity_type TEXT NOT NULL,
            entity_id   INTEGER NOT NULL,
            entity_name TEXT NOT NULL,
            created_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX audit_log_entity ON audit_log(entity_type, entity_id);
        INSERT INTO audit_log (user_id, username, action, entity_type, entity_id, entity_name, created_at)
            SELECT x.user_id, u.username, 'added', x.t, x.id, x.name, x.created_at FROM (
                SELECT 'horses' AS t, id, user_id, name, created_at FROM characters
                UNION ALL SELECT 'stables', id, user_id, name, created_at FROM stables
                UNION ALL SELECT 'handlers', id, user_id, name, created_at FROM handlers
                UNION ALL SELECT 'pets', id, user_id, name, created_at FROM pets
            ) x JOIN users u ON u.id = x.user_id
            ORDER BY x.created_at;
        SQL,

        // 9: gallery pieces. Each has a title plus an image (uploaded, with a cropped thumbnail like
        // horses, or an external image_url) and/or literature (sanitized HTML from the rich text editor).
        <<<SQL
        CREATE TABLE artworks (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            title        TEXT NOT NULL,
            image        TEXT,
            thumb        TEXT,
            thumb_source TEXT,
            thumb_crop   TEXT,
            image_url    TEXT,
            literature   TEXT,
            created_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX artworks_created ON artworks(created_at);
        SQL,

        // 10: an optional Horse ID typed by the owner (e.g. a registry number); unique when set.
        <<<SQL
        ALTER TABLE characters ADD COLUMN horse_id TEXT;
        CREATE UNIQUE INDEX characters_horse_id ON characters(horse_id COLLATE NOCASE) WHERE horse_id IS NOT NULL;
        SQL,

        // 11: the horses, handlers and pets a gallery piece features, each as fullbody, halfbody or bust.
        // subject_type is horses|handlers|pets; rows for deleted characters are removed by the delete pages
        // (and skipped by the joins that read them).
        <<<SQL
        CREATE TABLE artwork_subjects (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            artwork_id   INTEGER NOT NULL REFERENCES artworks(id) ON DELETE CASCADE,
            subject_type TEXT NOT NULL,
            subject_id   INTEGER NOT NULL,
            framing      TEXT NOT NULL,
            position     INTEGER NOT NULL
        );
        CREATE INDEX artwork_subjects_artwork ON artwork_subjects(artwork_id, position);
        CREATE INDEX artwork_subjects_subject ON artwork_subjects(subject_type, subject_id);
        SQL,

        // 12: titled external links on gallery pieces (like character_links on horses).
        <<<SQL
        CREATE TABLE artwork_links (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            artwork_id INTEGER NOT NULL REFERENCES artworks(id) ON DELETE CASCADE,
            position   INTEGER NOT NULL,
            title      TEXT NOT NULL,
            url        TEXT NOT NULL
        );
        CREATE INDEX artwork_links_artwork ON artwork_links(artwork_id, position);
        SQL,

        // 13: site-wide settings an admin can change (e.g. the banner above the navbar), as key/value pairs.
        <<<SQL
        CREATE TABLE settings (
            key        TEXT PRIMARY KEY,
            value      TEXT,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        SQL,

        // 14: a horse's base artwork (the unedited base/lineart it was made from), shown by a toggle on
        // its page. Kept on the horse, apart from the gallery.
        'ALTER TABLE characters ADD COLUMN base_image TEXT;',

        // 15: a horse's lineage (sire, dam and two more generations; see LINEAGE_SLOTS) and its foals,
        // each a name with an optional link. Shown in the Lineage and Foals tabs of the horse page.
        <<<SQL
        CREATE TABLE character_lineage (
            character_id INTEGER NOT NULL REFERENCES characters(id) ON DELETE CASCADE,
            slot         TEXT NOT NULL,
            name         TEXT NOT NULL,
            url          TEXT,
            PRIMARY KEY (character_id, slot)
        );
        CREATE TABLE character_foals (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            character_id INTEGER NOT NULL REFERENCES characters(id) ON DELETE CASCADE,
            position     INTEGER NOT NULL,
            name         TEXT NOT NULL,
            sex          TEXT,
            url          TEXT,
            phenotype    TEXT,
            genotype     TEXT
        );
        CREATE INDEX character_foals_character ON character_foals(character_id, position);
        SQL,

        // 16: a phenotype and genotype for each lineage entry, shown in a popover on the pedigree.
        <<<SQL
        ALTER TABLE character_lineage ADD COLUMN phenotype TEXT;
        ALTER TABLE character_lineage ADD COLUMN genotype TEXT;
        SQL,

        // 17: breeds and the navbar dropdowns, editable at /admin/breeds and /admin/menus. Filled
        // with the breeds and menus that used to be written in includes/breeds.php.
        <<<SQL
        CREATE TABLE breeds (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            slug     TEXT NOT NULL UNIQUE,
            name     TEXT NOT NULL,
            position INTEGER NOT NULL
        );
        CREATE TABLE nav_items (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            menu     TEXT NOT NULL,
            position INTEGER NOT NULL,
            kind     TEXT NOT NULL CHECK (kind IN ('link', 'breed', 'divider')),
            label    TEXT,
            url      TEXT,
            breed    TEXT
        );
        CREATE INDEX nav_items_menu ON nav_items(menu, position);
        SQL . "
" . breed_seed_sql($pdo),

        // 18: a horse's height (free text, e.g. "16.2 hh"), shown under Sex on its page.
        'ALTER TABLE characters ADD COLUMN height TEXT;',

        // 19: a horse's prestige bar (includes/prestige.php): the number, its scale, its name
        // ("XP", "Level"), whether the name goes before or after the number, and an optional rank.
        <<<SQL
        ALTER TABLE characters ADD COLUMN prestige INTEGER;
        ALTER TABLE characters ADD COLUMN prestige_min INTEGER;
        ALTER TABLE characters ADD COLUMN prestige_max INTEGER;
        ALTER TABLE characters ADD COLUMN prestige_label TEXT;
        ALTER TABLE characters ADD COLUMN prestige_position TEXT;
        ALTER TABLE characters ADD COLUMN prestige_rank TEXT;
        SQL,

        // 20: "Other": rich text under Personality for anything else about the horse.
        'ALTER TABLE characters ADD COLUMN other_info TEXT;',

        // 21: linked images (includes/image_fields.php). A picture can be a link to another site
        // instead of an upload: the link is stored, never the file. Only the thumbnail cut from it
        // is kept here. image_url for main images (artworks already have it), thumb_source_url for
        // custom thumbnail pictures, base_image_url for a horse's base art.
        <<<SQL
        ALTER TABLE characters ADD COLUMN image_url TEXT;
        ALTER TABLE characters ADD COLUMN thumb_source_url TEXT;
        ALTER TABLE characters ADD COLUMN base_image_url TEXT;
        ALTER TABLE stables ADD COLUMN image_url TEXT;
        ALTER TABLE stables ADD COLUMN thumb_source_url TEXT;
        ALTER TABLE handlers ADD COLUMN image_url TEXT;
        ALTER TABLE handlers ADD COLUMN thumb_source_url TEXT;
        ALTER TABLE pets ADD COLUMN image_url TEXT;
        ALTER TABLE pets ADD COLUMN thumb_source_url TEXT;
        ALTER TABLE artworks ADD COLUMN thumb_source_url TEXT;
        SQL,

        // 22: more about handlers (PROFILE_TYPES in includes/profiles.php): name parts, age, height,
        // specialty, and a relationship status with an optional partner (a name, and the partner's
        // handler id when they're a handler here). Bios and descriptions became rich text; older
        // plain text is turned into paragraphs when shown or edited.
        <<<SQL
        ALTER TABLE handlers ADD COLUMN first_name TEXT;
        ALTER TABLE handlers ADD COLUMN middle_name TEXT;
        ALTER TABLE handlers ADD COLUMN last_name TEXT;
        ALTER TABLE handlers ADD COLUMN age TEXT;
        ALTER TABLE handlers ADD COLUMN height TEXT;
        ALTER TABLE handlers ADD COLUMN specialty TEXT;
        ALTER TABLE handlers ADD COLUMN relationship_status TEXT;
        ALTER TABLE handlers ADD COLUMN partner_name TEXT;
        ALTER TABLE handlers ADD COLUMN partner_id INTEGER REFERENCES handlers(id) ON DELETE SET NULL;
        SQL,

        // 23: titled external links on handlers, like horses' (includes/links.php).
        <<<SQL
        CREATE TABLE handler_links (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            handler_id INTEGER NOT NULL REFERENCES handlers(id) ON DELETE CASCADE,
            position   INTEGER NOT NULL,
            title      TEXT NOT NULL,
            url        TEXT NOT NULL
        );
        CREATE INDEX handler_links_handler ON handler_links(handler_id, position);
        SQL,

        // 24: more about pets: age, size (PET_SIZES), owner (a handler) and titled external links.
        <<<SQL
        ALTER TABLE pets ADD COLUMN age TEXT;
        ALTER TABLE pets ADD COLUMN size TEXT;
        ALTER TABLE pets ADD COLUMN owner_id INTEGER REFERENCES handlers(id) ON DELETE SET NULL;
        CREATE TABLE pet_links (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            pet_id   INTEGER NOT NULL REFERENCES pets(id) ON DELETE CASCADE,
            position INTEGER NOT NULL,
            title    TEXT NOT NULL,
            url      TEXT NOT NULL
        );
        CREATE INDEX pet_links_pet ON pet_links(pet_id, position);
        SQL,

        // 25: more about stables: facility, specialty, location, and a banner across the top of the
        // page (uploaded, or linked like other pictures: includes/image_fields.php).
        <<<SQL
        ALTER TABLE stables ADD COLUMN facility TEXT;
        ALTER TABLE stables ADD COLUMN specialty TEXT;
        ALTER TABLE stables ADD COLUMN location TEXT;
        ALTER TABLE stables ADD COLUMN banner_image TEXT;
        ALTER TABLE stables ADD COLUMN banner_image_url TEXT;
        SQL,

        // 26: titled links on stables (like handlers and pets), and any number of extra images on
        // stables, handlers and pets (includes/profile_images.php), each uploaded (image) or linked
        // (image_url), with an optional caption.
        <<<SQL
        CREATE TABLE stable_links (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            stable_id INTEGER NOT NULL REFERENCES stables(id) ON DELETE CASCADE,
            position INTEGER NOT NULL,
            title    TEXT NOT NULL,
            url      TEXT NOT NULL
        );
        CREATE INDEX stable_links_stable ON stable_links(stable_id, position);
        CREATE TABLE stable_images (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            stable_id INTEGER NOT NULL REFERENCES stables(id) ON DELETE CASCADE,
            position  INTEGER NOT NULL,
            image     TEXT,
            image_url TEXT,
            caption   TEXT
        );
        CREATE INDEX stable_images_stable ON stable_images(stable_id, position);
        CREATE TABLE handler_images (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            handler_id INTEGER NOT NULL REFERENCES handlers(id) ON DELETE CASCADE,
            position   INTEGER NOT NULL,
            image      TEXT,
            image_url  TEXT,
            caption    TEXT
        );
        CREATE INDEX handler_images_handler ON handler_images(handler_id, position);
        CREATE TABLE pet_images (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            pet_id    INTEGER NOT NULL REFERENCES pets(id) ON DELETE CASCADE,
            position  INTEGER NOT NULL,
            image     TEXT,
            image_url TEXT,
            caption   TEXT
        );
        CREATE INDEX pet_images_pet ON pet_images(pet_id, position);
        SQL,

        // 27: an optional crop for a stable's banner (banner_crop(), includes/profiles.php).
        'ALTER TABLE stables ADD COLUMN banner_crop TEXT;',

        // 28: a handler's name is now built from its first, middle and last name (the form has no
        // Name field), so a handler saved before then gets its whole name as its first name.
        "UPDATE handlers SET first_name = name WHERE first_name IS NULL OR trim(first_name) = '';",

        // 29: a pet's sex (PET_SEXES), shown on its page and on stable member tiles.
        'ALTER TABLE pets ADD COLUMN sex TEXT;',

        // 30: abbreviations for breed names and pet species over SHORT_LABEL_MAX characters, shown
        // on stable member tiles. American Royal Performance Horse starts out as ARPH; any other long
        // breed is flagged at /admin/breeds until it gets one.
        "ALTER TABLE breeds ADD COLUMN abbreviation TEXT;
        ALTER TABLE pets ADD COLUMN species_abbr TEXT;
        UPDATE breeds SET abbreviation = 'ARPH' WHERE slug = 'arph' AND length(name) > 16;",
    ];

    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    foreach (array_slice($migrations, $version, preserve_keys: true) as $i => $sql) {
        $pdo->beginTransaction();
        $pdo->exec($sql);
        $pdo->exec('PRAGMA user_version = ' . ($i + 1));
        $pdo->commit();
    }
}
