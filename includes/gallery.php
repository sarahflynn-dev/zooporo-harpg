<?php
// Gallery pieces (artworks table): a title plus an image and/or literature.
// The image is either uploaded (with a cropped 600x840 thumbnail, like horses) or an external link.
// Literature comes from the rich text editor (static/js/rich-editor.js) and is cleaned by
// sanitize_literature() before it is stored, so it is safe to print as HTML.

const IMAGE_URL_MAX = 1000;

// Tags the editor may produce => the tag that is kept. Anything else is unwrapped (its text kept),
// except LITERATURE_DROP tags, which are removed along with everything inside them.
const LITERATURE_TAGS = [
    'p' => 'p', 'div' => 'p', 'br' => 'br', 'hr' => 'hr',
    'h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h4', 'h6' => 'h4',
    'strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u',
    's' => 's', 'strike' => 's', 'del' => 's',
    'blockquote' => 'blockquote', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li', 'a' => 'a',
];
const LITERATURE_DROP = ['script', 'style', 'template', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript',
    'head', 'title', 'textarea', 'select', 'button', 'input', 'form', 'img', 'video', 'audio', 'canvas'];
const LITERATURE_BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'li', 'hr'];

/**
 * Turns posted editor HTML into a safe subset: the tags above, no attributes except a checked
 * href on links. Plain text (no tags, e.g. typed without JavaScript) becomes paragraphs.
 * Returns null when nothing readable is left.
 */
function sanitize_literature(string $html): ?string
{
    $html = trim($html);
    if ($html === '') return null;
    // Plain text (typed without JavaScript, or with a stray "<") becomes paragraphs.
    if (!preg_match('#</?(p|div|br|hr|h[1-6]|strong|b|em|i|u|s|strike|del|blockquote|ul|ol|li|a|span)\b#i', $html)) {
        $paragraphs = preg_split('/\R{2,}/', str_replace("\r", '', $html));
        $html = implode('', array_map(fn($p) => '<p>' . nl2br(e(trim($p)), false) . '</p>', $paragraphs));
        return $html === '<p></p>' ? null : $html;
    }

    $doc = Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
    $out = literature_children($doc->body);
    // Drop empty paragraphs and leading/trailing line breaks left by the editor.
    $out = preg_replace(['#(<br>)+</(p|h2|h3|h4|li|blockquote)>#', '#<p>\s*</p>#', '#^(<br>)+|(<br>)+$#'], ['</$2>', '', ''], $out);
    $text = trim(html_entity_decode(strip_tags($out), ENT_QUOTES | ENT_HTML5));
    return ($text === '' && !str_contains($out, '<hr>')) ? null : $out;
}

