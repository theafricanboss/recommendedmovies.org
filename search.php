<?php
require './inc/functions.php';

// A TMDB id is a number; anything else would end up inside the TMDB address.
$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
// The title goes to TMDB as typed: HTML-escaping it here turned "Fast & Furious"
// into "Fast &amp; Furious" and found nothing. Every place it is printed
// escapes it (echo_error, header search box), so it is left raw.
$name = isset($_GET['n']) && is_string($_GET['n']) ? mb_substr(trim($_GET['n']), 0, 120) : null;
$type = isset($_GET['t']) ? secure_input($_GET['t']) : null;

if (($type !== 'movie' && $type !== 'tv') || (!$id && ($name === null || $name === ''))) {
    echo_error("Add a title to search for, and pick whether it's a movie or a TV show.", 400);
}

function title_not_found($type, $label) {
    echo_error("We couldn't find a" . ($type === 'tv' ? ' show' : ' movie') . " matching \"" . $label . "\".", 404);
}

/**
 * Browsers keep the page 5 minutes (so a deploy shows up quickly); a CDN and
 * LiteSpeed (see .htaccess) keep it for PAGE_CDN_TTL. Either way repeat visits
 * and repeat crawls never reach PHP at all.
 */
function page_cache_headers($expires) {
    // Never longer than our own copy is good for: one kept for a few minutes
    // during a TMDB outage must not sit in a CDN for hours.
    $ttl = max(0, min(PAGE_CDN_TTL, $expires - time()));
    header('Cache-Control: public, max-age=' . min(300, $ttl) . ', s-maxage=' . $ttl);
    header('X-LiteSpeed-Cache-Control: public,max-age=' . $ttl);
}

/** Send a stored page. $state is HIT, or STALE for an expired copy. */
function serve_stored_page($page, $state) {
    if ($state === 'HIT') {
        page_cache_headers($page['expires']);
    } else {
        // Short, so the rebuilt page replaces it soon.
        header('Cache-Control: public, max-age=60');
        header('X-LiteSpeed-Cache-Control: public,max-age=300');
    }
    header('X-Page-Cache: ' . $state);
    echo $page['html'];
    exit;
}

/** No room or no data to build the page now: an old copy, else "try again". */
function serve_fallback($page) {
    if (isset($page['html'])) serve_stored_page($page, 'STALE');
    header('Retry-After: 120');
    echo_error("We can't build this list right now. Please try again in a minute or two.", 503, "We're a little busy", 'Try again shortly');
}

/**
 * Pages looked up by id live at one clean URL: /movie/27205-inception. Old
 * /search.php?t=…&id=… links and mistyped slugs get a permanent redirect.
 */
function redirect_to_clean_url($expected_path) {
    $request_path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
    if ($request_path === $expected_path) return;
    // Carry over anything else in the query (utm_*, gclid, fbclid…)
    // so campaign attribution in GA4 survives the redirect.
    $extra = $_GET;
    unset($extra['t'], $extra['id']);
    $query = $extra ? '?' . http_build_query($extra) : '';
    header('Location: ' . $expected_path . $query, true, 301);
    exit;
}

// Typed searches (?n=…) are not redirected, so GA4 site search keeps seeing them.
$wants_clean_url = $id && !$name;
$label = $name ?: $id;

// --- 1. A stored copy, before any TMDB work. There is one file per title,
// however it was reached: a typed title is first turned into an id, and that
// answer is remembered too. ------------------------------------------------
$name_key = "name:$type:" . mb_strtolower((string) $name);
if (!$id) {
    $known = page_cache_get($name_key);
    if (page_cache_fresh($known)) {
        if (!empty($known['missing'])) title_not_found($type, $label);
        $id = (int) ($known['id'] ?? 0);
    }
}
$page = $id ? page_cache_get("page:$type:$id") : null;
if ($wants_clean_url && isset($page['path'])) redirect_to_clean_url($page['path']);
if (page_cache_fresh($page)) {
    if (!empty($page['missing'])) title_not_found($type, $label);
    serve_stored_page($page, 'HIT');
}

// --- 2. Build it, if there is room. ---------------------------------------
$slot = acquire_build_slot();
if (!$slot) serve_fallback($page);

if (!$id) {
    $id = find_title_id($type, $name);
    if (!$id) {
        if (tmdb_had_failure()) serve_fallback(null);
        page_cache_set($name_key, ['missing' => true], PAGE_CACHE_MISSING_TTL);
        title_not_found($type, $label);
    }
    page_cache_set($name_key, ['id' => $id], PAGE_CACHE_TTL);
}

$page_key = "page:$type:$id";
$title_lock = acquire_title_lock($type, $id);
// Looked up again: the id may only just be known, or another visitor may have
// finished this page a moment ago.
$page = page_cache_get($page_key);
if (page_cache_fresh($page) && isset($page['html'])) {
    if ($wants_clean_url) redirect_to_clean_url($page['path']);
    serve_stored_page($page, 'HIT');
}
if (!$title_lock) serve_fallback($page);

