#!/usr/bin/env php
<?php
declare(strict_types=1);

const INTAKE_FILE = __DIR__ . '/credentials.local.ini';
const PACKAGE_ROOT = __DIR__ . '/dist/certificate-system';

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function requiredValue(array $config, string $section, string $key): string
{
    $value = trim((string) ($config[$section][$key] ?? ''));
    if ($value === '') {
        fail("Missing [{$section}] {$key} in credentials.local.ini.");
    }
    return $value;
}

function hasPlaceholder(string $value): bool
{
    return (bool) preg_match('/(?:FTP_(?:HOST|USERNAME|PASSWORD)|DIRECTADMIN_CERTIFICATE_DOCUMENT_ROOT)/i', $value);
}

function normalizeRemotePath(string $path): string
{
    $path = preg_replace('#/+#', '/', str_replace('\\', '/', trim($path))) ?: '';
    return $path === '/' ? '/' : rtrim($path, '/');
}

function remoteJoin(string $base, string $relative): string
{
    return ($base === '/' ? '/' : $base . '/') . ltrim(str_replace('\\', '/', $relative), '/');
}

function remoteDirectoryExists($connection, string $path): bool
{
    $current = @ftp_pwd($connection);
    if (!@ftp_chdir($connection, $path)) {
        return false;
    }
    if (is_string($current)) {
        @ftp_chdir($connection, $current);
    }
    return true;
}

function ensureRemoteDirectory($connection, string $path): void
{
    $path = normalizeRemotePath($path);
    if ($path === '' || $path === '.') {
        return;
    }

    $absolute = str_starts_with($path, '/');
    $segments = array_values(array_filter(explode('/', $path), static fn (string $part): bool => $part !== ''));
    $current = $absolute ? '/' : '';
    foreach ($segments as $segment) {
        $current = $current === '/' ? '/' . $segment : ($current === '' ? $segment : $current . '/' . $segment);
        if (!remoteDirectoryExists($connection, $current) && !@ftp_mkdir($connection, $current)) {
            if (!remoteDirectoryExists($connection, $current)) {
                throw new RuntimeException("Could not create remote directory: {$current}");
            }
        }
    }
}

function localFileMode(string $path): int
{
    $permissions = fileperms($path);
    if ($permissions === false) {
        fail("Cannot read local file permissions: {$path}");
    }
    return $permissions & 0777;
}

function probeRemoteChmod($connection, string $remoteRoot): int
{
    if (!function_exists('ftp_chmod')) {
        fail('Local PHP does not provide FTP chmod support. No application files were uploaded.');
    }

    $remoteProbe = remoteJoin($remoteRoot, '.si-chmod-probe-' . bin2hex(random_bytes(8)));
    $stream = fopen('php://temp', 'w+b');
    if ($stream === false) {
        fail('Could not create the local FTP permission probe.');
    }
    fwrite($stream, "permission probe\n");
    rewind($stream);

    if (!@ftp_fput($connection, $remoteProbe, $stream, FTP_BINARY)) {
        fclose($stream);
        fail('Could not upload the FTP permission probe. No application files were uploaded.');
    }
    fclose($stream);

    $secureMode = null;
    foreach ([0600, 0640] as $mode) {
        if (@ftp_chmod($connection, $mode, $remoteProbe) !== false) {
            $secureMode = $mode;
            break;
        }
    }
    $probeDeleted = @ftp_delete($connection, $remoteProbe);
    if (!$probeDeleted) {
        fail('Could not remove the FTP permission probe. Stop and remove it in DirectAdmin.');
    }
    if ($secureMode === null) {
        fail('FTP server does not support chmod 0600/0640. No application files were uploaded; use DirectAdmin File Manager and set config.php manually.');
    }
    return $secureMode;
}

function remoteFileExists($connection, string $path): bool
{
    return @ftp_size($connection, $path) >= 0;
}

