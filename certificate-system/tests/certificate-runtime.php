<?php
declare(strict_types=1);

$databaseFile = sys_get_temp_dir() . '/si-certificate-test-' . bin2hex(random_bytes(6)) . '.sqlite';
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = [
    'app' => ['name' => 'Test', 'timezone' => 'Asia/Bangkok'],
    'database' => ['dsn' => 'sqlite:' . $databaseFile, 'username' => null, 'password' => null, 'options' => []],
    'api' => ['max_batch_size' => 200],
];
require APP_ROOT . '/app/helpers.php';
date_default_timezone_set('Asia/Bangkok');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require APP_ROOT . '/app/' . substr($class, 4) . '.php';
    }
});

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

try {
    db()->exec((string) file_get_contents(APP_ROOT . '/database/schema.sqlite.sql'));
    db()->prepare('INSERT INTO users (email,full_name,password_hash,role,status,created_at,updated_at) VALUES (:email,:name,:hash,:role,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
        'email' => 'admin@example.com',
        'name' => 'Admin',
        'hash' => password_hash('RuntimeTestPassword!', PASSWORD_DEFAULT),
        'role' => 'super_admin',
        'status' => 'active',
    ]);
    $userId = (int) db()->lastInsertId();
    $fields = App\TemplateFields::normalize([
        ['key' => 'learner_full_name', 'label' => 'Name', 'x_mm' => 20, 'y_mm' => 90, 'width_mm' => 150, 'font_size_pt' => 28, 'align' => 'center'],
    ], 297, 210, ['learner_full_name']);
    db()->prepare('INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,status,created_at,updated_at) VALUES (:name,:type,:orientation,:width,:height,:path,:mime,:fields,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute([
        'name' => 'Test Template',
        'type' => 'workshop',
        'orientation' => 'landscape',
        'width' => 297,
        'height' => 210,
        'path' => 'test.png',
        'mime' => 'image/png',
        'fields' => json_encode($fields),
        'status' => 'active',
    ]);
    $templateId = (int) db()->lastInsertId();
    $projectInsert = db()->prepare('INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status,created_at,updated_at) VALUES (:code,:name,:type,:course,:template,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
    $projectInsert->execute(['code' => 'PRJ-TEST-1', 'name' => 'Active', 'type' => 'workshop', 'course' => 'Runtime Course', 'template' => $templateId, 'status' => 'active']);
    $projectId = (int) db()->lastInsertId();
    $participantInsert = db()->prepare('INSERT INTO participants (project_id,full_name,status,created_at,updated_at) VALUES (:project,:name,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
    $participantInsert->execute(['project' => $projectId, 'name' => 'Pending Learner', 'status' => 'ready']);
    $participantId = (int) db()->lastInsertId();

    $service = new App\CertificateService();
    $pending = $service->issueParticipants($projectId, [$participantId], 'api', null, null, 'pending_review')[0];
    $pendingRow = db()->query('SELECT * FROM certificates WHERE id=' . (int) $pending['id'])->fetch();
    $assert($pendingRow['status'] === 'pending_review', 'new API certificate should remain pending_review');
    $assert($pendingRow['issued_at'] === null, 'pending certificate must not have issued_at');

    $publicLookup = db()->prepare("SELECT id FROM certificates WHERE cert_no=:cert AND status IN ('issued','issued_imported')");
    $publicLookup->execute(['cert' => $pending['cert_no']]);
    $assert($publicLookup->fetchColumn() === false, 'pending certificate must not pass public verification');

    $approved = $service->issueParticipants($projectId, [$participantId], 'admin', null, $userId, 'issued')[0];
    $approvedRow = db()->query('SELECT * FROM certificates WHERE id=' . (int) $pending['id'])->fetch();
    $assert($approved['id'] === $pending['id'] && $approved['cert_no'] === $pending['cert_no'], 'approval must keep the original certificate number');
    $assert($approved['approved'] === true && $approvedRow['status'] === 'issued', 'pending certificate should transition to issued');
    $assert((int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn() === 914, 'approval must not consume another sequence value');
    $assert((int) db()->query("SELECT COUNT(*) FROM audit_logs WHERE action='batch_submit_review'")->fetchColumn() === 1, 'pending review creation must have a required audit record');
    $assert((int) db()->query("SELECT COUNT(*) FROM audit_logs WHERE action='batch_review_approve'")->fetchColumn() === 1, 'review approval must have a required audit record');

    $participantInsert->execute(['project' => $projectId, 'name' => 'Reserved Learner', 'status' => 'ready']);
    $reservedParticipantId = (int) db()->lastInsertId();
    $reserved = $service->issueParticipants($projectId, [$reservedParticipantId], 'api', null, null, 'reserved')[0];
    $reservedStatus = db()->query('SELECT status FROM certificates WHERE id=' . (int) $reserved['id'])->fetchColumn();
    $assert($reservedStatus === 'reserved', 'reserve must persist the reserved certificate state');
    $assert((int) db()->query("SELECT COUNT(*) FROM audit_logs WHERE action='batch_reserve'")->fetchColumn() === 1, 'reserve must have a required audit record');

    $participantInsert->execute(['project' => $projectId, 'name' => 'Audit Failure Learner', 'status' => 'ready']);
    $auditFailureParticipantId = (int) db()->lastInsertId();
    $beforeAuditFailureCertificates = (int) db()->query('SELECT COUNT(*) FROM certificates')->fetchColumn();
    $beforeAuditFailureSequence = (int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn();
    db()->exec("CREATE TRIGGER force_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL, 'forced audit failure'); END");
    $auditFailureThrown = false;
    try {
        $service->issueParticipants($projectId, [$auditFailureParticipantId], 'admin', null, $userId, 'issued');
    } catch (Throwable) {
        $auditFailureThrown = true;
    } finally {
        db()->exec('DROP TRIGGER force_audit_failure');
    }
    $auditFailureParticipantStatus = db()->query('SELECT status FROM participants WHERE id=' . $auditFailureParticipantId)->fetchColumn();
    $assert($auditFailureThrown, 'required audit failure must abort certificate issuance');
    $assert((int) db()->query('SELECT COUNT(*) FROM certificates')->fetchColumn() === $beforeAuditFailureCertificates, 'required audit failure must roll back the certificate');
    $assert((int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn() === $beforeAuditFailureSequence, 'required audit failure must roll back the global sequence');
    $assert($auditFailureParticipantStatus === 'ready', 'required audit failure must roll back participant state');

    $participantInsert->execute(['project' => $projectId, 'name' => 'Nested Audit Failure Learner', 'status' => 'ready']);
    $nestedAuditFailureParticipantId = (int) db()->lastInsertId();
    $beforeNestedCertificates = (int) db()->query('SELECT COUNT(*) FROM certificates')->fetchColumn();
    $beforeNestedSequence = (int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn();
    db()->exec('BEGIN IMMEDIATE TRANSACTION');
    db()->exec("CREATE TRIGGER force_nested_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL, 'forced nested audit failure'); END");
    $nestedAuditFailureThrown = false;
    try {
        $service->issueParticipants($projectId, [$nestedAuditFailureParticipantId], 'admin', null, $userId, 'issued');
    } catch (Throwable) {
        $nestedAuditFailureThrown = true;
    }
    $assert(db()->inTransaction(), 'nested audit failure must leave the caller transaction active');
    $assert((int) db()->query('SELECT COUNT(*) FROM certificates')->fetchColumn() === $beforeNestedCertificates, 'nested audit failure must roll back the certificate to its savepoint');
    $assert((int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn() === $beforeNestedSequence, 'nested audit failure must roll back the sequence to its savepoint');
    $nestedParticipantStatus = db()->query('SELECT status FROM participants WHERE id=' . $nestedAuditFailureParticipantId)->fetchColumn();
    $assert($nestedParticipantStatus === 'ready', 'nested audit failure must roll back participant state to its savepoint');
    db()->rollBack();
    $assert($nestedAuditFailureThrown, 'nested required audit failure must abort certificate issuance');

    $beforeParticipants = (int) db()->query('SELECT COUNT(*) FROM participants')->fetchColumn();
    $beforeSequence = (int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn();
    try {
        $service->issuePayloads($projectId, [
            ['full_name' => 'Valid First Row'],
            ['full_name' => 'Invalid Second Row', 'email' => 'not-an-email'],
        ], 'api', null, 'pending_review');
        $failures[] = 'invalid batch should throw';
    } catch (RuntimeException) {
    }
    $assert((int) db()->query('SELECT COUNT(*) FROM participants')->fetchColumn() === $beforeParticipants, 'invalid batch must roll back inserted participants');
    $assert((int) db()->query('SELECT next_value FROM number_sequences WHERE sequence_key="certificate"')->fetchColumn() === $beforeSequence, 'invalid batch must not consume certificate numbers');

    $projectInsert->execute(['code' => 'PRJ-TEST-2', 'name' => 'Draft', 'type' => 'workshop', 'course' => 'Draft Course', 'template' => $templateId, 'status' => 'draft']);
    $draftProjectId = (int) db()->lastInsertId();
    $participantInsert->execute(['project' => $draftProjectId, 'name' => 'Draft Learner', 'status' => 'ready']);
    try {
        $service->issueParticipants($draftProjectId, [(int) db()->lastInsertId()]);
        $failures[] = 'draft project issuance should throw';
    } catch (RuntimeException) {
    }

    try {
        App\TemplateFields::normalize([
            ['key' => 'learner_full_name', 'label' => 'Bad', 'x_mm' => 296, 'y_mm' => 10, 'width_mm' => 10, 'font_size_pt' => 20, 'align' => 'center'],
        ], 297, 210, ['learner_full_name']);
        $failures[] = 'out-of-page template field should throw';
    } catch (RuntimeException) {
    }
} finally {
    @unlink($databaseFile);
}

if ($failures) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Certificate runtime tests passed.\n");
