<?php
// Never show PHP warnings to visitors: they reveal server paths. Errors still
// go to the server's error log. Local development (php -S, or a localhost
// host name) keeps them on screen.
$is_local = PHP_SAPI === 'cli-server' || PHP_SAPI === 'cli'
    || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '');
if (!$is_local) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once __DIR__ . '/../vendor/autoload.php';
use Dotenv\Dotenv;
$dotenv = Dotenv::createImmutable(dirname(__DIR__, 2), '.env');
$dotenv->safeLoad();
define('TMDB_API_KEY', $_ENV['TMDB_API_KEY'] ?? '');
define('TMDB_URL', "https://api.themoviedb.org/3");
// TMDB's documented `secure_base_url` (see /configuration) — the only image
// host their API guarantees. media.themoviedb.org is not part of the public
// API; it 301-redirects to this exact host, so using it directly saves a round
// trip and matches https://developer.themoviedb.org/docs/image-basics.
define('TMDB_IMG', "https://image.tmdb.org/t/p");
// Directories of our own next to .env, not the system's shared /tmp.
// On CloudLinux/CageFS shared hosting, sys_get_temp_dir() resolves to a
// jailed, quota-limited /tmp, where a cache trips the account's inode quota.
// Living beside .env keeps these outside any such jail, outside the web root,
// and easy for the account owner to find and clear by hand.
define('STORAGE_DIR', dirname(__DIR__, 2) . '/storage');
define('TMDB_CACHE_DIR', STORAGE_DIR . '/tmdb-cache'); // shared lists only
define('TMDB_CACHE_MAX_FILES', 1000); // hard cap: bounds inode usage regardless of traffic
define('TMDB_CACHE_MAX_AGE', 777600); // 9 days: past every lifetime used in this file
define('TMDB_TIMEOUT', 10); // seconds allowed per TMDB request, queueing included
define('TMDB_CONNECT_TIMEOUT', 3); // seconds allowed to open a connection
define('TMDB_MAX_CONNECTIONS', 4); // per PHP process; requests share these
// Fixed origin for canonical URLs. Never build these from the Host header:
// pages are cached, so a spoofed Host would be stored and served to everyone.
define('SITE_URL', 'https://recommendedmovies.org');
// Rendered results pages: one gzipped file per title, the only thing a page
// leaves on disk. Storing the 40-odd TMDB responses behind each page is what
// exhausted the host's disk operations (IOPS) limit.
define('PAGE_CACHE_DIR', STORAGE_DIR . '/page-cache');
define('PAGE_CACHE_TTL', 604800); // 7 days until a page is rebuilt
define('PAGE_CACHE_RETRY', 600); // 10 minutes before retrying a page TMDB failed on
define('PAGE_CACHE_MISSING_TTL', 86400); // 1 day for "no such title"
define('PAGE_CACHE_MAX_FILES', 10000);
define('PAGE_CACHE_MAX_AGE', 2592000); // 30 days; expired copies are the fallback when busy
// Raise this after changing page markup, so stored pages are rebuilt.
define('PAGE_CACHE_VERSION', 1);
define('PAGE_CDN_TTL', 43200); // 12 hours a CDN or LiteSpeed may keep its own copy

// Uncached pages being built at once, across all visitors. The hosting plan's
// process limit is shared by every site on it; this keeps a crawler from
// using it up here.
define('MAX_PAGE_BUILDS', 6);
define('LOCK_DIR', STORAGE_DIR . '/locks');

/**
 * URL-safe slug from a title: "Spider-Man: No Way Home" -> "spider-man-no-way-home".
 * Accents are transliterated; titles with no Latin characters give ''.
 */
function title_slug($name) {
    $name = html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8');
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
    if ($ascii === false) $ascii = $name;
    // Some iconv builds write accents as separate marks (é -> 'e); drop them,
    // and apostrophes too, so "Amélie" and "Schindler's" stay one word.
    $slug = strtolower(str_replace(["'", '"', '`', '^', '~'], '', $ascii));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return substr($slug, 0, 80);
}

/**
 * Site path of a title's recommendations page: /movie/27205-inception.
 * The id is what the page is looked up by; the slug is for people and search
 * engines (see the rewrite in .htaccess).
 */
function title_path($type, $id, $name = '') {
    $type = $type === 'tv' ? 'tv' : 'movie';
    $slug = title_slug($name);
    return '/' . $type . '/' . (int) $id . ($slug !== '' ? '-' . $slug : '');
}

function title_url($type, $id, $name = '') {
    return SITE_URL . title_path($type, $id, $name);
}

if (empty(TMDB_API_KEY)) {
  echo_error("Unable to access data", 500);
}

/**
 * <head> markup every page shares, including the standalone error page:
 * icons, the self-hosted font, the stylesheet, and Google Consent Mode
 * defaults followed by Google Tag Manager. Keeping it in one place means no
 * page can load the tag manager without the consent defaults in front of it.
 */
function site_head_assets() {
    // The stylesheet URL changes whenever the file does, so browsers that
    // cached the old one fetch the new one on their next page view.
    $css_version = @filemtime(__DIR__ . '/../assets/app.css') ?: '1';
    return str_replace('{css_version}', (string) $css_version, <<<'HTML'
    <link rel="icon" href="/assets/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png">
    <link rel="manifest" href="/assets/site.webmanifest">
    <link rel="preload" href="/assets/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/app.css?v={css_version}">
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      // Google Consent Mode v2. Must run before the tag manager loads.
      //
      // EEA, UK and Switzerland need opt-in consent: analytics starts denied
      // and the footer shows an Accept / Decline banner; accepting grants
      // analytics_storage. Everywhere else consent is implied: analytics is
      // granted and the footer shows a notice. A saved choice (rm-consent,
      // set by the banner or "Cookie settings") overrides the default.
      //
      // Which visitors get the opt-in is decided twice, to stay on the safe
      // side: Google's IP-based region list below, and the browser's time
      // zone (pages are cached and shared, so the server cannot tailor them).
      var rmTimeZone = '';
      try { rmTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
      window.rmConsentOptIn = /^Europe\//.test(rmTimeZone) || [
        'Atlantic/Reykjavik', 'Atlantic/Canary', 'Atlantic/Madeira', 'Atlantic/Azores', 'Atlantic/Faroe',
        'Arctic/Longyearbyen', 'Asia/Nicosia', 'Asia/Famagusta', 'Indian/Reunion', 'Indian/Mayotte',
        'America/Martinique', 'America/Guadeloupe', 'America/Cayenne', 'America/Marigot'
      ].indexOf(rmTimeZone) !== -1;
      gtag('consent', 'default', {
        ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied',
        region: ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IS','IE','IT','LV','LI','LT','LU','MT','NL','NO','PL','PT','RO','SK','SI','ES','SE','GB','CH'],
        wait_for_update: 500
      });
      var rmDefault = window.rmConsentOptIn ? 'denied' : 'granted';
      gtag('consent', 'default', {
        ad_storage: rmDefault, ad_user_data: rmDefault, ad_personalization: rmDefault, analytics_storage: rmDefault,
        wait_for_update: 500
      });
      try {
        var savedConsent = localStorage.getItem('rm-consent');
        if (savedConsent === 'granted' || savedConsent === 'denied') {
          gtag('consent', 'update', { analytics_storage: savedConsent });
        }
      } catch (e) {}
      gtag('js', new Date());
    </script>
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-MJZ9H2HL"></script>
HTML);
}

