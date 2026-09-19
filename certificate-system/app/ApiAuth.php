<?php
declare(strict_types=1);

namespace App;

final class ApiAuth
{
    public static function client(string $requiredScope): array
    {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            self::error(401, 'missing_api_key', 'Bearer API key is required.');
        }
        $plainKey = trim($matches[1]);
        $prefix = substr($plainKey, 0, 12);
        $statement = \db()->prepare('SELECT * FROM api_clients WHERE key_prefix = :prefix AND status = :status LIMIT 1');
        $statement->execute(['prefix' => $prefix, 'status' => 'active']);
        $client = $statement->fetch();
        if (!$client || !password_verify($plainKey, $client['key_hash'])) {
            self::error(401, 'invalid_api_key', 'API key is invalid.');
        }
        $scopes = json_decode((string) $client['scopes_json'], true) ?: [];
        if (!in_array($requiredScope, $scopes, true)) {
            self::error(403, 'scope_denied', 'API key does not have the required scope.');
        }
        $GLOBALS['api_client_id'] = (int) $client['id'];
        $windowSql = Database::driver() === 'sqlite' ? "datetime('now','-1 minute')" : 'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 MINUTE)';
        $rate = \db()->prepare("SELECT COUNT(*) FROM audit_logs WHERE actor_type='api_client' AND actor_id=:id AND action='api_request' AND created_at >= $windowSql");
        $rate->execute(['id' => $client['id']]);
        if ((int) $rate->fetchColumn() >= (int) $client['rate_limit_per_minute']) {
            self::error(429, 'rate_limit_exceeded', 'Too many requests.');
        }
        \db()->prepare('UPDATE api_clients SET last_used_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => $client['id']]);
        Audit::write('api_request', 'api_client', (int) $client['id'], ['scope' => $requiredScope]);
        return $client;
    }

    public static function projectAllowed(array $client, int $projectId): void
    {
        $allowed = Permissions::allowedApiClientProjectIds($client);
        if ($projectId < 1 || ($allowed !== null && !in_array($projectId, $allowed, true))) {
            self::error(403, 'project_denied', 'API client cannot access this project.');
        }
    }

    public static function idempotent(array $client, callable $callback): never
    {
        $key = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        if ($key === '') {
            self::error(400, 'missing_idempotency_key', 'Idempotency-Key header is required.');
        }
        if (strlen($key) > 190 || !preg_match('/^[A-Za-z0-9._:-]{8,190}$/', $key)) {
            self::error(400, 'invalid_idempotency_key', 'Idempotency-Key must be 8-190 safe ASCII characters.');
        }
        try {
            $rawBody = \raw_input();
        } catch (\RuntimeException $exception) {
            self::error(413, 'payload_too_large', $exception->getMessage());
        }
        $requestHash = hash('sha256', ($_SERVER['REQUEST_METHOD'] ?? 'POST') . "\n" . ($_SERVER['SCRIPT_NAME'] ?? '') . "\n" . $rawBody);
        $claim = json_encode(['request_hash' => $requestHash, 'body' => null], JSON_UNESCAPED_SLASHES);
        $pdo = \db();
        if ($pdo->inTransaction()) {
            self::error(500, 'transaction_state_invalid', 'Unable to start the request safely.');
        }

        try {
            if (Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
            $pdo->prepare('INSERT INTO api_idempotency (api_client_id, idempotency_key, response_code, response_json, created_at) VALUES (:client_id, :idempotency_key, 0, :response_json, CURRENT_TIMESTAMP)')->execute([
                'client_id' => $client['id'],
                'idempotency_key' => $key,
                'response_json' => $claim,
            ]);
        } catch (\PDOException $exception) {
            $lookupSql = 'SELECT response_code, response_json FROM api_idempotency WHERE api_client_id = :client_id AND idempotency_key = :idempotency_key';
            if (Database::driver() === 'mysql') {
                $lookupSql .= ' FOR UPDATE';
            }
            $lookup = $pdo->prepare($lookupSql);
            $lookup->execute(['client_id' => $client['id'], 'idempotency_key' => $key]);
            $stored = $lookup->fetch();
            if (!$stored) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            $storedPayload = json_decode((string) $stored['response_json'], true) ?: [];
            $storedHash = $storedPayload['request_hash'] ?? null;
            if (is_string($storedHash) && !hash_equals($storedHash, $requestHash)) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                self::error(409, 'idempotency_conflict', 'Idempotency-Key was already used with a different request.');
            }
            if ((int) $stored['response_code'] === 0) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                header('Retry-After: 2');
                self::error(409, 'idempotency_in_progress', 'A request with this Idempotency-Key is still processing.');
            }
            $storedBody = array_key_exists('body', $storedPayload) ? $storedPayload['body'] : $storedPayload;
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::respond((int) $stored['response_code'], is_array($storedBody) ? $storedBody : []);
        }

        try {
            [$code, $body] = $callback();
            if ($code < 200 || $code >= 300 || !is_array($body)) {
                throw new \RuntimeException('API callback returned an invalid success response.');
            }
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('API idempotent request failed: ' . $exception->getMessage());
            if ($exception instanceof \RuntimeException) {
                self::error(422, 'validation_failed', $exception->getMessage());
            }
            self::error(500, 'server_error', 'Unable to process the request.');
        }
        $storedResponse = json_encode(['request_hash' => $requestHash, 'body' => $body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            $update = $pdo->prepare('UPDATE api_idempotency SET response_code = :response_code, response_json = :response_json WHERE api_client_id = :client_id AND idempotency_key = :idempotency_key AND response_code = 0');
            $update->execute([
                'client_id' => $client['id'],
                'idempotency_key' => $key,
                'response_code' => $code,
                'response_json' => $storedResponse,
            ]);
            if ($update->rowCount() !== 1) {
                throw new \RuntimeException('Idempotency response finalization failed.');
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('API idempotency finalization failed: ' . $exception->getMessage());
            self::error(500, 'idempotency_store_failed', 'Unable to finalize the request safely.');
        }
        self::respond($code, $body);
    }

    public static function respond(int $code, array $body): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(int $code, string $error, string $message): never
    {
        self::respond($code, ['ok' => false, 'error' => $error, 'message' => $message]);
    }
}
