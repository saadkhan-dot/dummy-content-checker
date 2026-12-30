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

/** Random id for this browser, kept in a cookie that scripts and other sites cannot use. */
function publicVisitorId(): string {
    static $id = null;
    if ($id === null) {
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
