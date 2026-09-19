<?php
declare(strict_types=1);

$databaseFile = sys_get_temp_dir() . '/cert-auth-' . bin2hex(random_bytes(6)) . '.sqlite';
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = [
    'app' => [
        'env' => 'testing',
        'base_url' => 'http://localhost',
        'session_name' => 'cert_auth_test',
        'session_idle_seconds' => 3600,
        'timezone' => 'Asia/Bangkok',
    ],
    'database' => [
        'dsn' => 'sqlite:' . $databaseFile,
        'username' => null,
        'password' => null,
        'options' => [],
    ],
];

require APP_ROOT . '/app/helpers.php';
date_default_timezone_set('Asia/Bangkok');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require APP_ROOT . '/app/' . substr($class, 4) . '.php';
    }
});
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('cert_auth_test');
    session_start();
}

try {
    db()->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sqlite.sql'));
    db()->prepare(
        'INSERT INTO users (email,full_name,password_hash,role,project_access_mode,status,created_at,updated_at)
         VALUES (:email,:name,:hash,:role,:access,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)'
    )->execute([
        'email' => 'auth-test@example.com',
        'name' => 'Auth Test',
        'hash' => password_hash('AuthTestPassword!', PASSWORD_DEFAULT),
        'role' => 'super_admin',
        'access' => 'all',
        'status' => 'active',
    ]);

    if (App\Auth::user() !== null) {
        throw new RuntimeException('Fresh session should be anonymous.');
    }
    if (!App\Auth::attempt('auth-test@example.com', 'AuthTestPassword!')) {
        throw new RuntimeException('Valid credentials were rejected.');
    }
    $user = App\Auth::user();
    if (!$user || $user['email'] !== 'auth-test@example.com') {
        throw new RuntimeException('Authenticated user was not available in the login request.');
    }

    echo "Auth login cache regression test passed.\n";
} finally {
    @unlink($databaseFile);
}
