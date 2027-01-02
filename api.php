<?php
/**
 * Lorem Ipsum Checker API - Fixed Version with Debugging
 * Non-blocking API with support for multiple concurrent projects
 */

// Error handling - catch all errors before headers
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Start output buffering to catch any errors
ob_start();

try {
    require_once __DIR__ . '/includes/auth_helper.php';
    sendFrontendCorsHeaders();

    // The always-on page asks this until the server has woken up.
    if (($_GET['action'] ?? '') === 'ping') {
        ob_end_clean();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo '{"success":true}';
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'OPTIONS') {
        requireHttpBasicAuth(true);
    }

    require_once __DIR__ . '/includes/storage_helper.php';
    require_once __DIR__ . '/includes/sitemap_helper.php';
    require_once __DIR__ . '/includes/dummy_content_helper.php';
    require_once __DIR__ . '/includes/wordpress_helper.php';
    require_once __DIR__ . '/includes/form_name_helper.php';

    // Initialize configurable persistent data directories (APP_DATA_DIR or ./data)
    initAppDataDirectories(__DIR__);

    // Load configuration (make it optional)
    $config = [];
    if (file_exists(__DIR__ . '/config.php')) {
        $config = @include __DIR__ . '/config.php';
        if (!is_array($config)) {
            $config = [];
        }
    }

    // Clean output buffer
    ob_end_clean();

    // Now set headers (no wildcard CORS headers; see sendFrontendCorsHeaders)
    header('Content-Type: application/json');

    // Handle OPTIONS requests without running actions
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        header('Allow: GET, POST, DELETE');
        exit(0);
    }

    // Route the request
    $action = $_GET['action'] ?? $_POST['action'] ?? 'list';

    // In public mode, a scan can only be opened or changed by the browser that started it.
    if (isPublicMode() && !in_array($action, ['start', 'list'], true)) {
        $requested = $_POST['project_id'] ?? $_GET['project_id'] ?? null;
        $sameId = !isset($_POST['project_id'], $_GET['project_id']) || $_POST['project_id'] === $_GET['project_id'];
        if (!$sameId || !isValidProjectId($requested) || !publicOwnsProject(loadProject($requested) ?: null)) {
            respondError('Project not found', 404);
        }
    }

    switch ($action) {
        case 'forms':
            handleForms();
            break;
        case 'start':
            handleStart();
            break;
        case 'recheck':
            handleRecheck();
            break;
        case 'status':
            handleStatus();
            break;
        case 'list':
            handleList();
            break;
        case 'delete':
            handleDelete();
            break;
        case 'pause':
            handlePause();
            break;
        case 'resume':
            handleResume();
            break;
        case 'export':
            handleExport();
            break;
        case 'download_sitemap':
            handleDownloadSitemap();
            break;
        case 'logs':
            handleLogs();
            break;
        default:
            respondError('Invalid action', 400);
    }
} catch (Exception $e) {
    // Clean any output
    if (ob_get_level()) ob_end_clean();

    // Send JSON error
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
    exit;
}

/**
 * Start a new Lorem Ipsum check (non-blocking)
 */