function literature_children(Dom\Node $parent): string
{
    $out = '';
    foreach ($parent->childNodes as $node) {
        if ($node instanceof Dom\Text) {
            $out .= htmlspecialchars($node->data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif ($node instanceof Dom\Element) {
            $out .= literature_element($node);
        }
        // Comments and anything else are dropped.
    }
    return $out;
}

function literature_element(Dom\Element $el): string
{
    $tag = strtolower($el->localName);
    if (in_array($tag, LITERATURE_DROP, true)) return '';
    $keep = LITERATURE_TAGS[$tag] ?? null;

    // A div that wraps other blocks is just a container; one that holds text is a paragraph.
    if ($tag === 'div') {
        foreach ($el->childNodes as $child) {
            if ($child instanceof Dom\Element && in_array(strtolower($child->localName), LITERATURE_BLOCKS, true)) {
                $keep = null;
                break;
            }
        }
    }
    if ($keep === 'br' || $keep === 'hr') return "<$keep>";

    $inner = literature_children($el);
    if ($keep === 'a') {
        $href = trim((string) $el->getAttribute('href'));
        if (!preg_match('#^(https?://|mailto:)#i', $href)) return $inner;
        return '<a href="' . e($href) . '" target="_blank" rel="noopener noreferrer nofollow">' . $inner . '</a>';
    }
    return $keep === null ? $inner : "<$keep>$inner</$keep>";
}

/** Checks a typed image link. Returns [url or null, error or null]. */
function parse_image_url(string $url): array
{
    $url = trim($url);
    if ($url === '') return [null, 'Paste the image link, or switch to uploading a file.'];
    if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    $host = parse_url($url, PHP_URL_HOST);
    if (strlen($url) > IMAGE_URL_MAX || !filter_var($url, FILTER_VALIDATE_URL) || !$host
        || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        return [null, 'The image link must be a web address (http:// or https://).'];
    }
    return [$url, null];
}

/** The picture shown on cards: the cropped thumbnail, else the linked image, else null (text only). */
function artwork_card_image(array $a): ?string
{
    return $a['image'] ? character_thumb_url($a) : ($a['image_url'] ?: null);
}

/** Card subtitle: what the piece contains. */
function artwork_kind(array $a): string
{
    $hasImage = $a['image'] || $a['image_url'];
    return match (true) {
        $hasImage && $a['literature'] => 'Art & literature',
        (bool) $a['literature'] => 'Literature',
        default => 'Artwork',
    };
}

/** One gallery card. $class sets the grid column; $showcase uses the dark home-page style. */
function artwork_card(array $a, string $class = 'col-6 col-md-4 col-lg-3', bool $showcase = false, ?string $subtitle = null): void
{
    $img = artwork_card_image($a);
    $external = !$a['image'] && $img;
    ?>
	<div class="<?= $class ?>">
		<a class="<?= $showcase ? 'showcase-card' : 'character-card' ?> artwork-card" href="/gallery/<?= (int) $a['id'] ?>">
			<div class="arch">
				<?php if ($img): ?>
					<img src="<?= e($img) ?>" alt="<?= e($a['title']) ?>" loading="lazy"<?= $external ? ' referrerpolicy="no-referrer"' : '' ?> />
				<?php else: ?>
					<div class="arch-text"><span class="arch-mark" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></span><span><?= e($a['title']) ?></span></div>
				<?php endif ?>
			</div>
			<<?= $showcase ? 'h3' : 'h2' ?>><?= e($a['title']) ?></<?= $showcase ? 'h3' : 'h2' ?>>
			<span class="<?= $showcase ? 'link-arrow ' : '' ?>caps"><?= e($subtitle ?? artwork_kind($a)) ?></span>
		</a>
	</div>
	<?php
}

// ---------- Featured characters ----------
// A piece can feature any number of horses, handlers and pets (anyone's), each drawn as one of FRAMINGS.

const FRAMINGS = ['fullbody' => 'Fullbody', 'halfbody' => 'Halfbody', 'bust' => 'Bust'];
const SUBJECT_TYPES = [
    'horses' => ['table' => 'characters', 'title' => 'Horses', 'one' => 'horse'],
    'handlers' => ['table' => 'handlers', 'title' => 'Handlers', 'one' => 'handler'],
    'pets' => ['table' => 'pets', 'title' => 'Pets', 'one' => 'pet'],
];
const SUBJECTS_MAX = 50; // per type

/** Every horse, handler and pet for the dropdowns: [type => [id => label]]. Horses show their Horse ID. */
function subject_options(): array
{
    $options = [];
    foreach (SUBJECT_TYPES as $type => $def) {
        $extra = $type === 'horses' ? ', horse_id' : ', NULL AS horse_id';
        $options[$type] = [];
        foreach (db()->query("SELECT id, name$extra FROM {$def['table']} ORDER BY name COLLATE NOCASE, id") as $row) {
            $options[$type][(int) $row['id']] = $row['name'] . ($row['horse_id'] ? " ({$row['horse_id']})" : '');
        }
    }
    return $options;
}

/**
 * Reads posted subjects[type][n][id|framing] rows. Blank rows are skipped and repeats dropped.
 * Returns [[type => [['id' => int, 'framing' => string], ...]], errors].
 */
function parse_subject_rows(mixed $posted, array $options): array
{
    $subjects = array_fill_keys(array_keys(SUBJECT_TYPES), []);
    $errors = [];
    foreach (SUBJECT_TYPES as $type => $def) {
        $rows = is_array($posted[$type] ?? null) ? $posted[$type] : [];
        $seen = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!$id) continue;
            $framing = (string) ($row['framing'] ?? '');
            if (!isset($options[$type][$id])) {
                $errors[] = 'One of the chosen ' . strtolower($def['title']) . ' no longer exists. Choose again.';
                continue;
            }
            if (!isset(FRAMINGS[$framing])) $framing = 'fullbody';
            if (isset($seen["$id/$framing"])) continue;
            $seen["$id/$framing"] = true;
            $subjects[$type][] = ['id' => $id, 'framing' => $framing];
        }
        if (count($subjects[$type]) > SUBJECTS_MAX) {
            $errors[] = 'A piece can feature at most ' . SUBJECTS_MAX . ' ' . strtolower($def['title']) . '.';
        }
    }
    return [$subjects, array_values(array_unique($errors))];
}

