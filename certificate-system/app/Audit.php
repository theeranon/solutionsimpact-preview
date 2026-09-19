<?php
declare(strict_types=1);

namespace App;

use LogicException;
use PDO;
use Throwable;

final class Audit
{
    public static function required(
        PDO $pdo,
        string $action,
        string $objectType,
        int|string|null $objectId = null,
        array $payload = []
    ): void {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Required audit writes must run inside the state-change transaction.');
        }

        self::insert($pdo, $action, $objectType, $objectId, $payload);
    }

    public static function bestEffort(
        string $action,
        string $objectType,
        int|string|null $objectId = null,
        array $payload = []
    ): void {
        try {
            self::insert(\db(), $action, $objectType, $objectId, $payload);
        } catch (Throwable $exception) {
            error_log('Audit failure: ' . $exception->getMessage());
        }
    }

    public static function write(string $action, string $objectType, int|string|null $objectId = null, array $payload = []): void
    {
        self::bestEffort($action, $objectType, $objectId, $payload);
    }

    private static function insert(
        PDO $pdo,
        string $action,
        string $objectType,
        int|string|null $objectId,
        array $payload
    ): void {
        $statement = $pdo->prepare('INSERT INTO audit_logs (actor_type, actor_id, action, object_type, object_id, ip_address, payload_json, created_at) VALUES (:actor_type, :actor_id, :action, :object_type, :object_id, :ip_address, :payload_json, CURRENT_TIMESTAMP)');
        $statement->execute([
            'actor_type' => isset($_SESSION['user_id']) ? 'user' : (isset($GLOBALS['api_client_id']) ? 'api_client' : 'public'),
            'actor_id' => $_SESSION['user_id'] ?? $GLOBALS['api_client_id'] ?? null,
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'payload_json' => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null,
        ]);
    }
}