function echo_error($text, $status = 404, $heading = "We couldn't build that list", $page_title = 'Nothing found') {
    http_response_code($status);
    // Replaces any caching header the page set earlier: an error can come
    // from a brief TMDB outage, and a CDN must not keep serving it for hours.
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('X-LiteSpeed-Cache-Control: no-cache');
        header_remove('X-Page-Cache');
    }
    $message = htmlspecialchars($text);
    $heading = htmlspecialchars($heading);
    $page_title = htmlspecialchars($page_title);
    $head = site_head_assets();
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, follow">
<title>{$page_title} | Recommended Movies and TV shows</title>
{$head}
</head>
<body>
<main class="state">
  <div class="state__icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/><path d="M8.5 11h5"/></svg>
  </div>
  <h1 class="state__title">{$heading}</h1>
  <p class="state__text">$message</p>
  <form class="searchbar searchbar--lg" method="get" action="/search.php" role="search">
    <label class="sr-only" for="state-q">Title</label>
    <input id="state-q" class="searchbar__input" type="text" name="n" placeholder="Try another title&hellip;" autocomplete="off" required>
    <div class="segmented" role="radiogroup" aria-label="Type">
      <input id="state-movie" type="radio" name="t" value="movie" checked>
      <label for="state-movie">Movies</label>
      <input id="state-tv" type="radio" name="t" value="tv">
      <label for="state-tv">TV</label>
    </div>
    <button class="btn btn--accent" type="submit">Search</button>
  </form>
  <p class="state__meta"><a href="/">Back to home</a> &middot; <a href="mailto:info@theafricanboss.com">Contact support</a></p>
</main>
</body>
</html>
HTML;
    die();
}

function secure_input($text) {
    $text = trim($text);
    $text = stripslashes($text);
    $text = htmlspecialchars($text);
    return $text;
}

// ---------------------------------------------------------------------------
// TMDB HTTP layer
//
// Every call goes through tmdb_fetch()/tmdb_fetch_multi(), which:
//  - always decodes to an associative array (the old code mixed json_decode()
//    with and without `true`, which caused array/object bugs downstream)
//  - applies a connect/total timeout instead of relying on PHP defaults
//  - short-circuits on non-2xx / malformed responses instead of letting a
//    bad TMDB response crash the page (count() on null, etc.)
//  - caches slow-changing shared lists ("popular", "top rated", genres) to
//    disk. Calls made for one results page pass a lifetime of 0, which stores
//    nothing: that page is cached whole, as a single file (see page_cache_set)
//  - can fire several requests concurrently via curl_multi, which is the
//    main latency win: the old code fetched each cast member's credits one
//    request at a time (fully sequential round trips).
// ---------------------------------------------------------------------------

/** Create a storage directory on first use and return it. */
function storage_dir($dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        // Belt-and-braces: the directory lives outside the web root already,
        // but a misconfigured host could still map a URL onto it directly.
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/** Write a file whole, so no reader ever sees half of it. */
function write_atomic($path, $contents) {
    $tmp = $path . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $contents) !== strlen($contents) || !@rename($tmp, $path)) {
        @unlink($tmp);
    }
}

function tmdb_cache_path($key) {
    return storage_dir(TMDB_CACHE_DIR) . '/' . md5($key) . '.json';
}

function tmdb_cache_get($key, $ttl) {
    if ($ttl <= 0) return null;
    $path = tmdb_cache_path($key);
    if (!is_file($path) || (time() - filemtime($path)) > $ttl) return null;
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function tmdb_cache_set($key, $data) {
    write_atomic(tmdb_cache_path($key), json_encode($data));
    cache_gc_later(TMDB_CACHE_DIR, TMDB_CACHE_MAX_FILES, TMDB_CACHE_MAX_AGE);
}

// --- Rendered pages ---------------------------------------------------------
// An entry is one of:
//   ['html' => …, 'path' => clean URL]   a page, keyed page:{type}:{id}
//   ['id' => …]                          a typed search, keyed name:{type}:{title}
//   ['missing' => true]                  TMDB has no such title

function page_cache_path($key) {
    return storage_dir(PAGE_CACHE_DIR) . '/' . md5($key) . '.gz';
}

/** The stored entry, even when expired (check page_cache_fresh), or null. */
function page_cache_get($key) {
    $raw = @file_get_contents(page_cache_path($key));
    $raw = $raw ? @gzdecode($raw) : false;
    $entry = $raw ? json_decode($raw, true) : null;
    return is_array($entry) ? $entry : null;
}

function page_cache_fresh($entry) {
    return $entry && ($entry['version'] ?? null) === PAGE_CACHE_VERSION && time() < ($entry['expires'] ?? 0);
}

function page_cache_set($key, array $entry, $ttl) {
    $entry['version'] = PAGE_CACHE_VERSION;
    $entry['expires'] = time() + $ttl;
    $json = json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) return;
    write_atomic(page_cache_path($key), gzencode($json, 6));
    cache_gc_later(PAGE_CACHE_DIR, PAGE_CACHE_MAX_FILES, PAGE_CACHE_MAX_AGE);
}

// --- Limiting simultaneous page builds --------------------------------------

/** Take a lock without waiting. Returns the handle, or false when it is held. */
function try_lock($name) {
    $handle = @fopen(storage_dir(LOCK_DIR) . '/' . $name . '.lock', 'c');
    // Unwritable storage must not take the whole site down: carry on unlocked.
    if (!$handle) return true;
    if (flock($handle, LOCK_EX | LOCK_NB)) return $handle;
    fclose($handle);
    return false;
}

/** One of the MAX_PAGE_BUILDS slots, or false when all are busy. */
function acquire_build_slot() {
    for ($i = 1; $i <= MAX_PAGE_BUILDS; $i++) {
        $lock = try_lock("build-$i");
        if ($lock) return $lock;
    }
    return false;
}

/**
 * Lock for building one title, so simultaneous requests for it do not repeat
 * the work. Titles share 256 lock files, which bounds the file count; two
 * different titles colliding is rare and only means "try again shortly".
 */
function acquire_title_lock($type, $id) {
    return try_lock('title-' . (crc32("$type:$id") % 256));
}

function release_lock($lock) {
    if (is_resource($lock)) fclose($lock);
}

// --- Cleanup ----------------------------------------------------------------

/** Schedule a cleanup for after the response, if none ran in the last hour. */
function cache_gc_later($dir, $max_files, $max_age) {
    static $scheduled = [];
    if (isset($scheduled[$dir])) return;
    $scheduled[$dir] = true;
    $marker = storage_dir(LOCK_DIR) . '/cleanup-' . basename($dir);
    $last = @filemtime($marker);
    if ($last !== false && time() - $last < 3600) return;
    register_shutdown_function(function () use ($dir, $max_files, $max_age, $marker) {
        $lock = try_lock('cleanup');
        if (!$lock) return;
        clearstatcache();
        $last = @filemtime($marker);
        // An unwritable marker would mean a scan on every page: skip instead.
        if (($last === false || time() - $last >= 3600) && @touch($marker)) {
            cache_gc($dir, $max_files, $max_age);
        }
        release_lock($lock);
    });
}