/** The stored subjects of a piece, in the shape parse_subject_rows returns. */
function load_subjects(int $artworkId): array
{
    $subjects = array_fill_keys(array_keys(SUBJECT_TYPES), []);
    $stmt = db()->prepare('SELECT subject_type, subject_id, framing FROM artwork_subjects WHERE artwork_id = ? ORDER BY position');
    $stmt->execute([$artworkId]);
    foreach ($stmt as $row) {
        if (isset($subjects[$row['subject_type']])) {
            $subjects[$row['subject_type']][] = ['id' => (int) $row['subject_id'], 'framing' => $row['framing']];
        }
    }
    return $subjects;
}

function save_subjects(int $artworkId, array $subjects): void
{
    db()->prepare('DELETE FROM artwork_subjects WHERE artwork_id = ?')->execute([$artworkId]);
    $insert = db()->prepare('INSERT INTO artwork_subjects (artwork_id, subject_type, subject_id, framing, position) VALUES (?, ?, ?, ?, ?)');
    $position = 0;
    foreach ($subjects as $type => $rows) {
        foreach ($rows as $row) {
            $insert->execute([$artworkId, $type, $row['id'], $row['framing'], $position++]);
        }
    }
}

/** For the piece page: [type => [['id', 'name', 'framing'], ...]] of characters that still exist. */
function featured_subjects(int $artworkId): array
{
    $featured = [];
    foreach (SUBJECT_TYPES as $type => $def) {
        $stmt = db()->prepare("SELECT x.id, x.name, s.framing FROM artwork_subjects s JOIN {$def['table']} x ON x.id = s.subject_id
            WHERE s.artwork_id = ? AND s.subject_type = ? ORDER BY s.position");
        $stmt->execute([$artworkId, $type]);
        if ($rows = $stmt->fetchAll()) $featured[$type] = $rows;
    }
    return $featured;
}

/** Called when a horse, handler or pet is deleted. */
function forget_subject(string $type, int $id): void
{
    db()->prepare('DELETE FROM artwork_subjects WHERE subject_type = ? AND subject_id = ?')->execute([$type, $id]);
}

/** Gallery pieces featuring one horse, handler or pet, newest first, with how it's drawn in each. */
function works_for(string $type, int $id): array
{
    $stmt = db()->prepare("SELECT a.id, a.title, a.image, a.thumb, a.image_url, a.literature IS NOT NULL AS literature,
            GROUP_CONCAT(DISTINCT s.framing) AS framings
        FROM artwork_subjects s JOIN artworks a ON a.id = s.artwork_id
        WHERE s.subject_type = ? AND s.subject_id = ?
        GROUP BY a.id ORDER BY a.created_at DESC, a.id DESC");
    $stmt->execute([$type, $id]);
    return $stmt->fetchAll();
}

/** The "Works" section of a horse / handler / pet page. Prints nothing when there are none. */
function render_works(string $type, int $id): void
{
    $works = works_for($type, $id);
    if (!$works) return;
    ?>
	<div class="works mt-5">
		<h2 class="caps mb-4">Works (<?= count($works) ?>)</h2>
		<div class="row g-4">
			<?php foreach ($works as $w) {
				// Subtitle: how this character is drawn, then what the piece is.
				$framings = array_map(fn($f) => FRAMINGS[$f] ?? $f, array_intersect(array_keys(FRAMINGS), explode(',', (string) $w['framings'])));
				artwork_card($w, subtitle: implode(' • ', [...$framings, artwork_kind($w)]));
			} ?>
		</div>
	</div>
	<?php
}
