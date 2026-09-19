<?php
declare(strict_types=1);

$databaseFile = sys_get_temp_dir() . '/si-idempotency-test-' . bin2hex(random_bytes(6)) . '.sqlite';
$root = dirname(__DIR__);
$pdo = new PDO('sqlite:' . $databaseFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec((string) file_get_contents($root . '/database/schema.sqlite.sql'));
$pdo->prepare('INSERT INTO api_clients (name,key_prefix,key_hash,scopes_json,issue_mode,status,created_at) VALUES (:name,:prefix,:hash,:scopes,:mode,:status,CURRENT_TIMESTAMP)')->execute([
    'name' => 'Test Client',
    'prefix' => 'sic_test_key',
    'hash' => password_hash('sic_test_key_value', PASSWORD_DEFAULT),
    'scopes' => '["issue"]',
    'mode' => 'issue_immediate',
    'status' => 'active',
]);
$pdo->prepare('INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,status,created_at,updated_at) VALUES (:name,:type,:orientation,297,210,:path,:mime,:fields,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
    'name' => 'Test',
    'type' => 'workshop',
    'orientation' => 'landscape',
    'path' => 'test.png',
    'mime' => 'image/png',
    'fields' => '[]',
    'status' => 'active',
]);
$pdo->prepare('INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status,created_at,updated_at) VALUES (:code,:name,:type,:course,1,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
    'code' => 'PRJ-IDEMPOTENCY',
    'name' => 'Idempotency',
    'type' => 'workshop',
    'course' => 'Idempotency Course',
    'status' => 'active',
]);

$command = [PHP_BINARY, $root . '/tests/idempotency-worker.php', $databaseFile];
$start = static function (int $delay, string $key = 'idem-test-0001', string $mode = '') use ($command): array {
    $arguments = [...$command, $key, (string) $delay];
    if ($mode !== '') {
        $arguments[] = $mode;
    }
    $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start idempotency worker.');
    }
    return [$process, $pipes];
};
$finish = static function (array $worker): array {
    [$process, $pipes] = $worker;
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    return [$code, $stdout, $stderr];
};

try {
    $crashWorker = $start(0, 'idem-crash-0001', 'crash-after-issue');
    [$crashCode, $crashOutput, $crashError] = $finish($crashWorker);
    if ($crashCode !== 73
        || (int) $pdo->query('SELECT COUNT(*) FROM certificates')->fetchColumn() !== 0
        || (int) $pdo->query('SELECT COUNT(*) FROM api_idempotency')->fetchColumn() !== 0
        || (int) $pdo->query("SELECT next_value FROM number_sequences WHERE sequence_key='certificate'")->fetchColumn() !== 913
    ) {
        throw new RuntimeException('Crash rollback failed: ' . $crashError . $crashOutput);
    }

    $firstWorker = $start(600000);
    usleep(150000);
    $secondWorker = $start(0);
    [$secondCode, $secondOutput, $secondError] = $finish($secondWorker);
    [$firstCode, $firstOutput, $firstError] = $finish($firstWorker);
    $thirdWorker = $start(0);
    [$thirdCode, $thirdOutput, $thirdError] = $finish($thirdWorker);

    $failures = [];
    $first = json_decode($firstOutput, true);
    $second = json_decode($secondOutput, true);
    $third = json_decode($thirdOutput, true);
    if ($firstCode !== 0 || !is_array($first) || ($first['ok'] ?? false) !== true) {
        $failures[] = 'first request failed: ' . $firstError . $firstOutput;
    }
    if ($secondCode !== 0 || !is_array($second) || ($second['certificate']['cert_no'] ?? null) !== ($first['certificate']['cert_no'] ?? null)) {
        $failures[] = 'concurrent duplicate was not serialized to the stored response: ' . $secondError . $secondOutput;
    }
    if ($thirdCode !== 0 || !is_array($third) || ($third['certificate']['cert_no'] ?? null) !== ($first['certificate']['cert_no'] ?? null)) {
        $failures[] = 'completed response was not replayed: ' . $thirdError . $thirdOutput;
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM certificates')->fetchColumn() !== 1) {
        $failures[] = 'duplicate request created more than one certificate';
    }
    if ((int) $pdo->query("SELECT next_value FROM number_sequences WHERE sequence_key='certificate'")->fetchColumn() !== 914) {
        $failures[] = 'duplicate request consumed more than one certificate number';
    }
    if ($failures) {
        foreach ($failures as $failure) {
            fwrite(STDERR, "FAIL: {$failure}\n");
        }
        exit(1);
    }
    fwrite(STDOUT, "API idempotency crash and concurrency tests passed.\n");
} finally {
    $pdo = null;
    @unlink($databaseFile);
}
