#!/usr/bin/env php
<?php
declare(strict_types=1);

const CREDENTIALS_FILE = __DIR__ . '/credentials.local.ini';
const REMOTE_PAYLOAD_FILE = __DIR__ . '/one-time-maintenance.remote.php';

function maintenanceFail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function maintenanceValue(array $config, string $section, string $key): string
{
    $value = trim((string) ($config[$section][$key] ?? ''));
    if ($value === '') {
        maintenanceFail("Missing [{$section}] {$key}.");
    }
    return $value;
}

function maintenanceRemoteJoin(string $base, string $file): string
{
    $base = rtrim(str_replace('\\', '/', $base), '/');
    return ($base === '' ? '' : $base) . '/' . ltrim($file, '/');
}

if (PHP_SAPI !== 'cli' || !extension_loaded('ftp') || !extension_loaded('curl')) {
    maintenanceFail('CLI, FTP, and cURL extensions are required.');
}
if (!is_file(CREDENTIALS_FILE) || !is_file(REMOTE_PAYLOAD_FILE)) {
    maintenanceFail('Maintenance files are incomplete.');
}

$action = (string) ($argv[1] ?? '');
if (!in_array($action, ['reset_admin', 'snapshot', 'cleanup_uat', 'verify_cleanup'], true)) {
    maintenanceFail('Action must be reset_admin, snapshot, cleanup_uat, or verify_cleanup.');
}

$config = parse_ini_file(CREDENTIALS_FILE, true, INI_SCANNER_TYPED);
if (!is_array($config)) {
    maintenanceFail('credentials.local.ini is invalid.');
}

$productionUrl = rtrim(maintenanceValue($config, 'deployment', 'production_url'), '/');
$remoteRoot = rtrim(maintenanceValue($config, 'deployment', 'remote_path'), '/');
$setupKey = maintenanceValue($config, 'application', 'setup_key');
$administratorEmail = $action === 'reset_admin'
    ? maintenanceValue($config, 'administrator', 'email')
    : '';
$remoteName = 'si-maint-' . bin2hex(random_bytes(16)) . '.php';
$remoteFile = maintenanceRemoteJoin($remoteRoot, $remoteName);
$connection = @ftp_ssl_connect(maintenanceValue($config, 'ftp', 'host'), (int) ($config['ftp']['port'] ?? 21), 30);
if ($connection === false || !@ftp_login($connection, maintenanceValue($config, 'ftp', 'username'), maintenanceValue($config, 'ftp', 'password'))) {
    maintenanceFail('FTPS connection failed.');
}
ftp_pasv($connection, true);

$uploaded = false;
$responseLine = null;
$operationError = null;
$deleteError = false;
try {
    if (!@ftp_put($connection, $remoteFile, REMOTE_PAYLOAD_FILE, FTP_BINARY)) {
        throw new RuntimeException('Could not upload one-time maintenance endpoint.');
    }
    $uploaded = true;
    @ftp_chmod($connection, 0640, $remoteFile);

    $post = [
        'setup_key' => $setupKey,
        'action' => $action,
    ];
    if ($action === 'reset_admin') {
        $password = (string) getenv('SI_ADMIN_PASSWORD');
        if (strlen($password) < 20) {
            throw new RuntimeException('SI_ADMIN_PASSWORD must contain at least 20 characters.');
        }
        $post['email'] = $administratorEmail;
        $post['password'] = $password;
    }
    if (in_array($action, ['cleanup_uat', 'verify_cleanup'], true)) {
        foreach (['SI_UAT_PROJECT_NAME' => 'project_name', 'SI_UAT_TEMPLATE_NAME' => 'template_name', 'SI_UAT_API_CLIENT_NAME' => 'api_client_name', 'SI_UAT_USER_EMAIL' => 'user_email'] as $environment => $field) {
            $post[$field] = (string) getenv($environment);
        }
    }

    $curl = curl_init($productionUrl . '/' . $remoteName);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'SolutionsIMPACT-Deployment-UAT/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);

    if (!is_string($body) || $body === '' || $status !== 200) {
        throw new RuntimeException('Maintenance HTTP request failed with status ' . $status . ($curlError !== '' ? '.' : ''));
    }
    $response = json_decode($body, true);
    if (!is_array($response) || ($response['ok'] ?? false) !== true) {
        throw new RuntimeException('Maintenance endpoint returned an invalid response.');
    }
    $responseLine = json_encode($response, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    $operationError = $exception->getMessage();
} finally {
    if ($uploaded && !@ftp_delete($connection, $remoteFile)) {
        $deleteError = true;
    }
    ftp_close($connection);
}

if ($deleteError) {
    maintenanceFail("One-time maintenance endpoint could not be deleted: {$remoteName}");
}
if ($operationError !== null) {
    maintenanceFail($operationError);
}
if (!is_string($responseLine)) {
    maintenanceFail('Maintenance operation produced no response.');
}
echo $responseLine, PHP_EOL;
