<?php
/**
 * Connection to the "Dummy Content Checker" WordPress plugin.
 *
 * The plugin gives us its page list and receives the report. Each request is signed with the
 * connection key, so the key itself is never sent.
 */

require_once __DIR__ . '/sitemap_helper.php';

const WP_KEY_PATTERN = '/^dcc_[a-f0-9]{40}$/';
const WP_MAX_REPORT_FINDINGS = 3000;

/** @return array ['ok' => bool, 'data' => ?array, 'error' => ?string] */
function wpPluginRequest(string $siteUrl, string $key, string $method, string $route, ?array $payload = null, array $options = []): array {
    $body = $payload === null ? '' : (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $time = (string)time();
    $request = $options + [
        'headers' => [
            'Accept: application/json',
            'Cache-Control: no-cache',
            'X-DCC-Time: ' . $time,
            'X-DCC-Signature: ' . hash_hmac('sha256', "{$time}\n{$method}\n{$route}\n{$body}", $key),
        ],
        'canonical_scope_base_url' => $siteUrl,
    ];
    if ($method === 'POST') {
        $request['post_body'] = $body;
        $request['headers'][] = 'Content-Type: application/json';
        $request['follow_redirects'] = false;
    }
    // ?rest_route= works with and without pretty permalinks.
    $url = rtrim((string)strtok($siteUrl, '?#'), '/') . '/?rest_route=' . $route . ($method === 'GET' ? '&t=' . $time : '');
    $res = _executeSafeHttpRequest($url, $request);
    $data = json_decode((string)$res['content'], true);

    if ($res['ok'] && is_array($data)) {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }
    if (is_array($data) && strpos((string)($data['code'] ?? ''), 'dcc_') === 0) {
        $error = (string)$data['message'];
    } elseif ($res['code'] === 404 || ($res['ok'] && !is_array($data))) {
        $error = 'The Dummy Content Checker plugin was not found. Check that it is active and that the website URL is the home page.';
    } elseif (in_array($res['code'], [401, 403], true)) {
        $error = "The website refused the connection (HTTP {$res['code']}). A security plugin or firewall may be blocking the REST API.";
    } else {
        $error = (string)($res['error'] ?? 'The website sent an answer that could not be read.');
    }
    return ['ok' => false, 'data' => null, 'error' => $error];
}

/** What the plugin needs to show the result: findings, and pages that could not be checked. */
function wpBuildReport(array $results, array $pageIds, array $gaps, string $scanStartedAt): array {
    $pages = [];
    $unchecked = [];
    $sent = 0;
    foreach ($results as $r) {
        $id = (int)($pageIds[$r['url']] ?? 0);
        if ($r['status'] === 'lorem_found') {
            $rows = [];
            foreach ($r['findings'] ?? [] as $f) {
                if ($sent >= WP_MAX_REPORT_FINDINGS) {
                    $gaps['report_cut'] = 'Only the first ' . WP_MAX_REPORT_FINDINGS . ' findings are listed.';
                    break;
                }
                $sent++;
                $rows[] = ['type' => $f['type'], 'text' => $f['matched_text'], 'context' => $f['context'], 'reason' => $f['reason']];
            }
            $pages[] = ['id' => $id, 'url' => $r['url'], 'findings' => $rows];
        } elseif (!in_array($r['status'], ['clean', 'skipped'], true)) {
            $unchecked[] = ['id' => $id, 'url' => $r['url'], 'reason' => (string)$r['details']];
        }
    }
    return [
        'started_at' => $scanStartedAt,
        'checked' => count($results) - count($unchecked),
        'pages' => $pages,
        'unchecked' => $unchecked,
        'gaps' => array_values($gaps),
    ];
}
