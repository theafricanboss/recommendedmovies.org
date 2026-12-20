<?php
/**
 * Live visitor count for the badge at the bottom left of every page.
 *
 * Each open page pings this address (see inc/footer.php). Every ping is
 * counted, bots included, but one visitor counts once however many pages they
 * open. Answers {"count": n}, or {"count": null} when the number is below
 * PRESENCE_MIN or the file cannot be used, which keeps the badge hidden.
 * Answers {"busy": true} when another ping holds the file: waiting in line
 * would tie up PHP processes, so the page keeps the number it has.
 *
 * No database: one small JSON file in ../storage, outside the web root and the
 * repository. It holds no IP addresses, only keyed hashes and last-seen times.
 * Deliberately does not load inc/functions.php: this runs often, so it stays
 * free of Composer and .env work.
 */
const PRESENCE_WINDOW = 1800;   // seconds a visitor stays counted: 30 minutes
const PRESENCE_MIN = 5;         // smallest number the badge shows
const PRESENCE_KEY_TTL = 86400; // the hashing key is replaced daily
const PRESENCE_MAX = 20000;     // cap on stored visitors, bounds the file size

ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Robots-Tag: noindex');

/** Record this visitor. Returns how many were seen, null on error, false if busy. */
function presence_ping($file, $visitor, $now) {
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $handle = @fopen($file, 'c+');
    if (!$handle) return null;
    // Exclusive lock: simultaneous pings must not overwrite each other.
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return false;
    }

    $data = json_decode((string) stream_get_contents($handle), true);
    if (!is_array($data) || empty($data['key']) || !is_array($data['seen'] ?? null)) {
        $data = ['key' => bin2hex(random_bytes(32)), 'since' => $now, 'old_key' => null, 'seen' => []];
    }

    if ($now - $data['since'] >= PRESENCE_KEY_TTL) {
        $data['old_key'] = $data['key'];
        $data['key'] = bin2hex(random_bytes(32));
        $data['since'] = $now;
    }
    // Just after a key change, swap the visitor's old hash for the new one so
    // nobody is counted twice. Once the window has passed, forget the old key.
    if ($data['old_key'] !== null) {
        unset($data['seen'][presence_hash($visitor, $data['old_key'])]);
        if ($now - $data['since'] > PRESENCE_WINDOW) $data['old_key'] = null;
    }

    $data['seen'][presence_hash($visitor, $data['key'])] = $now;
    $data['seen'] = array_filter($data['seen'], function ($time) use ($now) {
        return $now - $time < PRESENCE_WINDOW;
    });
    if (count($data['seen']) > PRESENCE_MAX) {
        arsort($data['seen']);
        $data['seen'] = array_slice($data['seen'], 0, PRESENCE_MAX, true);
    }

    rewind($handle);
    ftruncate($handle, 0);
    $saved = fwrite($handle, json_encode($data));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return $saved ? count($data['seen']) : null;
}

// The "v" prefix keeps an all-digit hash from becoming an integer array key,
// which array_slice and JSON would treat differently.
function presence_hash($visitor, $key) {
    return 'v' . substr(hash_hmac('sha256', $visitor, $key), 0, 20);
}

// Behind Cloudflare, REMOTE_ADDR is Cloudflare's own address.
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
$visitor = $ip . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '');
$count = presence_ping(dirname(__DIR__) . '/storage/presence.json', $visitor, time());

if ($count === false) {
    echo json_encode(['busy' => true]);
    exit;
}
echo json_encode(['count' => $count !== null && $count >= PRESENCE_MIN ? $count : null]);