$subject = tmdb_title_bundle($type, $id);
if (!$subject && !tmdb_had_failure()) {
    page_cache_set($page_key, ['missing' => true], PAGE_CACHE_MISSING_TTL);
    title_not_found($type, $label);
}
if ($subject && $wants_clean_url) redirect_to_clean_url(title_path($type, $id, tmdb_title($subject)));
$results = $subject ? get_recommendations_page($type, $subject, 'US') : null;

$complete = !tmdb_had_failure();
if (!$complete && isset($page['html'])) {
    // A full older page beats a partial new one. Keep it for a few minutes
    // more, so a TMDB outage does not mean a rebuild attempt on every visit.
    page_cache_set($page_key, ['html' => $page['html'], 'path' => $page['path']], PAGE_CACHE_RETRY);
    serve_stored_page($page, 'STALE');
}
if (!is_array($results)) serve_fallback(null);

if ($complete) {
    page_cache_headers(time() + PAGE_CACHE_TTL);
} else {
    header('Cache-Control: no-store');
    header('X-LiteSpeed-Cache-Control: no-cache');
}
header('X-Page-Cache: MISS');
ob_start();

require './inc/listing.php';

$is_tv = $type === 'tv';
$noun = $is_tv ? 'Shows' : 'Movies';
$genre_map = $results['genre_map'];

$shelves = [
    ['id' => 'recommended', 'title' => "Recommended based on theme", 'plain' => 'Top Recommended', 'items' => $results['thematic'], 'hint' => 'Films and shows about the same thing, whichever medium they are in', 'collapse' => 0, 'feature' => true],
    ['id' => 'cast-genre', 'title' => "Same cast & genre", 'plain' => "Same cast & genre", 'items' => $results['similar_cast_genre'], 'hint' => 'Shares actors and at least one genre with this title', 'collapse' => 18, 'feature' => false],
    ['id' => 'closest', 'title' => "Closely Ranked", 'plain' => 'Closely ranked', 'items' => $results['best_matches'], 'hint' => 'Ranked across franchise, crew, cast, themes, genre, era and audience scores', 'collapse' => 0, 'feature' => true],
    ['id' => 'related', 'title' => "Other related from this cast", 'plain' => 'Other related', 'items' => $results['related'], 'hint' => 'Everything the leads have appeared in', 'collapse' => 24, 'feature' => false],
    // ['id' => 'similar', 'title' => "Similar $noun", 'plain' => "Similar $noun", 'items' => $results['similar'], 'hint' => "TMDB's closest matches", 'collapse' => 0, 'feature' => false],
];
$shelves = array_values(array_filter($shelves, fn($s) => !empty($s['items'])));
$total = array_sum(array_map(fn($s) => count($s['items']), $shelves));

$page_title = $results['name'] . ' — recommendations | Recommended Movies and TV shows';
$page_description = 'Movies and TV shows like ' . $results['name'] . '. ' . mb_substr($results['description'], 0, 150);
$page_image = $results['backdrop'];
$header_query = $results['name'];
$header_type = $type;
// One URL per title, whether it was reached by a typed search or a link,
// so search engines merge the variants instead of crawling each one.
$page_canonical = title_url($type, $results['id'], $results['name']);
$page_image_alt = $results['name'] . ($results['year'] ? ' (' . $results['year'] . ')' : '');

