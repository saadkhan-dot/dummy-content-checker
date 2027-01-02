<?php
/**
 * Authenticated entrypoint serving index.html behind fail-closed Basic Auth.
 */
require_once __DIR__ . '/includes/auth_helper.php';
requireHttpBasicAuth(false);

// Send visitors of the old address to the page that never sleeps.
if (publicFrontendUrl() !== '') {
    header('Cache-Control: no-store');
    header('Location: ' . publicFrontendUrl() . '/', true, 302);
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
readfile(__DIR__ . '/index.html');
