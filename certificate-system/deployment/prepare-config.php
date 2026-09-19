#!/usr/bin/env php
<?php
declare(strict_types=1);

const INTAKE_FILE = __DIR__ . '/credentials.local.ini';
const OUTPUT_FILE = __DIR__ . '/../config.php';

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function intakeValue(array $intake, string $section, string $key): string
{
    $value = trim((string) ($intake[$section][$key] ?? ''));
    if ($value === '') {
        fail("Missing [{$section}] {$key} in credentials.local.ini.");
    }
    return $value;
}

function isPlaceholder(string $value): bool
{
    return (bool) preg_match(
        '/(?:CERTIFICATE_DOMAIN|DIRECTADMIN_|FTP_(?:HOST|USERNAME|PASSWORD)|MYSQL_(?:HOST|PASSWORD)|GENERATE_RANDOM|ENTER_IN_SETUP_FORM)/i',
        $value
    );
}

if (!is_file(INTAKE_FILE)) {
    fail('credentials.local.ini is missing. Start from credentials.example.ini.');
}

$intake = parse_ini_file(INTAKE_FILE, true, INI_SCANNER_TYPED);
if (!is_array($intake)) {
    fail('credentials.local.ini is not valid INI.');
}

$baseUrl = rtrim(intakeValue($intake, 'deployment', 'production_url'), '/');
$dbHost = intakeValue($intake, 'mysql', 'host');
$dbPort = (int) ($intake['mysql']['port'] ?? 3306);
$dbName = intakeValue($intake, 'mysql', 'database');
$dbUser = intakeValue($intake, 'mysql', 'username');
$dbPassword = intakeValue($intake, 'mysql', 'password');
$setupKey = intakeValue($intake, 'application', 'setup_key');
$sessionName = intakeValue($intake, 'application', 'session_name');

foreach ([$baseUrl, $dbHost, $dbName, $dbUser, $dbPassword, $setupKey] as $value) {
    if (isPlaceholder($value)) {
        fail('Replace every placeholder in credentials.local.ini first.');
    }
}
if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !str_starts_with($baseUrl, 'https://')) {
    fail('[deployment] production_url must be a valid HTTPS URL.');
}
$productionHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
if ($productionHost === 'localhost'
    || filter_var($productionHost, FILTER_VALIDATE_IP)
    || preg_match('/(?:\.invalid|\.test|\.example)$/', $productionHost)
) {
    fail('[deployment] production_url must use the final public hostname.');
}
if (str_contains($dbHost, ';') || str_contains($dbName, ';')) {
    fail('MySQL host and database name cannot contain semicolons.');
}
if ($dbPort < 1 || $dbPort > 65535) {
    fail('[mysql] port must be between 1 and 65535.');
}
if (strlen($dbPassword) < 12) {
    fail('[mysql] password must contain at least 12 characters.');
}
if (strlen($setupKey) < 32) {
    fail('[application] setup_key must contain at least 32 characters.');
}
if (!preg_match('/^[A-Za-z0-9_-]{3,80}$/', $sessionName)) {
    fail('[application] session_name may contain only letters, numbers, underscore, and hyphen.');
}

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
$export = static fn (string $value): string => var_export($value, true);
$content = "<?php\n"
    . "declare(strict_types=1);\n\n"
    . "// Generated locally by deployment/prepare-config.php. Never commit this file.\n"
    . "return [\n"
    . "    'app' => [\n"
    . "        'name' => 'SolutionsIMPACT Certificate',\n"
    . "        'env' => 'production',\n"
    . "        'base_url' => {$export($baseUrl)},\n"
    . "        'timezone' => 'Asia/Bangkok',\n"
    . "        'session_name' => {$export($sessionName)},\n"
    . "        'session_idle_seconds' => 3600,\n"
    . "        'setup_key' => {$export($setupKey)},\n"
    . "    ],\n"
    . "    'database' => [\n"
    . "        'dsn' => {$export($dsn)},\n"
    . "        'username' => {$export($dbUser)},\n"
    . "        'password' => {$export($dbPassword)},\n"
    . "        'options' => [],\n"
    . "    ],\n"
    . "    'uploads' => [\n"
    . "        'directory' => __DIR__ . '/storage/uploads',\n"
    . "        'max_bytes' => 10 * 1024 * 1024,\n"
    . "        'max_pixels' => 20000000,\n"
    . "        'max_dimension' => 10000,\n"
    . "    ],\n"
    . "    'api' => [\n"
    . "        'max_body_bytes' => 2 * 1024 * 1024,\n"
    . "        'max_batch_size' => 200,\n"
    . "    ],\n"
    . "    'imports' => [\n"
    . "        'max_bytes' => 5 * 1024 * 1024,\n"
    . "        'max_rows' => 5000,\n"
    . "    ],\n"
    . "];\n";

$temporaryFile = OUTPUT_FILE . '.tmp';
if (file_put_contents($temporaryFile, $content, LOCK_EX) === false) {
    fail('Could not write temporary production config.');
}
chmod($temporaryFile, 0600);
if (!rename($temporaryFile, OUTPUT_FILE)) {
    @unlink($temporaryFile);
    fail('Could not replace config.php.');
}

fwrite(STDOUT, "Created certificate-system/config.php. Secrets were not displayed.\n");
