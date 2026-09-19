#!/usr/bin/env php
<?php
declare(strict_types=1);

const INTAKE_FILE = __DIR__ . '/credentials.local.ini';

function fail(string $message): never
{
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function request(string $url, array $headers = []): array
{
    $requestHeaders = ['User-Agent: SolutionsIMPACT-Deploy-Check/1.0', ...$headers];
    $verifyIp = trim((string) getenv('VERIFY_IP'));
    $sslOptions = [];
    if ($verifyIp !== '') {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['status' => 0, 'headers' => [], 'body' => ''];
        }
        $originalHost = (string) $parts['host'];
        $authority = str_contains($verifyIp, ':') ? '[' . $verifyIp . ']' : $verifyIp;
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $url = $parts['scheme'] . '://' . $authority . $port . $path . $query;
        $requestHeaders[] = 'Host: ' . $originalHost;
        if ($parts['scheme'] === 'https') {
            $sslOptions = [
                'peer_name' => $originalHost,
                'SNI_enabled' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
            ];
        }
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
            'timeout' => 20,
            'header' => implode("\r\n", $requestHeaders) . "\r\n",
        ],
        'ssl' => $sslOptions,
    ]);
    $body = @file_get_contents($url, false, $context);
    $headers = $http_response_header ?? [];
    $status = 0;
    if (isset($headers[0]) && preg_match('#\s(\d{3})\s#', $headers[0], $match)) {
        $status = (int) $match[1];
    }
    return ['status' => $status, 'headers' => $headers, 'body' => $body === false ? '' : $body];
}

function headerContains(array $headers, string $name, string $needle): bool
{
    foreach ($headers as $header) {
        if (str_starts_with(strtolower($header), strtolower($name) . ':') && stripos($header, $needle) !== false) {
            return true;
        }
    }
    return false;
}

$intake = is_file(INTAKE_FILE) ? parse_ini_file(INTAKE_FILE, true, INI_SCANNER_TYPED) : false;
if (!is_array($intake)) {
    fail('credentials.local.ini is missing or invalid.');
}
$baseUrl = rtrim((string) ($intake['deployment']['production_url'] ?? ''), '/');
if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !str_starts_with($baseUrl, 'https://')) {
    fail('Set a valid HTTPS production_url in credentials.local.ini.');
}
if (stripos($baseUrl, 'CERTIFICATE_DOMAIN') !== false) {
    fail('Replace the production URL placeholder first.');
}

$checks = [];
$httpBaseUrl = 'http://' . substr($baseUrl, strlen('https://'));
$httpHome = request($httpBaseUrl . '/');
$httpRedirect = in_array($httpHome['status'], [301, 302, 307, 308], true)
    && headerContains($httpHome['headers'], 'Location', $baseUrl . '/');
$checks[] = ['HTTP redirects to HTTPS', $httpRedirect, "HTTP {$httpHome['status']}"];

$spoofedHttp = request($httpBaseUrl . '/', ['X-Forwarded-Proto: https']);
$spoofBlocked = in_array($spoofedHttp['status'], [301, 302, 307, 308], true)
    && headerContains($spoofedHttp['headers'], 'Location', $baseUrl . '/');
$checks[] = ['Forwarded-proto spoof blocked', $spoofBlocked, "HTTP {$spoofedHttp['status']}"];

$public = request($baseUrl . '/');
$checks[] = ['Public home', $public['status'] === 200, "HTTP {$public['status']}"];

$health = request($baseUrl . '/api/health.php');
$healthJson = json_decode($health['body'], true);
$healthOk = $health['status'] === 200
    && is_array($healthJson)
    && ($healthJson['ok'] ?? false) === true
    && ($healthJson['database'] ?? '') === 'mysql';
$checks[] = ['API and MySQL', $healthOk, "HTTP {$health['status']}; driver " . ($healthJson['database'] ?? 'unknown')];

$dashboard = request($baseUrl . '/admin/dashboard.php');
$loginRedirect = $dashboard['status'] === 302 && headerContains($dashboard['headers'], 'Location', '/admin/index.php');
$checks[] = ['Anonymous Admin gate', $loginRedirect, "HTTP {$dashboard['status']}"];

$login = request($baseUrl . '/admin/');
$cookieHeader = implode("\n", array_filter(
    $login['headers'],
    static fn (string $header): bool => str_starts_with(strtolower($header), 'set-cookie:')
));
$secureCookie = $login['status'] === 200
    && stripos($cookieHeader, 'Secure') !== false
    && stripos($cookieHeader, 'HttpOnly') !== false
    && stripos($cookieHeader, 'SameSite=Lax') !== false;
$checks[] = ['Admin session cookie', $secureCookie, $secureCookie ? 'Secure, HttpOnly, SameSite=Lax' : 'cookie flags missing'];

$sensitivePaths = [
    '.htaccess',
    'setup.php',
    'config.php',
    'config.local.php',
    'config.local.php.example',
    '.env',
    '.env.local',
    'app/bootstrap.php',
    'database/schema.mysql.sql',
    'database/schema.sqlite.sql',
    'storage/database.sqlite',
    'storage/.htaccess',
    'deployment/credentials.local.ini',
    'deployment/credentials.example.ini',
];
foreach ($sensitivePaths as $path) {
    $response = request($baseUrl . '/' . $path);
    $blocked = in_array($response['status'], [403, 404], true);
    $checks[] = ["Not web-readable /{$path}", $blocked, "HTTP {$response['status']}"];
}

foreach (['app/', 'database/', 'storage/', 'deployment/'] as $path) {
    $response = request($baseUrl . '/' . $path);
    $blocked = in_array($response['status'], [403, 404], true);
    $checks[] = ["Protected directory /{$path}", $blocked, "HTTP {$response['status']}"];
}

$failed = 0;
foreach ($checks as [$label, $passed, $detail]) {
    fwrite(STDOUT, sprintf("[%s] %s - %s\n", $passed ? 'PASS' : 'FAIL', $label, $detail));
    $failed += $passed ? 0 : 1;
}
if ($failed > 0) {
    fail("{$failed} deployment check(s) failed.");
}

fwrite(STDOUT, "Automated production checks passed. Complete the browser UAT checklist next.\n");
