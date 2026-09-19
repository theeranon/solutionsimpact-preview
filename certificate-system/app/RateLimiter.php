<?php
declare(strict_types=1);

namespace App;

final class RateLimiter
{
    public static function check(string $action, int $limit, int $minutes = 1): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $timeSql = Database::driver() === 'sqlite'
            ? "datetime('now','-" . max(1, $minutes) . " minutes')"
            : 'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . max(1, $minutes) . ' MINUTE)';
        $statement = \db()->prepare("SELECT COUNT(*) FROM audit_logs WHERE action=:action AND ip_address=:ip AND created_at >= $timeSql");
        $statement->execute(['action' => $action, 'ip' => $ip]);
        if ((int) $statement->fetchColumn() >= $limit) {
            http_response_code(429);
            header('Retry-After: 60');
            exit('Too many requests. Please try again later.');
        }
    }
}