function handleStart() {
    $projectName = $_POST['project_name'] ?? '';
    $websiteUrl = $_POST['website_url'] ?? null;
    $useSitemap = ($_POST['use_sitemap'] ?? 'auto') === 'auto';
    $sitemapUrl = $_POST['sitemap_url'] ?? null;
    $wpKey = trim((string)($_POST['wp_key'] ?? ''));
    $requestedProjectId = $_POST['project_id'] ?? null;
    if ($requestedProjectId === '' || isPublicMode()) {
        $requestedProjectId = null;
    }

    if (!$websiteUrl) {
        respondError('Website URL is required', 400);
    }

    // Default project name to domain if empty
    if (empty($projectName)) {
        $parsedUrl = parse_url($websiteUrl);
        $projectName = ($parsedUrl['host'] ?? 'Domain') . ' Audit';
    }

    if ($wpKey !== '' && !preg_match(WP_KEY_PATTERN, $wpKey)) {
        respondError('That connection key is not complete. Copy it again from Tools > Dummy Content in WordPress.', 400);
    }

    // Validate URL syntax and basic SSRF safety before queuing background scan
    if (!filter_var($websiteUrl, FILTER_VALIDATE_URL)) {
        respondError('Invalid website URL', 400);
    }

    $safeUrl = validateSafeRemoteUrl($websiteUrl, ['skip_dns' => true]);
    if (!$safeUrl['ok']) {
        respondError('Invalid or restricted website URL: ' . $safeUrl['error'], 400);
    }

    if ($sitemapUrl !== null && trim((string)$sitemapUrl) !== '') {
        $safeSitemap = validateSafeRemoteUrl($sitemapUrl, [
            'skip_dns' => true,
            'base_url' => $websiteUrl,
            'scope_base_url' => $websiteUrl,
        ]);
        if (!$safeSitemap['ok']) {
            respondError('Invalid or restricted sitemap URL: ' . $safeSitemap['error'], 400);
        }
        $sitemapUrl = $safeSitemap['url'];
    } else {
        $sitemapUrl = null;
    }

    launchScan($websiteUrl, $projectName, $sitemapUrl, $useSitemap, $requestedProjectId, $wpKey);
}

/**
 * Check a saved website again, with the same settings and connection.
 */
function handleRecheck() {
    $projectId = $_POST['project_id'] ?? null;
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }
    $project = loadProject($projectId);
    if (!$project) {
        respondError('Project not found', 404);
    }
    launchScan(
        $project['website_url'],
        $project['project_name'] ?? 'Unnamed Project',
        $project['sitemap_url'] ?? null,
        $project['use_sitemap'] ?? true,
        $projectId,
        (string)($project['wp_key'] ?? '')
    );
}

function launchScan($websiteUrl, $projectName, $sitemapUrl, $useSitemap, $requestedProjectId, string $wpKey) {
    if (isPublicMode()) {
        $active = 0;
        foreach (glob(PROJECTS_DIR . '/*.json') ?: [] as $file) {
            $id = basename($file, '.json');
            if (isValidProjectId($id) && in_array(loadProject($id)['status'] ?? null, ACTIVE_SCAN_STATUSES, true)) {
                recoverStaleProjectIfNeeded($id);
                $active += in_array(loadProject($id)['status'] ?? null, ACTIVE_SCAN_STATUSES, true) ? 1 : 0;
            }
        }
        $blocked = publicScanBlocked(DATA_DIR, $active);
        if ($blocked !== '') {
            respondError($blocked, 429);
        }
    }

    $created = createProjectIfNoDuplicate(
        $websiteUrl,
        $projectName,
        $sitemapUrl,
        $useSitemap,
        $requestedProjectId,
        function ($url) {
            return normalizeUrl($url, $url);
        }
    );

    if (!$created['ok']) {
        respondError($created['error'], $created['code']);
    }

    $projectId = $created['project_id'];
    if ($wpKey !== '' || isPublicMode()) {
        $saved = updateProject($projectId, function ($proj) use ($wpKey) {
            if ($wpKey !== '') {
                $proj['wp_key'] = $wpKey;
            }
            if (isPublicMode()) {
                $proj['owner'] = hash('sha256', publicVisitorId());
            }
            return $proj;
        });
        if (!$saved['ok']) {
            respondError('Failed to save the scan settings', 500);
        }
    }
    logMessage($projectId, 'INFO', "Project '{$projectName}' created for: {$websiteUrl}");

    // Start background processing (non-blocking)
    $workerStarted = startBackgroundProcess($projectId);
    if (!$workerStarted) {
        updateProject($projectId, function ($proj) {
            $proj['status'] = 'failed';
            $proj['error'] = 'Failed to start background worker';
            $proj['updated_at'] = date('Y-m-d H:i:s');
            return $proj;
        });
        logMessage($projectId, 'ERROR', 'Failed to start background worker');
        respondError('Failed to start background worker', 500);
    }

    respondSuccess([
        'project_id' => $projectId,
        'status' => 'initializing',
        'message' => 'Project created and processing started in background',
        'worker_started' => $workerStarted
    ]);
}

