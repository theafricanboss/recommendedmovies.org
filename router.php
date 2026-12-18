<?php
/**
 * Router for PHP's built-in development server, which ignores .htaccess.
 * Mirrors the .htaccess rules so local URLs behave like production:
 *
 *   php -S localhost:8090 router.php
 *
 * Without it the built-in server answers every unknown path, such as
 * /movie/27205-inception, with index.php. Apache never uses this file.
 */
if (PHP_SAPI !== 'cli-server') {
    require __DIR__ . '/404.php';
    exit;
}

chdir(__DIR__);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

// Same files .htaccess keeps off the web.
if (preg_match('#^/\.(?!well-known(/|$))#', $path)
    || preg_match('#^/(vendor|inc)(/|$)#', $path)
    || preg_match('#^/(composer\.(json|lock)|README\.md|router\.php)$#', $path)
    || preg_match('#^/assets/(cgptlogo|cgptlogo-flat|oailogo)\.png$#', $path)) {
    require __DIR__ . '/404.php';
    return true;
}

// Clean title URLs: /movie/27205-inception, /tv/1396-breaking-bad
if (preg_match('#^/(movie|tv)/([0-9]+)(-[^/]*)?/?$#', $path, $m)) {
    $_GET = array_merge($_GET, ['t' => $m[1], 'id' => $m[2]]);
    require __DIR__ . '/search.php';
    return true;
}

if ($path === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    return true;
}

// Root-level icon requests served from /assets.
$aliases = [
    '/favicon.ico' => ['assets/favicon.ico', 'image/x-icon'],
    '/apple-touch-icon.png' => ['assets/apple-touch-icon.png', 'image/png'],
    '/apple-touch-icon-precomposed.png' => ['assets/apple-touch-icon.png', 'image/png'],
    '/site.webmanifest' => ['assets/site.webmanifest', 'application/manifest+json'],
];
if (isset($aliases[$path])) {
    header('Content-Type: ' . $aliases[$path][1]);
    readfile(__DIR__ . '/' . $aliases[$path][0]);
    return true;
}

// Real files (pages, CSS, images, robots.txt…) are served as usual.
if ($path === '/' || is_file(__DIR__ . $path)) {
    return false;
}

// Anything else is a real 404 (same page Apache shows), not the home page.
require __DIR__ . '/404.php';
return true;
