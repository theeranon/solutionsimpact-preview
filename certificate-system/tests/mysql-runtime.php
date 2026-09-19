<?php
declare(strict_types=1);

$dsn = getenv('TEST_MYSQL_DSN') ?: '';
$username = getenv('TEST_DB_USERNAME') ?: '';
$password = getenv('TEST_DB_PASSWORD') ?: '';
if (!str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "TEST_MYSQL_DSN is required.\n");
    exit(2);
}

$root = dirname(__DIR__);
$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->prepare('INSERT INTO api_clients (name,key_prefix,key_hash,scopes_json,issue_mode,status,created_at) VALUES (:name,:prefix,:hash,:scopes,:mode,:status,CURRENT_TIMESTAMP)')->execute([
    'name' => 'MySQL Test Client',
    'prefix' => 'sic_mysql_te',
    'hash' => password_hash('sic_mysql_test_key', PASSWORD_DEFAULT),
    'scopes' => '["issue"]',
    'mode' => 'issue_immediate',
    'status' => 'active',
]);
$clientId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,status,created_at,updated_at) VALUES (:name,:type,:orientation,297,210,:path,:mime,:fields,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
    'name' => 'MySQL Test',
    'type' => 'workshop',
    'orientation' => 'landscape',
    'path' => 'test.png',
    'mime' => 'image/png',
    'fields' => '[]',
    'status' => 'active',
]);
$templateId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status,created_at,updated_at) VALUES (:code,:name,:type,:course,:template,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
    'code' => 'PRJ-MYSQL-TEST',
    'name' => 'MySQL Runtime',
    'type' => 'workshop',
    'course' => 'MySQL Course',
    'template' => $templateId,
    'status' => 'active',
]);
$projectId = (int) $pdo->lastInsertId();

$command = [PHP_BINARY, $root . '/tests/idempotency-worker.php', $dsn];
$environment = [
    'TEST_DB_USERNAME' => $username,
    'TEST_DB_PASSWORD' => $password,
    'TEST_API_CLIENT_ID' => (string) $clientId,
    'TEST_PROJECT_ID' => (string) $projectId,
];
$start = static function (int $delay, string $key, string $mode = '') use ($command, $environment): array {
    $arguments = [...$command, $key, (string) $delay];
    if ($mode !== '') {
        $arguments[] = $mode;
    }
    $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start MySQL idempotency worker.');
    }
    return [$process, $pipes];
};
$finish = static function (array $worker): array {
    [$process, $pipes] = $worker;
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $stdout, $stderr];
};

$crash = $start(0, 'mysql-crash-0001', 'crash-after-issue');
[$crashCode, $crashOutput, $crashError] = $finish($crash);
if ($crashCode !== 73
    || (int) $pdo->query('SELECT COUNT(*) FROM certificates')->fetchColumn() !== 0
    || (int) $pdo->query('SELECT COUNT(*) FROM api_idempotency')->fetchColumn() !== 0
    || (int) $pdo->query("SELECT next_value FROM number_sequences WHERE sequence_key='certificate'")->fetchColumn() !== 913
) {
    throw new RuntimeException('MySQL crash rollback failed: ' . $crashError . $crashOutput);
}

$firstWorker = $start(600000, 'mysql-concurrent-0001');
usleep(150000);
$secondWorker = $start(0, 'mysql-concurrent-0001');
[$secondCode, $secondOutput, $secondError] = $finish($secondWorker);
[$firstCode, $firstOutput, $firstError] = $finish($firstWorker);
$first = json_decode($firstOutput, true);
$second = json_decode($secondOutput, true);
if ($firstCode !== 0 || $secondCode !== 0
    || !is_array($first) || !is_array($second)
    || ($first['certificate']['cert_no'] ?? null) !== ($second['certificate']['cert_no'] ?? null)
    || (int) $pdo->query('SELECT COUNT(*) FROM certificates')->fetchColumn() !== 1
    || (int) $pdo->query("SELECT next_value FROM number_sequences WHERE sequence_key='certificate'")->fetchColumn() !== 914
) {
    throw new RuntimeException('MySQL concurrent replay failed: ' . $firstError . $firstOutput . $secondError . $secondOutput);
}

echo "MySQL schema, crash rollback, and concurrent idempotency tests passed.\n";
