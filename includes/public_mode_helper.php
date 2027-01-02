<?php
/**
 * Public mode (APP_PUBLIC=1): no password.
 *
 * Because anyone can then open the site, each browser sees only its own scans, and scans are limited.
 */

/** Scans that may be unfinished at once. The worker runs SCAN_SLOTS of them; the rest wait. */
const PUBLIC_MAX_ACTIVE = 20;
const PUBLIC_MAX_PER_HOUR = 100;

function isPublicMode(): bool {
    return getenv('APP_PUBLIC') === '1';
}

/**
 * Address of the always-on page (APP_FRONTEND_URL), or ''.
 * This server sleeps when idle on a free plan, so the page is hosted apart from it.
 */
function publicFrontendUrl(): string {
    $url = rtrim((string)getenv('APP_FRONTEND_URL'), '/');
    return isPublicMode() && preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#i', $url) ? $url : '';
}

/** Lets only that page call the API from another address. */
function sendFrontendCorsHeaders(): void {
    $frontend = publicFrontendUrl();
    header('Vary: Origin');
    if ($frontend !== '' && ($_SERVER['HTTP_ORIGIN'] ?? '') === $frontend) {
        header('Access-Control-Allow-Origin: ' . $frontend);
        header('Access-Control-Allow-Methods: GET, POST');
        header('Access-Control-Allow-Headers: X-Checker-Visitor');
        header('Access-Control-Expose-Headers: Content-Disposition');
        header('Access-Control-Max-Age: 600');
    }
}

/**
 * Random id for this browser. The always-on page sends it as a header, because browsers
 * block its cookies here; otherwise it is a cookie that scripts and other sites cannot use.
 */
function publicVisitorId(): string {
    static $id = null;
    if ($id === null) {
        $sent = $_SERVER['HTTP_X_CHECKER_VISITOR'] ?? '';
        if (is_string($sent) && preg_match('/^[a-f0-9]{32}$/', $sent)) {
            return $id = $sent;
        }
        $id = $_COOKIE['checker_visitor'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) {
            $id = bin2hex(random_bytes(16));
        }
        setcookie('checker_visitor', $id, [
            'expires' => time() + 30 * 86400,
            'path' => '/',
            'secure' => ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || !empty($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    return $id;
}

function publicOwnsProject(?array $project): bool {
    return $project !== null && hash_equals((string)($project['owner'] ?? ''), hash('sha256', publicVisitorId()));
}

/** Reason a new scan cannot start now, or '' after counting it. */
function publicScanBlocked(string $dataDir, int $active): string {
    if ($active >= PUBLIC_MAX_ACTIVE) {
        return 'Too many scans are waiting. Please try again in a few minutes.';
    }
    $file = fopen($dataDir . '/public_scans.json', 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        return 'The scan could not start. Please try again.';
    }
    $times = json_decode((string)stream_get_contents($file), true);
    $times = array_values(array_filter(is_array($times) ? $times : [], function ($t) {
        return $t > time() - 3600;
    }));
    $blocked = count($times) >= PUBLIC_MAX_PER_HOUR;
    if (!$blocked) {
        $times[] = time();
        ftruncate($file, 0);
        rewind($file);
        fwrite($file, (string)json_encode($times));
        fflush($file);
    }
    flock($file, LOCK_UN);
    fclose($file);
    return $blocked ? 'The hourly scan limit was reached. Please try again later.' : '';
}