/**
 * Get project status
 */
function handleStatus() {
    $projectId = $_GET['project_id'] ?? null;

    if (!$projectId) {
        respondError('Project ID is required', 400);
    }
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }

    recoverStaleProjectIfNeeded($projectId);
    $projectRes = loadProjectResult($projectId);

    if (!$projectRes['ok']) {
        if ($projectRes['status'] === 'missing') {
            respondError('Project not found', 404);
        }
        respondError('Failed to load project data', 500);
    }
    $project = $projectRes['data'];

    // The connection key stays on the server.
    $project['wp_connected'] = !empty($project['wp_key']);
    unset($project['wp_key'], $project['owner']);

    // Load recent logs
    $logs = loadRecentLogs($projectId, 20);

    respondSuccess([
        'project' => $project,
        'logs' => $logs
    ]);
}

/**
 * Forms found by a scan, with name suggestions
 */
function handleForms() {
    $projectId = $_GET['project_id'] ?? null;
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }
    recoverStaleProjectIfNeeded($projectId);
    $project = loadProject($projectId);
    if (!$project) {
        respondError('Project not found', 404);
    }
    $results = $project['results'] ?? [];
    $progress = $project['progress'] ?? [];
    respondSuccess([
        'status' => $project['status'],
        'website_url' => $project['website_url'],
        'error' => $project['error'] ?? null,
        'pages_checked' => count($results),
        'pages_missed' => (int)($progress['errors'] ?? 0) + (int)($progress['cf_blocked'] ?? 0) + (int)($progress['js_rendered'] ?? 0),
        'forms' => groupForms($results),
    ]);
}

/**
 * List all projects
 */
function handleList() {
    $files = glob(PROJECTS_DIR . '/*.json');
    $projects = [];

    if ($files) {
        foreach ($files as $file) {
            $projectId = basename($file, '.json');
            if (!isValidProjectId($projectId)) {
                continue;
            }
            $data = loadProject($projectId);
            if ($data && in_array($data['status'] ?? null, ACTIVE_SCAN_STATUSES, true)) {
                $recovery = recoverStaleProjectIfNeeded($projectId);
                if (!empty($recovery['project'])) {
                    $data = $recovery['project'];
                }
            }
            if ($data && (!isPublicMode() || publicOwnsProject($data))) {
                // Only include summary data
                $projects[] = [
                    'id' => $data['id'],
                    'project_name' => $data['project_name'] ?? 'Unnamed Project',
                    'website_url' => $data['website_url'],
                    'status' => $data['status'],
                    'created_at' => $data['created_at'],
                    'updated_at' => $data['updated_at'],
                    'wp_connected' => !empty($data['wp_key']),
                    'wp_report' => $data['wp_report'] ?? null,
                    'error' => $data['error'] ?? null,
                    'progress' => $data['progress']
                ];
            }
        }
    }

    // Sort by created_at desc
    usort($projects, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });

    respondSuccess(['projects' => $projects]);
}

/**
 * Delete a project
 */
function handleDelete() {
    $projectId = $_POST['project_id'] ?? $_GET['project_id'] ?? null;

    if (!$projectId) {
        respondError('Project ID is required', 400);
    }
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }

    $deleted = deleteProjectSafely($projectId);
    if (!$deleted['ok']) {
        respondError($deleted['error'], $deleted['code']);
    }

    respondSuccess(['message' => 'Project deleted successfully']);
}

/**
 * Pause a project
 */