/**
 * Keep a cache directory's file count bounded: drop files past $max_age, then
 * the oldest ones over $max_files. Deletes at most 2,000 files per run, so a
 * big backlog is cleared over a few hours instead of in one burst of disk use.
 */
function cache_gc($dir, $max_files, $max_age) {
    $entries = @scandir($dir);
    if ($entries === false) return;

    $files = [];
    foreach ($entries as $name) {
        if ($name[0] === '.') continue; // ., .. and .htaccess
        $mtime = @filemtime("$dir/$name");
        if ($mtime !== false) $files["$dir/$name"] = $mtime;
    }
    asort($files); // oldest first

    $excess = count($files) - $max_files;
    $oldest_allowed = time() - $max_age;
    $deleted = 0;
    foreach ($files as $path => $mtime) {
        if ($deleted >= 2000 || ($deleted >= $excess && $mtime >= $oldest_allowed)) break;
        @unlink($path);
        $deleted++;
    }
}

function tmdb_build_url($endpoint) {
    $sep = (strpos($endpoint, '?') === false) ? '?' : '&';
    return TMDB_URL . $endpoint . $sep . 'api_key=' . TMDB_API_KEY;
}

/**
 * Fetch a single TMDB endpoint (e.g. "/movie/603/similar"), cached for $ttl seconds.
 * Returns an associative array, or null on failure.
 */
function tmdb_fetch($endpoint, $ttl = 3600) {
    $result = tmdb_fetch_multi(['_' => $endpoint], $ttl);
    return $result['_'];
}

/**
 * Fetch several TMDB endpoints concurrently.
 *
 * $endpoints is [key => endpoint]. $ttl is either a single seconds value
 * applied to every endpoint, or a [key => seconds] map for per-endpoint
 * cache lifetimes. A lifetime of 0 neither reads nor writes the cache.
 * Returns [key => decoded array|null], preserving keys.
 * Cache hits are served without touching the network; only misses are
 * sent out, in parallel, via curl_multi.
 */
function tmdb_fetch_multi(array $endpoints, $ttl = 3600) {
    $results = [];
    $pending = [];
    $ttls = [];

    foreach ($endpoints as $key => $endpoint) {
        $ttls[$key] = is_array($ttl) ? ($ttl[$key] ?? 3600) : $ttl;
        $cached = tmdb_cache_get($endpoint, $ttls[$key]);
        if ($cached !== null) {
            $results[$key] = $cached;
        } else {
            $pending[$key] = $endpoint;
        }
    }

    if (empty($pending)) return $results;

    $responses = tmdb_request($pending);
    // Told to slow down: wait a moment and ask once more for just those.
    $limited = array_filter($responses, fn($r) => $r['code'] === 429);
    if ($limited) {
        sleep(1);
        $responses = array_replace($responses, tmdb_request(array_intersect_key($pending, $limited)));
    }

    foreach ($pending as $key => $endpoint) {
        $results[$key] = $responses[$key]['data'];
        if ($results[$key] !== null) {
            if ($ttls[$key] > 0) tmdb_cache_set($endpoint, $results[$key]);
        } elseif ($responses[$key]['code'] !== 404) {
            // 404 is a real answer (no such title or person). Anything else
            // that came back empty is a timeout, rate limit or outage.
            tmdb_had_failure(true);
        }
    }
    return $results;
}

/**
 * Send the requests and return [key => ['code' => int, 'data' => array|null]].
 *
 * Requests travel together over a few shared connections (HTTP/2) rather than
 * opening one each. The handle is kept until the script ends, so later rounds
 * reuse the connection.
 */
function tmdb_request(array $endpoints) {
    static $mh = null;
    if ($mh === null) {
        $mh = curl_multi_init();
        curl_multi_setopt($mh, CURLMOPT_PIPELINING, CURLPIPE_MULTIPLEX);
        curl_multi_setopt($mh, CURLMOPT_MAX_HOST_CONNECTIONS, TMDB_MAX_CONNECTIONS);
    }

    $handles = [];
    foreach ($endpoints as $key => $endpoint) {
        $ch = curl_init(tmdb_build_url($endpoint));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => TMDB_CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => TMDB_TIMEOUT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_ENCODING => '', // accept compressed answers
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
            CURLOPT_PIPEWAIT => true, // wait to share a connection, don't open another
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }

    $active = null;
    do {
        $status = curl_multi_exec($mh, $active);
        // -1 means nothing to wait on yet; pause so this never spins the CPU.
        if ($active && curl_multi_select($mh) === -1) usleep(5000);
    } while ($active && $status == CURLM_OK);

    $responses = [];
    foreach ($handles as $key => $ch) {
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $body = curl_multi_getcontent($ch);
        $data = null;
        if (!curl_errno($ch) && $code >= 200 && $code < 300 && $body) {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) $data = $decoded;
        }
        $responses[$key] = ['code' => $code, 'data' => $data];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    return $responses;
}

/**
 * Whether any TMDB call in this request failed. A page built from incomplete
 * answers is shown, but must not be kept as if it were the full one.
 */
function tmdb_had_failure($mark = false) {
    static $failed = false;
    if ($mark) $failed = true;
    return $failed;
}

/**
 * Everything TMDB knows about one title, in a single call: its details plus
 * similar titles, recommendations, credits, keywords and watch providers.
 * Not cached here; the finished page is.
 */
function tmdb_title_bundle($type, $id) {
    return tmdb_fetch(($type === 'tv' ? '/tv/' : '/movie/') . (int) $id
        . '?append_to_response=similar,recommendations,credits,keywords,watch/providers', 0);
}

// ---------------------------------------------------------------------------
// Presentation helpers
//
// TMDB items arrive in three shapes (search results, detail objects, and
// person credits), each naming the same field differently. These normalise
// them so templates never have to guess.
// ---------------------------------------------------------------------------

function tmdb_title($item) {
    return $item['title']
        ?? $item['name']
        ?? $item['original_title']
        ?? $item['original_name']
        ?? '';
}

function tmdb_overview($item) {
    return $item['overview'] ?? ($item['description'] ?? '');
}

function tmdb_date($item) {
    return $item['release_date'] ?? ($item['first_air_date'] ?? '');
}

function tmdb_year($item) {
    $date = tmdb_date($item);
    return $date ? substr($date, 0, 4) : '';
}

/** Rounded 0-10 score, or '' when a title has no meaningful votes yet. */
function tmdb_rating($item) {
    $score = $item['vote_average'] ?? 0;
    $votes = $item['vote_count'] ?? 0;
    if (!$score || $votes < 10) return '';
    return number_format((float) $score, 1);
}

/** Build a TMDB image URL for a given documented size preset and file path. */
function tmdb_img($size, $path) {
    return TMDB_IMG . "/$size$path";
}

/**
 * Poster artwork for a listing card.
 *
 * Sizes below are exactly TMDB's documented `poster_sizes` /
 * `backdrop_sizes` from /configuration — w92, w154, w185, w342, w500, w780,
 * original for posters; w300, w780, w1280, original for backdrops. An earlier
 * version of this used an undocumented `w{W}_and_h{H}_face` crop mode that
 * isn't part of the public API and isn't guaranteed to work; it's gone.
 *
 * Cards are portrait (2:3), so a poster is what belongs in them — the old
 * code fed them 16:9 `backdrop_path` images, which object-fit then cropped
 * down to a sliver of the middle of the frame. Posters are used first, a
 * backdrop only as a stand-in, and the bundled placeholder as a last resort.
 * Two renditions are offered so retina screens get the sharper file without
 * making everyone else pay for it.
 */
