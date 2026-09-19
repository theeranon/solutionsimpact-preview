<?php
declare(strict_types=1);

namespace App;

final class Auth
{
    private static bool $userLoaded = false;
    private static ?array $cachedUser = null;

    public static function attempt(string $email, string $password): bool
    {
        $statement = \db()->prepare('SELECT * FROM users WHERE email = :email AND status = :status LIMIT 1');
        $statement->execute(['email' => mb_strtolower(trim($email)), 'status' => 'active']);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Audit::write('login_failed', 'user', null, ['email' => $email]);
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_hash'] = hash('sha256', (string) $user['password_hash']);
        $_SESSION['last_activity_at'] = time();
        self::$cachedUser = $user;
        self::$userLoaded = true;
        \db()->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => $user['id']]);
        Audit::write('login', 'user', (int) $user['id']);
        return true;
    }

    public static function user(): ?array
    {
        if (self::$userLoaded) {
            return self::$cachedUser;
        }
        self::$userLoaded = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id < 1) {
            return null;
        }
        $statement = \db()->prepare('SELECT * FROM users WHERE id = :id AND status = :status');
        $statement->execute(['id' => $id, 'status' => 'active']);
        self::$cachedUser = $statement->fetch() ?: null;
        $idleSeconds = max(300, (int) \config('app.session_idle_seconds', 3600));
        $lastActivity = (int) ($_SESSION['last_activity_at'] ?? 0);
        $expectedHash = self::$cachedUser ? hash('sha256', (string) self::$cachedUser['password_hash']) : '';
        if (!self::$cachedUser || $lastActivity === 0 || time() - $lastActivity > $idleSeconds || !hash_equals($expectedHash, (string) ($_SESSION['auth_hash'] ?? ''))) {
            self::clearSession();
            return null;
        }
        $_SESSION['last_activity_at'] = time();
        return self::$cachedUser;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            \redirect('admin/index.php');
        }
        return $user;
    }

    public static function logout(): void
    {
        if (self::user()) {
            Audit::write('logout', 'user', (int) self::user()['id']);
        }
        self::clearSession();
    }

    private static function clearSession(): void
    {
        self::$cachedUser = null;
        self::$userLoaded = false;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