// Structured data: the page is a list of recommendations about one title.
$schema_type = fn($t) => $t === 'tv' ? 'TVSeries' : 'Movie';
$subject_schema = array_filter([
    '@type' => $schema_type($type),
    'name' => $results['name'],
    'description' => $results['description'] ?: null,
    'image' => $results['poster']['src'] ?: null,
    'datePublished' => $results['year'] ?: null,
    'genre' => $results['genre_names'] ?: null,
    'director' => ($type === 'movie' && $results['director']) ? ['@type' => 'Person', 'name' => $results['director']] : null,
    'sameAs' => ($results['imdb'] && $results['imdb'] !== '#') ? $results['imdb'] : null,
]);
$list_items = [];
$seen = [];
foreach ($shelves as $shelf) {
    foreach ($shelf['items'] as $item) {
        $item_type = $item['media_type'] ?? $type;
        $key = $item_type . ':' . ($item['id'] ?? '');
        if (empty($item['id']) || isset($seen[$key])) continue;
        $seen[$key] = true;
        $art = tmdb_poster($item);
        $list_items[] = [
            '@type' => 'ListItem',
            'position' => count($list_items) + 1,
            'item' => array_filter([
                '@type' => $schema_type($item_type),
                'name' => tmdb_title($item),
                'url' => title_url($item_type, $item['id'], tmdb_title($item)),
                'image' => $art['src'] ?: null,
                'datePublished' => tmdb_year($item) ?: null,
            ]),
        ];
        if (count($list_items) >= 20) break 2;
    }
}
$page_jsonld = [[
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'name' => $page_title,
    'description' => $page_description,
    'url' => $page_canonical,
    'isPartOf' => ['@type' => 'WebSite', 'name' => 'Recommended Movies and TV shows', 'url' => SITE_URL . '/'],
    'about' => $subject_schema,
    'mainEntity' => [
        '@type' => 'ItemList',
        'name' => ($is_tv ? 'Shows' : 'Movies') . ' like ' . $results['name'],
        'numberOfItems' => count($list_items),
        'itemListElement' => $list_items,
    ],
]];
include './inc/header.php';
?>

    <section class="hero">
        <?php if ($results['backdrop']) : ?>
        <div class="hero__backdrop" aria-hidden="true">
            <img src="<?php echo htmlspecialchars($results['backdrop']); ?>" alt="" width="1280" height="720" fetchpriority="high" decoding="async">
        </div>
        <?php endif; ?>

        <div class="shell hero__inner">
            <div class="hero__poster">
                <?php if ($results['poster']['src']) : ?>
                <img src="<?php echo htmlspecialchars($results['poster']['src']); ?>"
                     alt="<?php echo htmlspecialchars($results['name']); ?> poster"
                     width="342" height="513" fetchpriority="high" decoding="async">
                <?php endif; ?>
            </div>

            <div class="hero__head">
                <span class="hero__eyebrow">Recommendations based on</span>
                <h1 class="hero__title"><?php echo htmlspecialchars($results['name']); ?></h1>

                <div class="hero__meta">
                    <?php if ($results['rating']) : ?>
                    <span class="rating">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1L12 2Z"/></svg>
                        <?php echo htmlspecialchars($results['rating']); ?>
                    </span>
                    <?php endif; ?>
                    <?php if ($results['year']) : ?><span class="chip"><?php echo htmlspecialchars($results['year']); ?></span><?php endif; ?>
                    <span class="chip"><?php echo $is_tv ? 'TV Show' : 'Movie'; ?></span>
                    <?php foreach ($results['genre_names'] as $genre) : ?>
                    <span class="chip"><?php echo htmlspecialchars($genre); ?></span>
                    <?php endforeach; ?>
                </div>

                <button class="btn btn--share" type="button" data-share
                        data-share-url="<?php echo htmlspecialchars($page_canonical); ?>"
                        data-share-title="<?php echo htmlspecialchars(($is_tv ? 'Shows' : 'Movies') . ' like ' . $results['name']); ?>"
                        data-share-text="<?php echo htmlspecialchars('If you liked ' . $results['name'] . ', here is what to watch next:'); ?>"
                        data-share-type="<?php echo htmlspecialchars($type); ?>"
                        data-share-id="<?php echo (int) $results['id']; ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                    <span data-share-label>Share<span class="btn--share__more"> recommendations</span></span>
                </button>
            </div>

            <div class="hero__body">
                <?php if ($results['description']) : ?>
                <p class="hero__overview"><?php echo htmlspecialchars($results['description']); ?></p>
                <?php endif; ?>

                <div class="hero__actions">
                    <?php if ($results['watch_url']) : ?>
                    <a class="btn btn--accent" href="<?php echo htmlspecialchars($results['watch_url']); ?>" target="_blank" rel="noopener noreferrer">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                        Where to watch
                    </a>
                    <?php endif; ?>
                    <?php if ($results['imdb'] !== '#' && $results['imdb'] !== '') : ?>
                    <a class="btn" href="<?php echo htmlspecialchars($results['imdb']); ?>" target="_blank" rel="noopener noreferrer">View on IMDb</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if ($shelves) : ?>
    <nav class="subnav" aria-label="Jump to a section">
        <div class="shell subnav__inner">
            <div class="subnav__links">
                <?php foreach ($shelves as $shelf) : ?>
                <a class="subnav__link" href="#<?php echo htmlspecialchars($shelf['id']); ?>">
                    <?php echo htmlspecialchars($shelf['plain']); ?> <b><?php echo count($shelf['items']); ?></b>
                </a>
                <?php endforeach; ?>
            </div>
            <div class="filter">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
                <label class="sr-only" for="filter">Filter these <?php echo $total; ?> listings</label>
                <input id="filter" type="search" placeholder="Filter <?php echo $total; ?> listings&hellip;" data-filter autocomplete="off">
            </div>
        </div>
    </nav>

    <?php foreach ($shelves as $shelf) {
        shelf($shelf['id'], $shelf['title'], $shelf['items'], $type, $genre_map, $shelf['hint'], $shelf['collapse'], $shelf['feature']);
    } ?>
    <?php else : ?>
    <section class="shell shelf">
        <p class="no-results">No recommendations came back for this title. Try another search.</p>
    </section>
    <?php endif; ?>

<?php include './inc/footer.php'; ?>
<?php
$page_html = ob_get_clean();
// An incomplete page is kept only briefly: long enough to stop every visit
// from repeating the work while TMDB is struggling.
page_cache_set($page_key, [
    'html' => $page_html,
    'path' => title_path($type, $results['id'], $results['name']),
], $complete ? PAGE_CACHE_TTL : PAGE_CACHE_RETRY);
// Free the slot before sending, so a slow visitor does not hold it.
release_lock($title_lock);
release_lock($slot);
echo $page_html;