function handlePause() {
    $projectId = $_POST['project_id'] ?? $_GET['project_id'] ?? null;
    if (!$projectId) respondError('Project ID is required');
    if (!isValidProjectId($projectId)) respondError('Invalid project ID', 400);

    recoverStaleProjectIfNeeded($projectId);

    $update = updateProject($projectId, function ($project, &$abortReason) {
        if (in_array($project['status'] ?? null, ['completed', 'failed', 'paused'], true)) {
            $abortReason = 'Project cannot be paused in current state';
            return null;
        }
        $project['status'] = 'paused';
        $project['updated_at'] = date('Y-m-d H:i:s');
        return $project;
    });

    if (!$update['ok']) {
        if ($update['status'] === 'missing') {
            respondError('Project not found');
        }
        if ($update['status'] === 'aborted') {
            respondError($update['error']);
        }
        respondError('Failed to update project state', 500);
    }

    logMessage($projectId, 'WARNING', 'Process paused by user');
    respondSuccess(['message' => 'Project paused']);
}

/**
 * Resume a project
 */
function handleResume() {
    $projectId = $_POST['project_id'] ?? $_GET['project_id'] ?? null;
    if (!$projectId) respondError('Project ID is required');
    if (!isValidProjectId($projectId)) respondError('Invalid project ID', 400);

    recoverStaleProjectIfNeeded($projectId);

    $currentRes = loadProjectResult($projectId);
    if (!$currentRes['ok']) {
        if ($currentRes['status'] === 'missing') {
            respondError('Project not found');
        }
        respondError('Failed to load project data', 500);
    }

    if (($currentRes['data']['status'] ?? null) === 'paused' && !isWorkerLockHeld($projectId)) {
        updateProject($projectId, function ($project) {
            if (($project['status'] ?? null) !== 'paused') {
                return null;
            }
            $nowStr = date('Y-m-d H:i:s');
            $project['status'] = 'failed';
            $project['error'] = 'Worker process is no longer running; scan cannot be resumed and can be restarted.';
            $project['recovered_at'] = $nowStr;
            $project['updated_at'] = $nowStr;
            return $project;
        });
        respondError('Worker process is no longer running; scan marked as failed', 409);
    }

    $update = updateProject($projectId, function ($project, &$abortReason) {
        if (($project['status'] ?? null) !== 'paused') {
            $abortReason = 'Project is not in a paused state';
            return null;
        }
        $nowStr = date('Y-m-d H:i:s');
        $project['status'] = 'checking'; // Resume to checking state
        $project['heartbeat_at'] = $nowStr;
        $project['updated_at'] = $nowStr;
        return $project;
    });

    if (!$update['ok']) {
        if ($update['status'] === 'missing') {
            respondError('Project not found');
        }
        if ($update['status'] === 'aborted') {
            respondError($update['error']);
        }
        respondError('Failed to update project state', 500);
    }

    logMessage($projectId, 'SUCCESS', 'Process resumed by user');
    respondSuccess(['message' => 'Project resumed']);
}

/**
 * Export results
 */
function handleExport() {
    $projectId = $_GET['project_id'] ?? null;
    $format = $_GET['format'] ?? 'csv';

    if (!$projectId) {
        respondError('Project ID is required', 400);
    }
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }

    $projectRes = loadProjectResult($projectId);

    if (!$projectRes['ok']) {
        if ($projectRes['status'] === 'missing') {
            respondError('Project not found', 404);
        }
        respondError('Failed to load project data', 500);
    }
    $project = $projectRes['data'];

    if ($format === 'csv') {
        exportToCsv($project);
    } else if ($format === 'json') {
        $safeName = preg_replace('/[^a-zA-Z0-9]/', '_', $project['project_name'] ?? $project['id']);
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $safeName . '_results.json"');
        echo json_encode($project['results'], JSON_PRETTY_PRINT);
        exit;
    } else {
        respondError('Invalid format', 400);
    }
}

/**
 * Download generated sitemap
 */
