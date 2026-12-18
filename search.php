<?php
require './inc/functions.php';

$id = isset($_GET['id']) ? secure_input($_GET['id']) : null;
// The title goes to TMDB as typed: HTML-escaping it here turned "Fast & Furious"
// into "Fast &amp; Furious" and found nothing. Every place it is printed
// escapes it (echo_error, header search box), so it is left raw.
$name = isset($_GET['n']) && is_string($_GET['n']) ? mb_substr(trim($_GET['n']), 0, 120) : null;
$type = isset($_GET['t']) ? secure_input($_GET['t']) : null;

if (!(($type && $id) || ($type && $name))) {
    echo_error("Add a title to search for, and pick whether it's a movie or a TV show.", 400);
}

// Pages looked up by id live at one clean URL: /movie/27205-inception. Old
// /search.php?t=…&id=… links and mistyped slugs get a permanent redirect.
// Typed searches (?n=…) are left alone so GA4 site search keeps seeing them.
if ($id && !$name && ($type === 'movie' || $type === 'tv')) {
    // Same endpoint and lifetime the recommendations engine uses, so this is
    // a cache read, not an extra TMDB call.
    $detail = tmdb_fetch(($type === 'tv' ? '/tv/' : '/movie/') . (int) $id, 86400);
    if ($detail) {
        $expected_path = title_path($type, $detail['id'] ?? $id, tmdb_title($detail));
        $request_path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        if ($request_path !== $expected_path) {
            // Carry over anything else in the query (utm_*, gclid, fbclid…)
            // so campaign attribution in GA4 survives the redirect.
            $extra = $_GET;
            unset($extra['t'], $extra['id']);
            $query = $extra ? '?' . http_build_query($extra) : '';
            header('Location: ' . $expected_path . $query, true, 301);
            exit;
        }
    }
}

// Browsers keep the page 5 minutes (so a deploy shows up quickly); a CDN
// keeps it for PAGE_CACHE_TTL. Either way repeat
// visits and repeat crawls never reach PHP at all.
header('Cache-Control: public, max-age=300, s-maxage=' . PAGE_CACHE_TTL);

// Serve a previously rendered copy when there is one. Keyed on the request
// (by id when given, else the lower-cased title) so it is checked before any
// TMDB work happens.
$page_cache_key = 'page:' . $type . ':' . ($id ? 'id:' . $id : 'n:' . mb_strtolower($name));
$page_cached = tmdb_cache_get($page_cache_key, PAGE_CACHE_TTL);
if ($page_cached !== null && isset($page_cached['html'])) {
    header('X-Page-Cache: HIT');
    echo $page_cached['html'];
    exit;
}
header('X-Page-Cache: MISS');

$results = get_recommendations_page($type, $id, $name, "US");

if (!is_array($results)) {
    echo_error("We couldn't find a" . ($type === 'tv' ? ' show' : ' movie') . " matching \"" . ($name ?: $id) . "\".", 404);
}

// Only successful pages reach this point, so only they get stored.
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
$page_html = ob_get_flush();
tmdb_cache_set($page_cache_key, ['html' => $page_html]);