function tmdb_poster($item) {
    if (!empty($item['poster_path'])) {
        $path = $item['poster_path'];
        return [
            'src' => tmdb_img('w342', $path),
            'srcset' => tmdb_img('w342', $path) . ' 342w, ' . tmdb_img('w500', $path) . ' 500w',
            'sizes' => '(max-width: 640px) 45vw, (max-width: 1200px) 22vw, 200px',
        ];
    }
    if (!empty($item['backdrop_path'])) {
        return [
            'src' => tmdb_img('w780', $item['backdrop_path']),
            'srcset' => '',
            'sizes' => '',
        ];
    }
    // No artwork at all: the card renders no <img>, and the styled empty state
    // behind it shows through instead of a stretched stand-in image.
    return ['src' => '', 'srcset' => '', 'sizes' => ''];
}

/** Wide artwork for the page hero; falls back to the poster, then nothing. */
function tmdb_backdrop($item) {
    if (!empty($item['backdrop_path'])) return tmdb_img('w1280', $item['backdrop_path']);
    if (!empty($item['poster_path'])) return tmdb_img('w780', $item['poster_path']);
    return '';
}

/** True when a title has real artwork — used to keep empty cards out of grids. */
function tmdb_has_artwork($item) {
    return !empty($item['poster_path']) || !empty($item['backdrop_path']);
}

/** [genre id => name] for "movie" or "tv", cached for a week. */
function find_genres($type) {
    $base = $type === 'tv' ? '/genre/tv/list' : '/genre/movie/list';
    $data = tmdb_fetch($base, 604800);
    $map = [];
    foreach ($data['genres'] ?? [] as $genre) {
        if (isset($genre['id'], $genre['name'])) $map[$genre['id']] = $genre['name'];
    }
    return $map;
}

/** Genre names for an item, accepting either `genres` objects or `genre_ids`. */
function tmdb_genre_names($item, array $genre_map = [], $limit = 3) {
    $names = [];
    foreach ($item['genres'] ?? [] as $genre) {
        if (!empty($genre['name'])) $names[] = $genre['name'];
    }
    if (!$names) {
        foreach ($item['genre_ids'] ?? [] as $id) {
            if (isset($genre_map[$id])) $names[] = $genre_map[$id];
        }
    }
    return array_slice($names, 0, $limit);
}

// ---------------------------------------------------------------------------
// Lookups
// ---------------------------------------------------------------------------

function find_movies($movie_title) {
    $data = tmdb_fetch("/search/movie?query=" . urlencode($movie_title), 0);
    return $data['results'] ?? [];
}

function find_shows($show_name) {
    $data = tmdb_fetch("/search/tv?query=" . urlencode($show_name), 0);
    return $data['results'] ?? [];
}

/**
 * Pick which search result the query actually meant.
 *
 * TMDB orders search by popularity, which hands "Toy Story" to the unreleased
 * Toy Story 5 and "Dune" to whichever entry is trending. An exact title match
 * wins, an established title beats an announced one, and popularity only
 * breaks ties between genuine candidates.
 */
function pick_search_match(array $results, $query) {
    if (!$results) return null;

    $normalise = fn($text) => preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim((string) $text)));
    $target = $normalise($query);
    $today = date('Y-m-d');
    $best = null;
    $best_score = -INF;

    foreach ($results as $item) {
        $title = $normalise(tmdb_title($item));
        $original = $normalise($item['original_title'] ?? ($item['original_name'] ?? ''));
        $score = 0.0;

        if ($title === $target || $original === $target) {
            $score += 10;
        } elseif (strpos($title, $target) === 0) {
            $score += 4;                       // "the matrix" for "the matrix re…"
        } elseif (strpos($title, $target) !== false) {
            $score += 2;
        }

        $date = tmdb_date($item);
        if (!$date || $date > $today) $score -= 3;   // unreleased or undated
        $score += min(log10(1 + (float) ($item['vote_count'] ?? 0)), 4);
        $score += min(log10(1 + (float) ($item['popularity'] ?? 0)) / 2, 1.5);
        if (tmdb_has_artwork($item)) $score += 0.5;

        if ($score > $best_score) {
            $best_score = $score;
            $best = $item;
        }
    }

    return $best ?? $results[0];
}

function find_movie_url($id, $locale) {
    if (empty($id)) return '';
    $data = tmdb_fetch("/movie/$id/watch/providers", 86400);
    return $data['results'][$locale]['link'] ?? '';
}

function find_show_url($id, $locale) {
    if (empty($id)) return '';
    $data = tmdb_fetch("/tv/$id/watch/providers", 86400);
    return $data['results'][$locale]['link'] ?? '';
}

require_once __DIR__ . '/concepts.php';

// ---------------------------------------------------------------------------
// Thematic engine — "shows and films built on the same idea"
//
// Runs across both media types on purpose: a prison-break show should be able
// to surface a heist film. See inc/concepts.php for the reasoning behind the
// keyword-bucket and concept layers.
// ---------------------------------------------------------------------------

/** TMDB's mood tags describe a vibe, not a subject; they only add noise here. */
function thematic_keyword_stoplist() {
    return array_flip([
        'excited', 'shocking', 'suspenseful', 'awestruck', 'mischievous', 'gritty',
        'quirky', 'feel-good', 'heartwarming', 'emotional', 'inspiring', 'tense',
        'funny', 'sad', 'scary', 'romantic', 'nostalgic', 'effects from the past',
        'woman director', 'duringcreditsstinger', 'aftercreditsstinger', 'based on novel or book',
        'new york city', 'los angeles', 'london', 'paris', 'tokyo', 'las vegas', 'chicago',
        'san francisco', 'hong kong', 'berlin', 'moscow', 'rome', 'miami', 'boston',
        'seattle', 'texas', 'california', 'florida', 'usa', 'england', 'japan',
    ]);
}

/**
 * Where a story is set says nothing about what it is about. TMDB writes
 * places as "city, region", so a comma is a reliable tell — without this,
 * Now You See Me recommends NYPD Blue for sharing "new york city".
 */
function is_place_keyword($name) {
    return strpos($name, ',') !== false;
}

/**
 * Endpoints that turn each of the subject's keywords into its own bucket of
 * titles, in both media types. Returned as [key => endpoint] so the caller can
 * fold them into an existing parallel batch.
 */
