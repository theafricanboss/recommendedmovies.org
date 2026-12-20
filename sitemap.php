<?php
/**
 * XML sitemap, served at /sitemap.xml (see .htaccess).
 *
 * The results pages are generated on demand, so there is no fixed list of
 * them. This builds one from what is worth being found for: TMDB's trending,
 * popular and top rated movies and shows, linked by their canonical
 * /movie/{id}-{slug} or /tv/{id}-{slug} URL. Every source list is already cached by
 * tmdb_fetch_multi, so this page makes no network calls on most requests.
 */
require './inc/functions.php';

define('SITEMAP_PAGES_PER_LIST', 5); // TMDB returns 20 titles per page

$lists = [
    'movie' => ['/trending/movie/week', '/movie/popular', '/movie/top_rated', '/movie/now_playing'],
    'tv' => ['/trending/tv/week', '/tv/popular', '/tv/top_rated', '/tv/on_the_air'],
];

$endpoints = [];
foreach ($lists as $type => $paths) {
    foreach ($paths as $path) {
        for ($page = 1; $page <= SITEMAP_PAGES_PER_LIST; $page++) {
            $endpoints[$type . '|' . $path . '|' . $page] = $path . '?page=' . $page;
        }
    }
}

// Trending moves daily; the rest change slowly.
$data = tmdb_fetch_multi($endpoints, 21600);

$urls = [];
foreach ($data as $key => $response) {
    $type = strtok($key, '|');
    foreach ($response['results'] ?? [] as $item) {
        if (empty($item['id'])) continue;
        $urls[$type . ':' . (int) $item['id']] = title_url($type, $item['id'], tmdb_title($item));
    }
}

// If TMDB was unreachable there are no titles: answer "try later" rather
// than hand search engines (and the CDN) a sitemap with the titles missing.
if (!$urls) {
    http_response_code(503);
    header('Retry-After: 3600');
    header('Cache-Control: no-store');
    header('X-LiteSpeed-Cache-Control: no-cache');
    exit;
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600, s-maxage=21600');
header('X-LiteSpeed-Cache-Control: public,max-age=21600');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc><?php echo htmlspecialchars(SITE_URL . '/', ENT_XML1); ?></loc>
    <lastmod><?php echo date('Y-m-d'); ?></lastmod>
  </url>
  <url>
    <loc><?php echo htmlspecialchars(SITE_URL . '/about.php', ENT_XML1); ?></loc>
  </url>
  <url>
    <loc><?php echo htmlspecialchars(SITE_URL . '/privacy.php', ENT_XML1); ?></loc>
  </url>
<?php foreach ($urls as $url) : ?>
  <url>
    <loc><?php echo htmlspecialchars($url, ENT_XML1); ?></loc>
  </url>
<?php endforeach; ?>
</urlset>
