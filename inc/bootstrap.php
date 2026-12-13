<?php
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__));
define('DATA_DIR', APP_DIR . '/data');

$CONFIG  = require APP_DIR . '/config.php';
$POSTERS = require APP_DIR . '/posters.php';
date_default_timezone_set($CONFIG['timezone'] ?? 'America/Toronto');

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('poster_review');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => $https,
    'httponly' => true, 'samesite' => 'Lax',
]);
session_start();

if (!is_dir(DATA_DIR)) { @mkdir(DATA_DIR, 0750, true); }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function is_setup(array $c): bool {
    return $c['reviewer_pin'] !== 'CHANGE-ME' && $c['admin_password'] !== 'CHANGE-ME'
        && strlen($c['reviewer_pin']) >= 4;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function check_csrf(?string $t): bool {
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

function poster_by_id(array $posters, string $id): ?array {
    foreach ($posters as $p) { if ($p['id'] === $id) return $p; }
    return null;
}
// Finds the poster's artwork: the file named in posters.php, or the same name
// with a .jpg, .jpeg or .png ending (so a PNG export works without editing the list).
function poster_file(array $p): ?string {
    static $cache = [];
    $name = basename($p['file']);
    if (array_key_exists($name, $cache)) return $cache[$name];
    $dir = APP_DIR . '/images/posters/';
    $stem = preg_replace('/\.(jpe?g|png)$/i', '', $name);
    foreach ([$name, $stem . '.jpg', $stem . '.jpeg', $stem . '.png', $stem . '.JPG', $stem . '.PNG'] as $try) {
        if (is_file($dir . $try)) return $cache[$name] = $dir . $try;
    }
    return $cache[$name] = null;
}

/* ---- JSON storage with file locking ----
   Files are saved as .php with a guard line, so even if .htaccess is ignored
   the web server runs them (and shows nothing) instead of showing the data. */
const DATA_GUARD = "<?php http_response_code(404); exit; ?>\n";
function data_path(string $name): string { return DATA_DIR . '/' . preg_replace('/\.json$/', '', $name) . '.php'; }
function decode_data(string $raw): array {
    if (strpos($raw, DATA_GUARD) === 0) $raw = substr($raw, strlen(DATA_GUARD));
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function read_json(string $name): array {
    $f = data_path($name);
    if (!is_file($f)) return [];
    $fp = fopen($f, 'r'); if (!$fp) return [];
    flock($fp, LOCK_SH); $raw = stream_get_contents($fp); flock($fp, LOCK_UN); fclose($fp);
    return decode_data((string)$raw);
}
function update_json(string $name, callable $fn): array {
    $f = data_path($name);
    $fp = fopen($f, 'c+'); if (!$fp) throw new RuntimeException('Cannot write data file');
    flock($fp, LOCK_EX);
    $d = $fn(decode_data((string)stream_get_contents($fp)));
    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, DATA_GUARD . json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($fp); flock($fp, LOCK_UN); fclose($fp);
    return $d;
}

/* ---- simple lock-out after repeated wrong PINs / passwords ---- */
function client_key(string $kind): string {
    return $kind . ':' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|poster-review');
}
function is_locked(string $kind): bool {
    $a = read_json('attempts.json'); $k = client_key($kind);
    if (empty($a[$k])) return false;
    return $a[$k]['count'] >= 8 && (time() - $a[$k]['first']) < 900;
}
function record_attempt(string $kind, bool $ok): void {
    $k = client_key($kind);
    update_json('attempts.json', function (array $a) use ($k, $ok) {
        if ($ok) { unset($a[$k]); return $a; }
        if (empty($a[$k]) || (time() - $a[$k]['first']) >= 900) { $a[$k] = ['count' => 0, 'first' => time()]; }
        $a[$k]['count']++;
        return $a;
    });
}

/* Size of the poster image and whether it is landscape (wider than tall). */
function poster_shape(array $p): array {
    $f = poster_file($p);
    $s = $f ? @getimagesize($f) : false;
    if (!$s) return ['landscape' => false, 'tw' => 700, 'th' => 933];
    $land = $s[0] > $s[1];
    $tw = thumb_width($land);
    return ['landscape' => $land, 'tw' => $tw, 'th' => (int)round($s[1] * $tw / $s[0])];
}
function thumb_width(bool $landscape): int { return $landscape ? 1300 : 700; }

function status_label(string $s): string {
    return ['approved' => 'Approved', 'changes' => 'Needs changes'][$s] ?? 'Not reviewed yet';
}