function handleDownloadSitemap() {
    $projectId = $_GET['project_id'] ?? null;

    if (!$projectId) {
        respondError('Project ID is required', 400);
    }
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }

    $projectRes = loadProjectResult($projectId);

    if (!$projectRes['ok']) {
        if ($projectRes['status'] === 'missing') {
            respondError('Sitemap not found for this project', 404);
        }
        respondError('Failed to load project data', 500);
    }
    $project = $projectRes['data'];

    if (!isset($project['output_sitemap']) || !storageIsSafeFilename($project['output_sitemap'])) {
        respondError('Sitemap not found for this project', 404);
    }

    $sitemapFile = SITEMAPS_DIR . '/' . $project['output_sitemap'];

    if (!file_exists($sitemapFile) || !storagePathWithinDir(SITEMAPS_DIR, $sitemapFile)) {
        respondError('Sitemap file does not exist on disk', 404);
    }

    $safeName = preg_replace('/[^a-zA-Z0-9]/', '_', $project['project_name'] ?? $project['id']);
    header('Content-Type: application/xml');
    header('Content-Disposition: attachment; filename="' . $safeName . '_sitemap.xml"');
    readfile($sitemapFile);
    exit;
}

/**
 * Get project logs
 */
function handleLogs() {
    $projectId = $_GET['project_id'] ?? null;
    $limit = (int)($_GET['limit'] ?? 50);

    if (!$projectId) {
        respondError('Project ID is required', 400);
    }
    if (!isValidProjectId($projectId)) {
        respondError('Invalid project ID', 400);
    }

    $logs = loadRecentLogs($projectId, $limit);

    respondSuccess(['logs' => $logs]);
}

/**
 * Start the worker using the PHP runtime that serves this project.
 */
function startBackgroundProcess($projectId) {
    // Keep the site's CLI and web runtimes aligned. When running under Apache mod_php,
    // PHP_BINARY points to apache2 rather than the PHP CLI binary, so resolve CLI php explicitly.
    $cliCandidates = [];
    if (PHP_OS_FAMILY !== 'Windows') {
        $cliCandidates[] = '/usr/bin/php83';
        $cliCandidates[] = '/usr/local/bin/php';
        $cliCandidates[] = '/usr/bin/php';
    }
    if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
        $cliCandidates[] = rtrim(PHP_BINDIR, "/\\") . (PHP_OS_FAMILY === 'Windows' ? '\\php.exe' : '/php');
    }
    $phpBinary = PHP_BINARY;
    if (stripos(basename((string)$phpBinary), 'php') !== 0) {
        foreach ($cliCandidates as $candidate) {
            if (file_exists($candidate) && is_executable($candidate)) {
                $phpBinary = $candidate;
                break;
            }
        }
    } elseif (PHP_OS_FAMILY !== 'Windows' && file_exists('/usr/bin/php83')) {
        $phpBinary = '/usr/bin/php83';
    }

    // Worker script path
    $workerScript = __DIR__ . '/worker.php';

    // Log the command for debugging
    logMessage($projectId, 'INFO', "PHP Binary: {$phpBinary}");
    logMessage($projectId, 'INFO', "Worker Script: {$workerScript}");

    // Check if PHP binary exists
    if (!file_exists($phpBinary)) {
        logMessage($projectId, 'ERROR', 'PHP binary not found at: ' . $phpBinary);
        return false;
    }

    // Check if worker script exists
    if (!file_exists($workerScript)) {
        logMessage($projectId, 'ERROR', 'Worker script not found at: ' . $workerScript);
        return false;
    }

    // Make sure worker is executable
    @chmod($workerScript, 0755);

    $logFile = LOGS_DIR . '/' . $projectId . '_worker.log';
    if (PHP_OS_FAMILY === 'Windows') {
        // XAMPP and the PHP development server run on Windows, where nohup is
        // unavailable. `start` detaches the worker so the HTTP response returns.
        $command = 'start "" /B ' . escapeshellarg($phpBinary) . ' '
            . escapeshellarg($workerScript) . ' ' . escapeshellarg($projectId)
            . ' > ' . escapeshellarg($logFile) . ' 2>&1';
        logMessage($projectId, 'INFO', 'Starting Windows worker process');
        $process = function_exists('popen') ? @popen($command, 'r') : false;
        if (is_resource($process)) {
            pclose($process);
            $returnVar = 0;
            $output = [];
        } else {
            $returnVar = 1;
            $output = ['Unable to start a detached PHP worker process'];
        }
    } else {
        $command = 'nohup ' . escapeshellarg($phpBinary) . ' '
            . escapeshellarg($workerScript) . ' ' . escapeshellarg($projectId)
            . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
        logMessage($projectId, 'INFO', 'Starting background worker process');
        exec($command, $output, $returnVar);
    }

    if ($returnVar !== 0) {
        logMessage($projectId, 'ERROR', 'Failed to start worker. Return code: ' . $returnVar);
        if (!empty($output)) {
            logMessage($projectId, 'ERROR', 'Output: ' . implode("\n", $output));
        }
        return false;
    }

    logMessage($projectId, 'INFO', 'Background worker command executed successfully');

    // Give the worker a moment to start
    sleep(1);

    // Check if worker actually started by looking for its log
    $workerLog = LOGS_DIR . '/' . $projectId . '.log';
    if (file_exists($workerLog)) {
        $logContent = file_get_contents($workerLog);
        if (strpos($logContent, 'WORKER STARTED') !== false) {
            logMessage($projectId, 'SUCCESS', 'Worker confirmed started');
            return true;
        }
    }

    // If we can't confirm worker started, log it but don't fail
    logMessage($projectId, 'WARNING', 'Could not confirm worker started (log not yet written)');
    return true; // Assume it started anyway
}