function thematic_discovery_endpoints($subject, array $keywords, $limit = 8) {
    $stoplist = thematic_keyword_stoplist();
    $endpoints = [];
    $wanted = [];

    // The subject's own tags, most specific first: a two-word tag such as
    // "escaped prisoner" pins the idea down far better than "prison" does,
    // and TMDB lists the broad ones first, so plain order is the wrong order.
    $tags = [];
    foreach ($keywords as $keyword) {
        if (empty($keyword['id']) || empty($keyword['name'])) continue;
        if (isset($stoplist[strtolower($keyword['name'])])) continue;
        if (is_place_keyword($keyword['name'])) continue;
        $tags[] = $keyword;
    }
    usort($tags, fn($a, $b) => substr_count($b['name'], ' ') <=> substr_count($a['name'], ' '));
    foreach (array_slice($tags, 0, $limit) as $keyword) $wanted[(int) $keyword['id']] = true;

    // Then the bridge: anchors of the concepts neighbouring this title's own.
    $profile = concept_profile(array_merge(
        text_tokens(implode(' ', array_column($keywords, 'name'))),
        text_tokens(tmdb_overview($subject))
    ));
    $anchors = concept_anchor_keywords();
    foreach (array_keys(concept_neighbours($profile, 4)) as $concept) {
        foreach (array_slice($anchors[$concept] ?? [], 0, 2) as $id) $wanted[(int) $id] = true;
    }

    foreach (array_keys($wanted) as $id) {
        foreach (['movie', 'tv'] as $media) {
            $endpoints["kw:$media:$id"] = "/discover/$media?with_keywords=$id"
                . "&sort_by=popularity.desc&vote_count.gte=20&page=1";
        }
    }
    return $endpoints;
}

/**
 * Rank thematically similar titles across both media types.
 *
 * $buckets  [keyword id => ['name' => …, 'items' => […], 'total' => int]]
 * $exclude  ids already shown elsewhere on the page
 */
function rank_thematic_matches(array $subject, $media_type, array $buckets, array $subject_keywords, array $exclude = [], $limit = 18) {
    $subject_id = $subject['id'] ?? null;
    $subject_genres = array_values(array_filter(array_map(
        fn($g) => is_array($g) ? ($g['id'] ?? null) : $g,
        $subject['genres'] ?? ($subject['genre_ids'] ?? [])
    )));

    // The subject's own fingerprint: its keyword names plus its synopsis.
    $subject_tokens = array_merge(
        text_tokens(implode(' ', array_column($subject_keywords, 'name'))),
        text_tokens(tmdb_overview($subject))
    );
    $subject_profile = concept_profile($subject_tokens);

    // Pool every bucket, remembering which keywords each title turned up under.
    $pool = [];
    foreach ($buckets as $bucket) {
        $total = max((int) ($bucket['total'] ?? 0), 1);
        // A keyword on 60 titles is far more telling than one on 6,000.
        $idf = log(250000 / $total);
        if ($idf < 0) $idf = 0;

        $position = 0;
        foreach ($bucket['items'] as $item) {
            $id = $item['id'] ?? null;
            $position++;
            if (!$id || $id == $subject_id || isset($exclude[$id])) continue;
            if (!empty($item['adult']) || !tmdb_has_artwork($item)) continue;
            if (!tmdb_title($item) || !tmdb_overview($item)) continue;

            if (!isset($pool[$id])) {
                $item['media_type'] = $bucket['media'];
                $pool[$id] = ['item' => $item, 'keyword_score' => 0.0, 'shared' => []];
            }
            // Deeper results in a bucket are less characteristic of it.
            $pool[$id]['keyword_score'] += $idf * (1 - 0.4 * min($position / 20, 1));
            $pool[$id]['shared'][] = $bucket['name'];
        }
    }

    if (!$pool) return [];

    // Document frequencies over the pool, so common synopsis words carry less.
    $document_frequency = [];
    foreach ($pool as $id => $entry) {
        $tokens = array_unique(text_tokens(tmdb_overview($entry['item'])));
        $pool[$id]['tokens'] = $tokens;
        foreach ($tokens as $token) {
            $document_frequency[$token] = ($document_frequency[$token] ?? 0) + 1;
        }
    }
    $documents = count($pool);

    $labels = concept_labels();
    $matches = [];

    foreach ($pool as $id => $entry) {
        $item = $entry['item'];

        $candidate_profile = concept_profile(array_merge(
            $entry['tokens'],
            text_tokens(implode(' ', $entry['shared']))
        ));

        $concept_score = concept_soft_cosine($subject_profile, $candidate_profile);
        $text_score = text_overlap_score($subject_tokens, $entry['tokens'], $document_frequency, $documents);
        $shared = array_values(array_unique($entry['shared']));

        $candidate_genres = $item['genre_ids'] ?? [];

        $score = 0.0;
        $score += 1.9 * min($entry['keyword_score'] / 12, 1.6);  // keyword evidence
        $score += 3.4 * $concept_score;                          // same idea
        $score += 2.1 * $text_score;                             // same synopsis language
        $score += 0.9 * (count($shared) > 1 ? min(count($shared) - 1, 3) / 3 : 0); // multi-tag agreement

        // Genre agreement is a light touch here: movie and TV vocabularies
        // differ, and the point of this shelf is to cross that line anyway.
        if ($subject_genres && $candidate_genres) {
            $union = count(array_unique(array_merge($subject_genres, $candidate_genres)));
            if ($union > 0) {
                $score += 1.1 * (count(array_intersect($subject_genres, $candidate_genres)) / $union);
            }
        }
        $score -= min(1.5 * genre_mode_mismatch($subject_genres, $candidate_genres), 3.0);

        // Among titles that are equally on-theme, recommend the good ones.
        $score += 1.5 * (tmdb_weighted_rating($item) / 10);
        $score += 0.5 * min(log10(1 + (float) ($item['popularity'] ?? 0)) / 2.5, 1);
        if ((int) ($item['vote_count'] ?? 0) < 60) $score -= 0.5;

        // Explain the connection the way a person would. Shared tags say it
        // best; the concept label is the fallback for a bridged match, where
        // the two titles share an idea but not a single tag.
        $reasons = [];
        if ($shared) {
            $reasons[] = 'Also tagged ' . implode(', ', array_slice($shared, 0, 3));
        } else {
            $overlap = [];
            foreach ($subject_profile as $concept => $weight) {
                if (isset($candidate_profile[$concept])) {
                    $overlap[$concept] = $weight * $candidate_profile[$concept];
                }
            }
            arsort($overlap);
            $top_concept = key($overlap);
            if ($top_concept && isset($labels[$top_concept])) {
                $reasons[] = 'Same idea: ' . $labels[$top_concept];
            }
        }

        $item['match_score_raw'] = $score;
        $item['match_reasons'] = array_slice($reasons, 0, 1);
        $matches[] = $item;
    }

    usort($matches, fn($a, $b) => $b['match_score_raw'] <=> $a['match_score_raw']);
    $matches = array_slice($matches, 0, $limit);

    $best = $matches[0]['match_score_raw'] ?? 0;
    foreach ($matches as &$match) {
        $match['match_score'] = $best > 0 ? (int) round(100 * $match['match_score_raw'] / $best) : 0;
        unset($match['match_score_raw']);
    }
    unset($match);

    return $matches;
}

// ---------------------------------------------------------------------------
// Match engine
//
// No single TMDB endpoint answers "what is closest to this?" well. `/similar`
// is keyword-driven and drifts; `/recommendations` reflects viewing behaviour
// and misses obscure-but-perfect matches; a shared cast alone puts an actor's
// unrelated comedy next to their thriller.
//
// So candidates are gathered from six independent signals and scored together.
// The core idea is consensus: a title that shows up under several unrelated
// signals — same franchise AND same director AND shared themes — is far more
// likely to be a genuinely close match than whatever happens to top one list.
// Intrinsic similarity (genre overlap, era, language) and audience quality
// then break the remaining ties.
// ---------------------------------------------------------------------------

