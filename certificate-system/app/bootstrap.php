<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    $configFile = APP_ROOT . '/config.local.php';
}
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Configuration missing. Create config.php from config.example.php.');
}

$GLOBALS['config'] = require $configFile;
require APP_ROOT . '/app/helpers.php';
date_default_timezone_set((string) config('app.timezone', 'Asia/Bangkok'));

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'");
    header('Cache-Control: no-store');
    if (str_starts_with((string) config('app.base_url', ''), 'https://')) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$needsSession = PHP_SAPI !== 'cli' && (
    str_contains($scriptName, '/admin/')
    || str_ends_with($scriptName, '/setup.php')
    || str_ends_with($scriptName, '/media.php')
);

if ($needsSession && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) max(300, (int) config('app.session_idle_seconds', 3600)));
    session_name((string) config('app.session_name', 'si_certificate_admin'));
    session_set_cookie_params([
        'httponly' => true,
        'secure' => str_starts_with((string) config('app.base_url', ''), 'https://'),
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}
