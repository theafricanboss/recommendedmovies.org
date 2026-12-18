<?php
/**
 * Shown for any address that does not exist (ErrorDocument in .htaccess,
 * router.php locally), including the blocked files, so nothing hints that
 * they are there. Same look as the "nothing found" search page.
 */
require __DIR__ . '/inc/functions.php';

echo_error(
    "That page doesn't exist or has moved. Search for a movie or show instead.",
    404,
    'Page not found',
    'Page not found'
);