/**
 * IMDb-style weighted rating. A 10.0 from nine voters should not outrank a 8.4
 * from fifty thousand, so scores are pulled toward the mean until the vote
 * count earns the title its full rating.
 */
function tmdb_weighted_rating($item, $m = 800, $mean = 6.7) {
    $votes = (float) ($item['vote_count'] ?? 0);
    $score = (float) ($item['vote_average'] ?? 0);
    if ($votes <= 0 || $score <= 0) return 0.0;
    return ($votes / ($votes + $m)) * $score + ($m / ($votes + $m)) * $mean;
}

/**
 * How badly two titles disagree on "mode" genres — animation, documentary,
 * family, kids. These describe how a thing is made and who it is for rather
 * than what it is about, so crossing the line breaks similarity harder than a
 * shared subject can repair. Counted in both directions.
 *
 * Movie and TV genre vocabularies differ for action and sci-fi, but the mode
 * ids are common to both, so this is safe to use across media types.
 */
function genre_mode_mismatch(array $subject_genres, array $candidate_genres) {
    $modes = [16, 99, 10751, 10762, 10763, 10764, 10767, 10770];
    $subject_modes = array_intersect($modes, $subject_genres);
    $candidate_modes = array_intersect($modes, $candidate_genres);
    return count(array_diff($candidate_modes, $subject_modes))
        + count(array_diff($subject_modes, $candidate_modes));
}

/** Relative weight of each candidate source. */
function match_source_weights() {
    return [
        'collection' => 7.0,   // same franchise — as close as titles get
        'recommendations' => 3.2, // TMDB's behavioural engine
        'keywords' => 2.6,     // shares the subject's themes/tropes
        'similar' => 2.0,      // TMDB's keyword/genre similarity
        'director' => 2.4,     // same director or creator
        'cast' => 1.4,         // shares one of the leads
        'genre_era' => 1.0,    // well-regarded, same genre, same era
    ];
}

/**
 * Score and rank pooled candidates.
 *
 * $pools    [source => items]
 * $signals  subject facts: genre_ids, year, language, cast_share (id => shared
 *           lead count), director_ids (candidate ids the director worked on)
 */
function rank_best_matches(array $subject, $media_type, array $pools, array $signals, $limit = 10) {
    $weights = match_source_weights();
    $subject_id = $subject['id'] ?? null;
    $genre_ids = $signals['genre_ids'] ?? [];
    $subject_year = (int) ($signals['year'] ?? 0);
    $language = $signals['language'] ?? '';
    $cast_share = $signals['cast_share'] ?? [];
    $director_ids = $signals['director_ids'] ?? [];

    $candidates = [];

    foreach ($pools as $source => $items) {
        $count = max(count($items), 1);
        $position = 0;
        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $position++;
            if (!$id || $id == $subject_id) continue;
            if (!empty($item['adult'])) continue;
            if (!tmdb_has_artwork($item)) continue;
            // Person credits carry a media_type; everything else is already
            // scoped to the right endpoint.
            if (isset($item['media_type']) && $item['media_type'] !== $media_type) continue;

            if (!isset($candidates[$id])) {
                $candidates[$id] = ['item' => $item, 'score' => 0.0, 'sources' => []];
            } elseif (count($item) > count($candidates[$id]['item'])) {
                // Keep whichever payload carries the most detail.
                $candidates[$id]['item'] = $item;
            }

            // Rank decay: being 1st in a list means more than being 20th.
            $decay = 1 - 0.5 * (($position - 1) / $count);
            $candidates[$id]['score'] += ($weights[$source] ?? 1.0) * $decay;
            $candidates[$id]['sources'][$source] = true;
        }
    }

    foreach ($candidates as $id => &$entry) {
        $item = $entry['item'];
        $reasons = [];

        // Consensus across independent signals is the strongest evidence we have.
        $source_count = count($entry['sources']);
        $entry['score'] += 1.6 * ($source_count - 1);

        // Genre overlap (Jaccard) — how much of the subject's DNA it shares.
        // Sharing nothing is itself informative: an animated family film is not
        // a close match for a heist thriller however many keywords they share,
        // so a clean miss is penalised rather than merely unrewarded.
        $candidate_genres = $item['genre_ids'] ?? array_column($item['genres'] ?? [], 'id');
        if ($genre_ids && $candidate_genres) {
            $shared = count(array_intersect($genre_ids, $candidate_genres));
            $union = count(array_unique(array_merge($genre_ids, $candidate_genres)));
            if ($union > 0) $entry['score'] += 2.2 * ($shared / $union);
            if ($shared === 0) $entry['score'] -= 1.8;
        }

        // "Mode" genres describe how a title is made and who it is for rather
        // than what it is about: animation, family, documentary, talk show.
        // Crossing that line breaks similarity harder than a shared theme can
        // repair — Toy Story is not a close match for Inception on the
        // strength of both being "Adventure" — so mismatches are penalised in
        // both directions.
        $mode_genres = [16, 99, 10751, 10762, 10763, 10764, 10767, 10770];
        $subject_modes = array_intersect($mode_genres, $genre_ids);
        $candidate_modes = array_intersect($mode_genres, $candidate_genres);
        $mode_mismatch = count(array_diff($candidate_modes, $subject_modes))
            + count(array_diff($subject_modes, $candidate_modes));
        if ($mode_mismatch > 0) $entry['score'] -= min(1.7 * $mode_mismatch, 3.4);

        // Shared leads.
        $shared_cast = $cast_share[$id] ?? 0;
        if ($shared_cast > 0) {
            $entry['score'] += 0.9 * min($shared_cast, 3);
            $reasons[] = $shared_cast === 1 ? 'Shares a lead actor' : "Shares $shared_cast cast members";
        }

        if (isset($director_ids[$id])) $reasons[] = 'Same director';
        if (isset($entry['sources']['collection'])) array_unshift($reasons, 'Same franchise');
        if (isset($entry['sources']['keywords'])) $reasons[] = 'Shared themes';
        if (isset($entry['sources']['recommendations'])) $reasons[] = 'Viewers also picked';
        if (isset($entry['sources']['similar'])) $reasons[] = 'TMDB similar';

        // Audience quality, normalised across the 0-10 scale.
        $entry['score'] += 1.4 * (tmdb_weighted_rating($item) / 10);

        // Recognisability, log-scaled so a blockbuster can't dominate outright.
        $entry['score'] += 0.5 * min(log10(1 + (float) ($item['popularity'] ?? 0)) / 2.5, 1);

        // Era proximity: contemporaries feel closer than a remake 40 years on.
        $year = (int) tmdb_year($item);
        if ($subject_year && $year) {
            $entry['score'] += 0.8 * exp(-pow(($year - $subject_year) / 14, 2));
        }

        // Same production language usually means a comparable style of film.
        if ($language && ($item['original_language'] ?? '') === $language) {
            $entry['score'] += 0.4;
        }

        // Titles with almost no votes are noise, not discoveries.
        if ((int) ($item['vote_count'] ?? 0) < 50) $entry['score'] -= 1.2;

        $entry['reasons'] = array_slice($reasons, 0, 2);
    }
    unset($entry);

    uasort($candidates, fn($a, $b) => $b['score'] <=> $a['score']);
    $top = array_slice($candidates, 0, $limit, true);
    if (!$top) return [];

    // Express the ranking as closeness relative to the best match.
    $best = max(array_column($top, 'score'));
    $matches = [];
    foreach ($top as $entry) {
        $item = $entry['item'];
        $item['match_score'] = $best > 0 ? (int) round(100 * $entry['score'] / $best) : 0;
        $item['match_reasons'] = $entry['reasons'];
        $matches[] = $item;
    }
    return $matches;
}