function uploadLocalFile($connection, string $localFile, string $remoteFile): bool
{
    $stream = @fopen($localFile, 'rb');
    if ($stream === false) {
        throw new RuntimeException("Cannot open local upload file: {$localFile}");
    }
    if (basename($remoteFile) !== '.htaccess') {
        try {
            return @ftp_fput($connection, $remoteFile, $stream, FTP_BINARY);
        } finally {
            fclose($stream);
        }
    }

    $directory = dirname($remoteFile);
    $stage = remoteJoin($directory, '.si-htaccess-stage-' . bin2hex(random_bytes(8)));
    try {
        if (!@ftp_fput($connection, $stage, $stream, FTP_BINARY) || @ftp_size($connection, $stage) < 1) {
            @ftp_delete($connection, $stage);
            return false;
        }
    } finally {
        fclose($stream);
    }

    if (remoteFileExists($connection, $remoteFile) && !@ftp_delete($connection, $remoteFile)) {
        @ftp_delete($connection, $stage);
        return false;
    }
    if (!@ftp_rename($connection, $stage, $remoteFile)) {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            usleep(150000);
            if (@ftp_rename($connection, $stage, $remoteFile)) {
                return true;
            }
        }
        if (remoteFileExists($connection, $stage)) {
            @ftp_delete($connection, $stage);
        }
        return false;
    }
    return true;
}

function uploadConfigSecurely($connection, string $localFile, string $remoteFile, int $mode): void
{
    $directory = dirname($remoteFile);
    $stage = remoteJoin($directory, '.si-config-stage-' . bin2hex(random_bytes(8)));
    if (!uploadLocalFile($connection, $localFile, $stage)) {
        throw new RuntimeException('Upload failed: secure config staging file.');
    }
    if (@ftp_chmod($connection, $mode, $stage) === false) {
        @ftp_delete($connection, $stage);
        throw new RuntimeException('Staged config.php could not be restricted before activation.');
    }
    if (remoteFileExists($connection, $remoteFile) && !@ftp_delete($connection, $remoteFile)) {
        @ftp_delete($connection, $stage);
        throw new RuntimeException('Existing config.php could not be replaced safely.');
    }
    if (!@ftp_rename($connection, $stage, $remoteFile)) {
        @ftp_delete($connection, $stage);
        throw new RuntimeException('Staged config.php could not be activated.');
    }
    if (@ftp_chmod($connection, $mode, $remoteFile) === false) {
        throw new RuntimeException('config.php uploaded but restrictive permissions could not be re-applied. Stop deployment and fix its mode in DirectAdmin.');
    }
}

function connectFtps(string $host, int $port, string $username, string $password)
{
    $connection = @ftp_ssl_connect($host, $port, 30);
    if ($connection === false) {
        throw new RuntimeException('FTPS connection failed.');
    }
    if (!@ftp_login($connection, $username, $password)) {
        ftp_close($connection);
        throw new RuntimeException('FTP login failed.');
    }
    ftp_pasv($connection, true);
    ftp_set_option($connection, FTP_TIMEOUT_SEC, 90);
    return $connection;
}

function collectPackageFiles(string $root): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
        if (preg_match('#(?:^|/)deployment(?:/|$)#i', $relative)
            || preg_match('#(?:^|/)(?:config\.local\.php(?:\..*)?|\.env(?:\..*)?|[^/]*credentials[^/]*)$#i', $relative)
            || preg_match('/(?:\.sqlite(?:[-.].*)?|\.(?:pem|key|p12|pfx))$/i', $relative)
        ) {
            fail("Blocked local-only file in upload package: {$relative}");
        }
        $files[] = ['local' => $file->getPathname(), 'relative' => $relative];
    }

    usort($files, static function (array $left, array $right): int {
        $score = static fn (string $path): int => $path === '.htaccess' ? -100 : ($path === 'config.php' ? 100 : 0);
        return [$score($left['relative']), $left['relative']] <=> [$score($right['relative']), $right['relative']];
    });
    return $files;
}

if (!extension_loaded('ftp')) {
    fail('Local PHP FTP extension is not enabled.');
}
if (!is_file(INTAKE_FILE)) {
    fail('credentials.local.ini is missing.');
}
if (!is_dir(PACKAGE_ROOT) || !is_file(PACKAGE_ROOT . '/config.php') || !is_file(PACKAGE_ROOT . '/.htaccess')) {
    fail('Upload package missing. Run bash deployment/build-upload-package.sh first.');
}

