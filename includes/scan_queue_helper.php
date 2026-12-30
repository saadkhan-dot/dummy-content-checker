<?php
/**
 * Runs at most SCAN_SLOTS scans at once. Other workers wait here for a free slot.
 *
 * A slot is a locked file, so the system frees it when a worker ends or crashes.
 */

if (!defined('SCAN_SLOTS')) {
    define('SCAN_SLOTS', 5);
}

function takeScanSlot(): bool {
    for ($i = 1; $i <= SCAN_SLOTS; $i++) {
        $file = @fopen(LOCK_DIR . "/scan_slot_{$i}.lock", 'c');
        if ($file && flock($file, LOCK_EX | LOCK_NB)) {
            $GLOBALS['_scan_slot'] = $file;
            return true;
        }
        if ($file) {
            fclose($file);
        }
    }
    return false;
}

function releaseScanSlot(): void {
    if (!empty($GLOBALS['_scan_slot'])) {
        flock($GLOBALS['_scan_slot'], LOCK_UN);
        fclose($GLOBALS['_scan_slot']);
        $GLOBALS['_scan_slot'] = null;
    }
}

/**
 * Wait until this scan may run, then set its status to $next.
 * A paused scan gives its slot back, so it does not hold up the others.
 *
 * @return string 'ok', or 'abort' when the scan was stopped or deleted
 */
function waitForScanSlot(string $projectId, string $next): string {
    while (true) {
        $res = loadProjectResult($projectId);
        $status = $res['ok'] ? ($res['data']['status'] ?? null) : null;
        if (!$res['ok'] || in_array($status, ['failed', 'deleted'], true)) {
            releaseScanSlot();
            return 'abort';
        }
        if ($status === 'paused') {
            releaseScanSlot();
        } else {
            $ready = !empty($GLOBALS['_scan_slot']) || takeScanSlot();
            $wanted = $ready ? $next : 'queued';
            if ($status !== $wanted) {
                // Do not overwrite a pause that arrived after the read above.
                $saved = updateProject($projectId, function ($project) use ($status, $wanted) {
                    if (($project['status'] ?? null) !== $status) {
                        return null;
                    }
                    $project['status'] = $wanted;
                    $project['updated_at'] = date('Y-m-d H:i:s');
                    return $project;
                });
                if (!$saved['ok'] || empty($saved['changed'])) {
                    usleep(200000);
                    continue;
                }
                logMessage($projectId, 'INFO', $ready ? 'Scan is running' : 'Waiting for another scan to finish');
            }
            if ($ready) {
                return 'ok';
            }
        }
        maybeUpdateHeartbeat($projectId, false);
        sleep(1);
    }
}
