#!/usr/bin/env php
<?php
declare(strict_types=1);

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

$configPath = $argv[1] ?? (__DIR__ . '/../config.php');
if (!is_file($configPath)) {
    fail('config.php is missing. Run php deployment/prepare-config.php first.');
}

$config = require $configPath;
if (!is_array($config)) {
    fail('config.php must return an array.');
}

$app = $config['app'] ?? [];
$database = $config['database'] ?? [];
$uploads = $config['uploads'] ?? [];
$api = $config['api'] ?? [];
$imports = $config['imports'] ?? [];
$baseUrl = (string) ($app['base_url'] ?? '');
$setupKey = (string) ($app['setup_key'] ?? '');
$dsn = (string) ($database['dsn'] ?? '');
$username = (string) ($database['username'] ?? '');
$password = (string) ($database['password'] ?? '');
$serialized = json_encode($config) ?: '';

if (($app['env'] ?? '') !== 'production') {
    fail("app.env must be 'production'.");
}
if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !str_starts_with($baseUrl, 'https://')) {
    fail('app.base_url must be a valid HTTPS URL.');
}
$productionHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
if ($productionHost === 'localhost'
    || filter_var($productionHost, FILTER_VALIDATE_IP)
    || preg_match('/(?:\.invalid|\.test|\.example)$/', $productionHost)
) {
    fail('app.base_url must use the final public hostname.');
}
if (strlen($setupKey) < 32) {
    fail('app.setup_key must contain at least 32 characters.');
}
if ((int) ($app['session_idle_seconds'] ?? 0) < 300) {
    fail('app.session_idle_seconds must be at least 300.');
}
if (!str_starts_with($dsn, 'mysql:') || !str_contains($dsn, 'dbname=') || !str_contains($dsn, 'charset=utf8mb4')) {
    fail('database.dsn must target MySQL with dbname and charset=utf8mb4.');
}
if ($username === '' || strlen($password) < 12) {
    fail('Production MySQL username/password are missing or too short.');
}
if (!str_ends_with(str_replace('\\', '/', (string) ($uploads['directory'] ?? '')), '/storage/uploads')) {
    fail('uploads.directory must end with /storage/uploads.');
}
if ((int) ($uploads['max_bytes'] ?? 0) < 1024
    || (int) ($uploads['max_pixels'] ?? 0) < 1000000
    || (int) ($uploads['max_dimension'] ?? 0) < 1000
) {
    fail('Production upload limits are missing or invalid.');
}
if ((int) ($api['max_body_bytes'] ?? 0) < 1024 || (int) ($api['max_batch_size'] ?? 0) < 1) {
    fail('Production API workload limits are missing or invalid.');
}
if ((int) ($imports['max_bytes'] ?? 0) < 1024 || (int) ($imports['max_rows'] ?? 0) < 1) {
    fail('Production import workload limits are missing or invalid.');
}
if (preg_match('/(?:replace-me|example\.com|CERTIFICATE_DOMAIN|DIRECTADMIN_|FTP_|MYSQL_|GENERATE_RANDOM)/i', $serialized)) {
    fail('Production config still contains a placeholder.');
}

fwrite(STDOUT, "Production config valid. No secret values displayed.\n");
