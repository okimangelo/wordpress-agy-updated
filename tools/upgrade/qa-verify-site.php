<?php

declare(strict_types=1);

/**
 * WordPress AGY Upgrade QA Agent Tool — Automated Live Site Verification Suite.
 *
 * Usage:
 *   php tools/upgrade/qa-verify-site.php --url="http://localhost:8088" [--legacy-slugs="sample-page,hello-world"]
 */

$opts = getopt('', ['url:', 'legacy-slugs::']);
$base = isset($opts['url']) ? rtrim((string) $opts['url'], '/') : '';

if ($base === '') {
    fwrite(STDERR, "Usage: php tools/upgrade/qa-verify-site.php --url=\"http://localhost:8088\" [--legacy-slugs=\"sample-page\"]\n");
    exit(2);
}

/**
 * Perform an HTTP request using native PHP TCP sockets (works with zero curl/allow_url_fopen dependencies
 * and avoids Windows IPv6 localhost resolution stalls).
 *
 * @param array<string, string> $headers
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function httpRequest(string $url, string $method = 'GET', array $headers = [], ?string $body = null, int $maxRedirects = 3): array
{
    $parts = parse_url($url);
    $host  = (string) ($parts['host'] ?? '127.0.0.1');
    $port  = (int) ($parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 80));
    $path  = (string) ($parts['path'] ?? '/');
    if (isset($parts['query'])) {
        $path .= '?' . $parts['query'];
    }

    $connectHost = strtolower($host) === 'localhost' ? '127.0.0.1' : $host;
    $scheme      = ($parts['scheme'] ?? 'http') === 'https' ? 'tls://' : 'tcp://';
    $hostHeader  = ($port === 80 || $port === 443) ? $host : "{$host}:{$port}";

    $fp = @stream_socket_client("{$scheme}{$connectHost}:{$port}", $errno, $errstr, 10);
    if (!is_resource($fp)) {
        return ['status' => 0, 'headers' => [], 'body' => "Connection error: {$errstr}"];
    }
    stream_set_timeout($fp, 15);

    $payload  = $body ?? '';
    $reqLines = [
        "{$method} {$path} HTTP/1.1",
        "Host: {$hostHeader}",
        'User-Agent: WP-AGY-QA/1.0',
        'Connection: close',
    ];
    if ($payload !== '') {
        $reqLines[] = 'Content-Length: ' . strlen($payload);
    }
    foreach ($headers as $k => $v) {
        $reqLines[] = "{$k}: {$v}";
    }

    fwrite($fp, implode("\r\n", $reqLines) . "\r\n\r\n" . $payload);
    $raw = '';
    while (!feof($fp)) {
        $chunk = fread($fp, 8192);
        if ($chunk === false) {
            break;
        }
        $raw .= $chunk;
    }
    fclose($fp);

    $split = explode("\r\n\r\n", $raw, 2);
    $hdrBlock = $split[0] ?? '';
    $rawBody  = $split[1] ?? '';

    $statusCode = 0;
    $parsedHdrs = [];
    foreach (explode("\r\n", $hdrBlock) as $line) {
        if (preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})/', $line, $m)) {
            $statusCode = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHdrs[strtolower(trim($k))] = trim($v);
        }
    }

    // Decode Transfer-Encoding: chunked if present
    if (isset($parsedHdrs['transfer-encoding']) && stripos($parsedHdrs['transfer-encoding'], 'chunked') !== false) {
        $decoded = '';
        $pos     = 0;
        $len     = strlen($rawBody);
        while ($pos < $len) {
            $eol = strpos($rawBody, "\r\n", $pos);
            if ($eol === false) {
                break;
            }
            $chunkSize = hexdec(trim(substr($rawBody, $pos, $eol - $pos)));
            if ($chunkSize === 0) {
                break;
            }
            $pos      = $eol + 2;
            $decoded .= substr($rawBody, $pos, $chunkSize);
            $pos     += $chunkSize + 2;
        }
        $rawBody = $decoded;
    }

    if ($maxRedirects > 0 && in_array($statusCode, [301, 302, 303, 307, 308], true) && !empty($parsedHdrs['location'])) {
        $loc = $parsedHdrs['location'];
        if (str_starts_with($loc, '/')) {
            $loc = ($parts['scheme'] ?? 'http') . "://{$hostHeader}{$loc}";
        }
        return httpRequest($loc, 'GET', $headers, null, $maxRedirects - 1);
    }

    return ['status' => $statusCode, 'headers' => $parsedHdrs, 'body' => $rawBody];
}

$results = [];
$passed  = 0;
$failed  = 0;

function qaCheck(string $id, string $severity, bool $ok, string $detail): void
{
    global $results, $passed, $failed;
    $ok ? $passed++ : $failed++;
    $results[] = [
        'gate'     => $id,
        'severity' => $severity,
        'status'   => $ok ? 'PASS' : 'FAIL',
        'detail'   => $detail,
    ];
    echo sprintf("[%s][%s] %s — %s\n", $ok ? 'PASS' : 'FAIL', $severity, $id, $detail);
}

// 1. AGY Core Health API
$health = httpRequest($base . '/wp-json/agy/v1/health');
$hJson  = json_decode($health['body'], true);
qaCheck(
    'core.health',
    'P0',
    $health['status'] === 200
        && is_array($hJson)
        && ($hJson['status'] ?? '') === 'ok'
        && ($hJson['runtime']['php_ok'] ?? false) === true
        && count((array) ($hJson['modules'] ?? [])) >= 8,
    sprintf('HTTP %d, php=%s, modules=%d', $health['status'], (string) ($hJson['runtime']['php_version'] ?? 'n/a'), count((array) ($hJson['modules'] ?? [])))
);

// 1b. Roots Bedrock + Sage + Trellis Telemetry & Secret Non-Exposure
$rootsInfo = is_array($hJson['roots'] ?? null) ? $hJson['roots'] : [];
qaCheck(
    'roots.stack_telemetry',
    'P1',
    ($rootsInfo['enabled'] ?? false) === true && ($rootsInfo['bedrock_config_active'] ?? false) === true,
    sprintf(
        'env=%s, layout=%s, bedrock=%s, sage=%s, trellis=%s',
        (string) ($rootsInfo['environment'] ?? 'unknown'),
        (string) ($rootsInfo['layout_mode'] ?? 'unknown'),
        !empty($rootsInfo['bedrock_config_active']) ? 'yes' : 'no',
        !empty($rootsInfo['sage_theme_workflow']) ? 'yes' : 'no',
        !empty($rootsInfo['trellis_ops_present']) ? 'yes' : 'no'
    )
);

$envProbe = httpRequest($base . '/.env');
$envLeaked = $envProbe['status'] === 200
    && (str_contains($envProbe['body'], 'DB_PASSWORD=') || str_contains($envProbe['body'], 'AUTH_KEY='));
qaCheck(
    'roots.env_not_exposed',
    'P0',
    !$envLeaked,
    $envLeaked ? '/.env secrets are publicly readable over HTTP!' : sprintf('/.env protected (HTTP %d)', $envProbe['status'])
);

// 2. OpenAPI 3.1 Spec
$oa     = httpRequest($base . '/wp-json/agy/v1/openapi.json');
$oaJson = json_decode($oa['body'], true);
qaCheck(
    'agentweb.openapi',
    'P1',
    $oa['status'] === 200 && ($oaJson['openapi'] ?? '') === '3.1.0',
    sprintf('HTTP %d, spec=%s', $oa['status'], (string) ($oaJson['openapi'] ?? 'missing'))
);

// 3. GEO /llms.txt
$llms = httpRequest($base . '/llms.txt');
qaCheck(
    'geo.llms_txt',
    'P1',
    $llms['status'] === 200 && ($llms['headers']['x-agy-geo'] ?? '') === 'llms-txt' && str_contains($llms['body'], '## Primary Content'),
    sprintf('HTTP %d, X-Agy-Geo=%s', $llms['status'], (string) ($llms['headers']['x-agy-geo'] ?? 'none'))
);

// 4. GEO Accept: text/markdown
$md = httpRequest($base . '/', 'GET', ['Accept' => 'text/markdown']);
qaCheck(
    'geo.markdown_negotiation',
    'P1',
    $md['status'] === 200 && ($md['headers']['x-agy-geo'] ?? '') === 'markdown' && str_starts_with(ltrim($md['body']), '---'),
    sprintf('HTTP %d, X-Agy-Geo=%s', $md['status'], (string) ($md['headers']['x-agy-geo'] ?? 'none'))
);

// 5. Frontend Homepage + Zero PHP Errors + Zero Legacy Shortcode Leakage + JSON-LD
$home = httpRequest($base . '/');
$phpErrorLeak = (bool) preg_match('/\b(Fatal error|Parse error|Warning:|Notice:|Deprecated:)\b/', $home['body']);
$shortcodeLeak = (bool) preg_match('/\[(vc_row|vc_column|et_pb_section|et_pb_row|fl_builder|uabb_|pp_|elementor-template)\b/i', $home['body']);
qaCheck(
    'frontend.homepage_render',
    'P0',
    $home['status'] === 200 && str_contains($home['body'], 'agy-page-root') && !$phpErrorLeak,
    sprintf('HTTP %d, bytes=%d, php_errors=%s', $home['status'], strlen($home['body']), $phpErrorLeak ? 'YES' : 'no')
);
qaCheck(
    'migration.zero_shortcode_leakage',
    'P0',
    !$shortcodeLeak,
    $shortcodeLeak ? 'Raw legacy page-builder shortcodes detected in HTML!' : 'No legacy shortcodes leaked'
);
qaCheck(
    'geo.json_ld_graph',
    'P1',
    str_contains($home['body'], 'application/ld+json') && str_contains($home['body'], '"@graph"'),
    'Structured JSON-LD @graph emitted in <head>'
);

// 6. AGY Builder Templates & Globals REST API
$tpls    = httpRequest($base . '/wp-json/agy-builder/v1/templates');
$tplJson = json_decode($tpls['body'], true);
$glbs    = httpRequest($base . '/wp-json/agy-builder/v1/globals');
$glbJson = json_decode($glbs['body'], true);
qaCheck(
    'builder.rest_api',
    'P0',
    $tpls['status'] === 200 && is_array($tplJson) && count($tplJson) >= 3 && $glbs['status'] === 200 && !empty($glbJson['primaryColor']),
    sprintf('templates=%d, primary=%s', is_array($tplJson) ? count($tplJson) : 0, (string) ($glbJson['primaryColor'] ?? 'missing'))
);

// 7. Interactive Contact Form Validation + Submission
$formBad = httpRequest(
    $base . '/wp-json/agy-builder/v1/form-submit',
    'POST',
    ['Content-Type' => 'application/json'],
    json_encode(['name' => 'QA Bot', 'email' => 'not-an-email', 'message' => 'test'], JSON_THROW_ON_ERROR)
);
$formOk = httpRequest(
    $base . '/wp-json/agy-builder/v1/form-submit',
    'POST',
    ['Content-Type' => 'application/json'],
    json_encode(['form_id' => 'qa_probe', 'name' => 'QA Bot', 'email' => 'qa@example.com', 'message' => 'Automated QA check'], JSON_THROW_ON_ERROR)
);
qaCheck(
    'builder.contact_form_validation',
    'P0',
    $formBad['status'] === 422 && $formOk['status'] === 201,
    sprintf('invalid_email=HTTP %d, valid_submit=HTTP %d', $formBad['status'], $formOk['status'])
);

// 8. Optional Legacy Slug Parity Check
if (!empty($opts['legacy-slugs'])) {
    $slugs = array_filter(array_map('trim', explode(',', (string) $opts['legacy-slugs'])));
    foreach ($slugs as $slug) {
        $resp = httpRequest($base . '/' . ltrim($slug, '/') . '/');
        qaCheck(
            'url_parity.' . $slug,
            'P0',
            $resp['status'] === 200,
            sprintf('/%s/ -> HTTP %d', ltrim($slug, '/'), $resp['status'])
        );
    }
}

$verdict = $failed === 0 ? 'APPROVED FOR CUTOVER' : 'BLOCKED — RETURN TO DEVELOPER';
echo "\n=== QA VERDICT: {$verdict} ({$passed} passed, {$failed} failed) ===\n";
exit($failed === 0 ? 0 : 1);