$localConfigMode = localFileMode(PACKAGE_ROOT . '/config.php');
if (!in_array($localConfigMode, [0600, 0640], true)) {
    fail(sprintf('Package config.php mode is %04o; rebuild it with mode 0600 or 0640.', $localConfigMode));
}

$packageConfig = require PACKAGE_ROOT . '/config.php';
$packageJson = is_array($packageConfig) ? (json_encode($packageConfig) ?: '') : '';
if (!is_array($packageConfig)
    || ($packageConfig['app']['env'] ?? '') !== 'production'
    || !str_starts_with((string) ($packageConfig['database']['dsn'] ?? ''), 'mysql:')
    || preg_match('/(?:replace-me|example\.com|CERTIFICATE_DOMAIN|DIRECTADMIN_|FTP_|MYSQL_|GENERATE_RANDOM)/i', $packageJson)
) {
    fail('Package config is not production-safe. Rebuild the upload package.');
}
$files = collectPackageFiles(PACKAGE_ROOT);

$config = parse_ini_file(INTAKE_FILE, true, INI_SCANNER_TYPED);
if (!is_array($config)) {
    fail('credentials.local.ini is not valid INI.');
}

$host = requiredValue($config, 'ftp', 'host');
$port = (int) ($config['ftp']['port'] ?? 21);
$username = requiredValue($config, 'ftp', 'username');
$password = requiredValue($config, 'ftp', 'password');
$remoteRoot = normalizeRemotePath(requiredValue($config, 'deployment', 'remote_path'));
$allowFtpRoot = filter_var($config['deployment']['allow_ftp_root'] ?? false, FILTER_VALIDATE_BOOL);
$useTls = filter_var($config['ftp']['tls'] ?? true, FILTER_VALIDATE_BOOL);

foreach ([$host, $username, $password, $remoteRoot] as $value) {
    if (hasPlaceholder($value)) {
        fail('Replace every FTP/deployment placeholder in credentials.local.ini first.');
    }
}
if ($port < 1 || $port > 65535) {
    fail('[ftp] port must be between 1 and 65535.');
}
if (!$useTls) {
    fail('Plain FTP is blocked because it exposes credentials and application data. Set [ftp] tls=true or upload through DirectAdmin File Manager over HTTPS.');
}
if (!function_exists('ftp_ssl_connect')) {
    fail('Local PHP does not provide FTPS support.');
}
if ($remoteRoot === '' || ($remoteRoot === '/' && !$allowFtpRoot)) {
    fail('FTP root upload is blocked. Use the app directory, or set allow_ftp_root=true for a dedicated app-only FTP account.');
}
if (in_array('..', explode('/', $remoteRoot), true)) {
    fail('[deployment] remote_path cannot contain .. segments.');
}

try {
    $probeConnection = connectFtps($host, $port, $username, $password);
    try {
        ensureRemoteDirectory($probeConnection, $remoteRoot);
        $secureConfigMode = probeRemoteChmod($probeConnection, $remoteRoot);
    } finally {
        ftp_close($probeConnection);
    }

    $uploaded = 0;
    foreach ($files as $file) {
        $fileConnection = connectFtps($host, $port, $username, $password);
        try {
            $remoteFile = remoteJoin($remoteRoot, $file['relative']);
            ensureRemoteDirectory($fileConnection, dirname($remoteFile));
            if ($file['relative'] === 'config.php') {
                uploadConfigSecurely($fileConnection, $file['local'], $remoteFile, $secureConfigMode);
                $uploaded++;
                fwrite(STDOUT, sprintf("Uploaded config.php (mode %04o)\n", $secureConfigMode));
                continue;
            }
            if (!uploadLocalFile($fileConnection, $file['local'], $remoteFile)) {
                throw new RuntimeException("Upload failed: {$file['relative']}");
            }
            $uploaded++;
            fwrite(STDOUT, "Uploaded {$file['relative']}\n");
        } finally {
            ftp_close($fileConnection);
        }
    }

    fwrite(STDOUT, "FTPS upload complete: {$uploaded} files. No unrelated remote files were deleted.\n");
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
