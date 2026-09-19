<?php
declare(strict_types=1);

if ($argc < 4 || $argc > 5) {
    fwrite(STDERR, "Usage: php idempotency-worker.php <database> <key> <delay-us> [crash-after-issue]\n");
    exit(2);
}

define('APP_ROOT', dirname(__DIR__));
$databaseTarget = $argv[1];
$dsn = str_contains($databaseTarget, ':') ? $databaseTarget : 'sqlite:' . $databaseTarget;
$GLOBALS['config'] = [
    'app' => ['name' => 'Test', 'timezone' => 'Asia/Bangkok'],
    'database' => [
        'dsn' => $dsn,
        'username' => getenv('TEST_DB_USERNAME') ?: null,
        'password' => getenv('TEST_DB_PASSWORD') ?: null,
        'options' => [],
    ],
    'api' => ['max_body_bytes' => 1024 * 1024, 'max_batch_size' => 20],
];
require APP_ROOT . '/app/helpers.php';
date_default_timezone_set('Asia/Bangkok');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require APP_ROOT . '/app/' . substr($class, 4) . '.php';
    }
});

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/api/certificates/issue.php';
$_SERVER['HTTP_IDEMPOTENCY_KEY'] = $argv[2];
$GLOBALS['api_client_id'] = 1;
$clientId = (int) (getenv('TEST_API_CLIENT_ID') ?: 1);
$projectId = (int) (getenv('TEST_PROJECT_ID') ?: 1);
$client = ['id' => $clientId];
$delay = max(0, (int) $argv[3]);
$crashAfterIssue = ($argv[4] ?? '') === 'crash-after-issue';

App\ApiAuth::idempotent($client, static function () use ($delay, $crashAfterIssue, $clientId, $projectId): array {
    if ($delay > 0) {
        usleep($delay);
    }
    $certificate = (new App\CertificateService())->issuePayload(
        $projectId,
        ['full_name' => 'Idempotent Learner', 'external_id' => 'IDEMPOTENT-1'],
        'api',
        $clientId,
        'issued'
    );
    if ($crashAfterIssue) {
        exit(73);
    }
    return [201, ['ok' => true, 'certificate' => $certificate]];
});