// ---------------------------------------------------------------------------
// Recommendations
//
// Three shelves come out of here plus the ranked best matches:
//  - best_matches: the engine above, top 10
//  - similar_cast_genre: shares cast and at least one genre
//  - similar: TMDB's own "similar" endpoint
//  - related: everything gathered from the main cast's filmography
//
// Everything the page needs comes from two steps: one merged call for the title
// itself (tmdb_title_bundle), then one parallel round for the filmographies and
// discovery queries that depend on its answer.
// ---------------------------------------------------------------------------

function build_recommendations($subject, $locale, $media_type) {
    if (!is_array($subject) || empty($subject['id'])) return null;

    $id = $subject['id'];
    $title = $subject['title'] ?? ($subject['name'] ?? ($subject['original_title'] ?? ($subject['original_name'] ?? '')));
    $description = $subject['overview'] ?? ($subject['description'] ?? '');
    $imdb = !empty($subject['imdb_id']) ? "https://imdb.com/title/{$subject['imdb_id']}" : "#";
    $genres = $subject['genres'] ?? ($subject['genre_ids'] ?? []);
    $genre_ids = array_values(array_filter(
        array_map(fn($g) => is_array($g) ? ($g['id'] ?? null) : $g, $genres),
        fn($g) => $g !== null
    ));
    $subject_year = (int) tmdb_year($subject);
    $language = $subject['original_language'] ?? '';

    // --- Already in the merged title call (see tmdb_title_bundle) ------------
    $similar = array_slice($subject['similar']['results'] ?? [], 0, 20);
    $recommended = array_slice($subject['recommendations']['results'] ?? [], 0, 20);
    $cast = array_slice($subject['credits']['cast'] ?? [], 0, 5);
    // Movies return `keywords`, shows return `results`.
    $keywords = $subject['keywords']['keywords'] ?? ($subject['keywords']['results'] ?? []);
    $watch_url = $subject['watch/providers']['results'][$locale]['link'] ?? '';

    // Whoever shaped the thing: a film's director, a show's creator.
    $director = null;
    foreach ($subject['credits']['crew'] ?? [] as $member) {
        if (($member['job'] ?? '') === 'Director' && !empty($member['id'])) { $director = $member; break; }
    }
    if (!$director && !empty($subject['created_by'][0]['id'])) $director = $subject['created_by'][0];

    // --- Franchise, filmographies and discovery, all in parallel -------------
    $round2 = ['genres' => $media_type === 'tv' ? '/genre/tv/list' : '/genre/movie/list'];
    $collection_id = $subject['belongs_to_collection']['id'] ?? null;
    if ($collection_id) $round2['collection'] = "/collection/$collection_id";
    foreach ($cast as $member) {
        if (!empty($member['id'])) $round2["cast:{$member['id']}"] = "/person/{$member['id']}/combined_credits";
    }
    if ($director) $round2["director:{$director['id']}"] = "/person/{$director['id']}/combined_credits";

    $keyword_ids = array_slice(array_filter(array_column($keywords, 'id')), 0, 5);
    if ($keyword_ids) {
        $round2['discover_keywords'] = "/discover/$media_type?with_keywords=" . implode('%7C', $keyword_ids)
            . "&sort_by=vote_count.desc&vote_count.gte=100&page=1";
    }
    if ($genre_ids) {
        $date_field = $media_type === 'tv' ? 'first_air_date' : 'primary_release_date';
        $era = "";
        if ($subject_year) {
            $era = "&$date_field.gte=" . ($subject_year - 12) . "-01-01&$date_field.lte=" . ($subject_year + 12) . "-12-31";
        }
        $round2['discover_genre'] = "/discover/$media_type?with_genres=" . implode(',', array_slice($genre_ids, 0, 2))
            . "&sort_by=vote_average.desc&vote_count.gte=500$era&page=1";
    }

    // One bucket per keyword, in both media types, folded into the same
    // parallel round so the thematic shelf costs no extra round trip.
    $round2 += thematic_discovery_endpoints($subject, $keywords, 10);

    // Only the genre names are stored: one small file shared by every page.
    // The finished page is the cache for everything else.
    $ttls = array_fill_keys(array_keys($round2), 0);
    $ttls['genres'] = 604800;
    $fetched = tmdb_fetch_multi($round2, $ttls);

    $collection_parts = $fetched['collection']['parts'] ?? [];
    $genre_map = [];
    foreach ($fetched['genres']['genres'] ?? [] as $genre) {
        if (isset($genre['id'], $genre['name'])) $genre_map[$genre['id']] = $genre['name'];
    }

    // --- Cast / director filmographies --------------------------------------
    $related = [];
    $similar_cast_genre = [];
    $cast_pool = [];
    $cast_share = [];
    $director_ids = [];
    $seen = [$id => true];

    foreach ($fetched as $key => $data) {
        if (!$data || strpos($key, 'cast:') !== 0) continue;

        $credits = array_merge($data['cast'] ?? [], $data['crew'] ?? []);
        $credits = array_values(array_filter($credits, fn($c) => ($c['media_type'] ?? null) === $media_type));
        usort($credits, fn($a, $b) => ($b['popularity'] ?? 0) <=> ($a['popularity'] ?? 0));

        // Count shared leads across the whole filmography, but only the best
        // known work of each actor earns a slot in the visible shelves.
        foreach ($credits as $credit) {
            if (!empty($credit['id']) && $credit['id'] != $id) {
                $cast_share[$credit['id']] = ($cast_share[$credit['id']] ?? 0) + 1;
            }
        }

        foreach (array_slice($credits, 0, 10) as $candidate) {
            $cid = $candidate['id'] ?? null;
            if (!$cid || isset($seen[$cid])) continue;
            // Deep cuts of a filmography often have no artwork at all and only
            // render as empty placeholder cards, so they're not worth a slot.
            if (!tmdb_has_artwork($candidate)) continue;
            $seen[$cid] = true;

            $related[] = $candidate;
            $cast_pool[] = $candidate;

            if (array_intersect($genre_ids, $candidate['genre_ids'] ?? [])) {
                $similar_cast_genre[] = $candidate;
            }
        }
    }

    $director_pool = [];
    foreach ($fetched as $key => $data) {
        if (!$data || strpos($key, 'director:') !== 0) continue;
        $credits = array_merge($data['crew'] ?? [], $data['cast'] ?? []);
        foreach ($credits as $credit) {
            if (($credit['media_type'] ?? null) !== $media_type) continue;
            if (empty($credit['id']) || $credit['id'] == $id) continue;
            if (isset($director_ids[$credit['id']])) continue;
            $director_ids[$credit['id']] = true;
            $director_pool[] = $credit;
        }
        usort($director_pool, fn($a, $b) => ($b['popularity'] ?? 0) <=> ($a['popularity'] ?? 0));
    }

    usort($related, fn($a, $b) => ($b['popularity'] ?? 0) <=> ($a['popularity'] ?? 0));
    usort($similar_cast_genre, fn($a, $b) => ($b['popularity'] ?? 0) <=> ($a['popularity'] ?? 0));

    // "Same cast & genre" is a subset of the cast filmography, so showing both
    // in popularity order opened the two shelves with identical rows. The
    // broader shelf keeps only what the tighter one didn't already show.
    $shown = array_flip(array_column($similar_cast_genre, 'id'));
    $related = array_values(array_filter($related, fn($item) => !isset($shown[$item['id'] ?? null])));
    if (count($related) > 100) $related = array_slice($related, 0, 100);

    $best_matches = rank_best_matches($subject, $media_type, [
        'collection' => $collection_parts,
        'recommendations' => $recommended,
        'keywords' => array_slice($fetched['discover_keywords']['results'] ?? [], 0, 20),
        'similar' => $similar,
        'director' => array_slice($director_pool, 0, 12),
        'cast' => array_slice($cast_pool, 0, 40),
        'genre_era' => array_slice($fetched['discover_genre']['results'] ?? [], 0, 20),
    ], [
        'genre_ids' => $genre_ids,
        'year' => $subject_year,
        'language' => $language,
        'cast_share' => $cast_share,
        'director_ids' => $director_ids,
    ], 10);

    // Thematic shelf: gather each keyword bucket back out of the round.
    $keyword_names = concept_anchor_names();
    foreach ($keywords as $keyword) {
        if (!empty($keyword['id'])) $keyword_names[(int) $keyword['id']] = $keyword['name'] ?? '';
    }
    $buckets = [];
    foreach ($fetched as $key => $data) {
        if (!$data || strpos($key, 'kw:') !== 0) continue;
        [, $media, $keyword_id] = explode(':', $key);
        $buckets[] = [
            'media' => $media,
            'name' => $keyword_names[(int) $keyword_id] ?? '',
            'total' => $data['total_results'] ?? count($data['results'] ?? []),
            'items' => array_slice($data['results'] ?? [], 0, 20),
        ];
    }
    // Anything already ranked in the closest-10 shelf is skipped, so the two
    // shelves complement rather than repeat each other.
    $exclude = array_flip(array_column($best_matches, 'id'));
    $thematic = rank_thematic_matches($subject, $media_type, $buckets, $keywords, $exclude, 18);

    return [
        'id' => $id,
        'title' => $title,
        'name' => $title,
        'description' => $description,
        'imdb' => $imdb,
        'genres' => $genres,
        'genre_map' => $genre_map,
        'watch_url' => $watch_url,
        'director' => $director['name'] ?? '',
        'best_matches_length' => count($best_matches),
        'thematic_length' => count($thematic),
        'thematic' => $thematic,
        'similar_cast_genre_length' => count($similar_cast_genre),
        'similar_length' => count($similar),
        'related_length' => count($related),
        'best_matches' => $best_matches,
        'similar_cast_genre' => array_values($similar_cast_genre),
        'similar' => array_values($similar),
        'related' => array_values($related),
    ];
}