/** Scanned text can start with = or +, which a spreadsheet would run as a formula. */
function csvSafeCell($value) {
    $value = (string)$value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

/**
 * Export to CSV
 */
function exportToCsv($project) {
    $safeName = preg_replace('/[^a-zA-Z0-9]/', '_', $project['project_name'] ?? $project['id']);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $safeName . '_results.csv"');

    $output = fopen('php://output', 'w');

    // Write header
    fputcsv($output, ['URL', 'Status', 'Type', 'Found', 'Context', 'Details', 'Checked At'], ',', '"', '');

    // Write data
    if (!empty($project['results'])) {
        foreach ($project['results'] as $result) {
            // One row per finding; pages without findings still get a row.
            $status = $result['status'] === 'lorem_found' ? 'dummy_content' : $result['status'];
            foreach (($result['findings'] ?? []) ?: [[]] as $f) {
                fputcsv($output, array_map('csvSafeCell', [
                    $result['url'],
                    $status,
                    DUMMY_TYPES[$f['type'] ?? ''] ?? '',
                    $f['matched_text'] ?? '',
                    $f['context'] ?? '',
                    $f['reason'] ?? ($result['details'] ?? ''),
                    $result['checked_at'],
                ]), ',', '"', '');
            }
        }
    }

    fclose($output);
    exit;
}

/**
 * Load recent logs
 */
function loadRecentLogs($projectId, $limit = 50) {
    if (!isValidProjectId($projectId)) {
        return [];
    }
    $logFile = projectLogPath($projectId);

    if (!file_exists($logFile)) {
        return [];
    }

    $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) return [];

    $lines = array_reverse($lines);
    $lines = array_slice($lines, 0, $limit);

    $logs = [];
    foreach ($lines as $line) {
        // Parse log line: [timestamp] [level] message
        if (preg_match('/\[(.*?)\]\s*\[(.*?)\]\s*(.*)/', $line, $matches)) {
            $logs[] = [
                'timestamp' => $matches[1],
                'level' => $matches[2],
                'message' => $matches[3]
            ];
        }
    }

    return array_reverse($logs);
}

/**
 * Log message
 */
function logMessage($projectId, $level, $message) {
    if (!isValidProjectId($projectId)) {
        error_log("[api] [{$level}] {$message}");
        return;
    }
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] [{$level}] {$message}\n";

    $logFile = projectLogPath($projectId);
    @file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

/**
 * Send success response
 */
function respondSuccess($data) {
    echo json_encode([
        'success' => true,
        'data' => $data
    ]);
    exit;
}

/**
 * Send error response
 */
function respondError($message, $code = 400) {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'error' => $message
    ]);
    exit;
}