function find_movie_recommendations($movie, $locale) {
    return build_recommendations($movie, $locale, 'movie');
}

function find_show_recommendations($show, $locale) {
    return build_recommendations($show, $locale, 'tv');
}

function find_movie_recommendations_by_id($id, $locale) {
    $movie = tmdb_title_bundle('movie', $id);
    if (!$movie) return null;
    return find_movie_recommendations($movie, $locale);
}

function find_show_recommendations_by_id($id, $locale) {
    $show = tmdb_title_bundle('tv', $id);
    if (!$show) return null;
    return find_show_recommendations($show, $locale);
}

/** The TMDB id a typed title means, or null when nothing matches. */
function find_title_id($type, $name) {
    $match = pick_search_match($type === 'tv' ? find_shows($name) : find_movies($name), $name);
    return !empty($match['id']) ? (int) $match['id'] : null;
}

/**
 * Everything a results page needs, from a title's tmdb_title_bundle().
 * Popular and top-rated lists do not load here: they say nothing about the
 * title being searched for, so they live on the home page instead.
 */
function get_recommendations_page($type, $subject, $locale = 'US') {
    if (!$subject) return null;

    $recommendations = build_recommendations($subject, $locale, $type);
    if (!$recommendations) return null;

    $genre_map = $recommendations['genre_map'];
    $recommendations['subject'] = $subject;
    $recommendations['backdrop'] = tmdb_backdrop($subject);
    $recommendations['poster'] = tmdb_poster($subject);
    $recommendations['year'] = tmdb_year($subject);
    $recommendations['rating'] = tmdb_rating($subject);
    $recommendations['genre_names'] = tmdb_genre_names($subject, $genre_map, 4);

    return $recommendations;
}

/**
 * The home page's browse shelves: popular and top rated for both media types,
 * plus both genre maps, fetched as a single parallel batch.
 */
function get_home_lists() {
    $data = tmdb_fetch_multi([
        'popular_movies' => '/movie/popular',
        'top_rated_movies' => '/movie/top_rated',
        'popular_shows' => '/tv/popular',
        'top_rated_shows' => '/tv/top_rated',
        'movie_genres' => '/genre/movie/list',
        'tv_genres' => '/genre/tv/list',
    ], [
        'popular_movies' => 21600, 'top_rated_movies' => 21600,
        'popular_shows' => 21600, 'top_rated_shows' => 21600,
        'movie_genres' => 604800, 'tv_genres' => 604800,
    ]);

    $list = function ($key) use ($data) {
        $items = $data[$key]['results'] ?? [];
        $items = array_values(array_filter($items, 'tmdb_has_artwork'));
        return array_slice($items, 0, 18);
    };
    $map = function ($key) use ($data) {
        $out = [];
        foreach ($data[$key]['genres'] ?? [] as $genre) {
            if (isset($genre['id'], $genre['name'])) $out[$genre['id']] = $genre['name'];
        }
        return $out;
    };

    return [
        'popular_movies' => $list('popular_movies'),
        'top_rated_movies' => $list('top_rated_movies'),
        'popular_shows' => $list('popular_shows'),
        'top_rated_shows' => $list('top_rated_shows'),
        'movie_genres' => $map('movie_genres'),
        'tv_genres' => $map('tv_genres'),
    ];
}

// ---------------------------------------------------------------------------
// General lists
// ---------------------------------------------------------------------------

function find_popular_shows() {
    $data = tmdb_fetch("/tv/popular", 21600);
    return array_slice($data['results'] ?? [], 0, 20);
}

function find_top_rated_shows() {
    $data = tmdb_fetch("/tv/top_rated", 21600);
    return array_slice($data['results'] ?? [], 0, 20);
}

function find_latest_show() {
    return tmdb_fetch("/tv/latest", 3600) ?? [];
}

function find_popular_movies() {
    $data = tmdb_fetch("/movie/popular", 21600);
    return array_slice($data['results'] ?? [], 0, 20);
}

function find_top_rated_movies() {
    $data = tmdb_fetch("/movie/top_rated", 21600);
    return array_slice($data['results'] ?? [], 0, 20);
}

function find_latest_movie() {
    return tmdb_fetch("/movie/latest", 3600) ?? [];
}
