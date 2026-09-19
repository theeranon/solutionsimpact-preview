<?php
declare(strict_types=1);

$dsn = getenv('TEST_MYSQL_DSN') ?: '';
$username = getenv('TEST_DB_USERNAME') ?: '';
$password = getenv('TEST_DB_PASSWORD') ?: '';
if (!str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "TEST_MYSQL_DSN is required.\n");
    exit(2);
}

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = [
    'app' => ['timezone' => 'Asia/Bangkok'],
    'database' => ['dsn' => $dsn, 'username' => $username, 'password' => $password, 'options' => []],
    'printing' => ['max_pack_size' => 100],
];
require APP_ROOT . '/app/helpers.php';
date_default_timezone_set('Asia/Bangkok');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require APP_ROOT . '/app/' . substr($class, 4) . '.php';
    }
});

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// This test requires an empty disposable database because it reproduces the deployed legacy table.
db()->exec(
    "CREATE TABLE templates (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(190) NOT NULL,
        certificate_type VARCHAR(80) NOT NULL,
        orientation VARCHAR(20) NOT NULL,
        page_width_mm DECIMAL(8,2) NOT NULL,
        page_height_mm DECIMAL(8,2) NOT NULL,
        background_path VARCHAR(255) NOT NULL,
        background_mime VARCHAR(80) NOT NULL,
        fields_json JSON NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        status VARCHAR(30) NOT NULL DEFAULT 'active',
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
App\TemplateVersionService::ensureSchema();
App\TemplateVersionService::ensureSchema();

$column = db()->query(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'templates' AND COLUMN_NAME = 'previous_version_id'"
)->fetchColumn();
$index = db()->query(
    "SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'templates' AND INDEX_NAME = 'uq_templates_previous_version'"
)->fetchColumn();
$assert((int) $column === 1, 'MySQL migration did not add previous_version_id.');
$assert((int) $index === 1, 'MySQL migration did not add the unique predecessor index.');

$schema = (string) file_get_contents(APP_ROOT . '/database/schema.mysql.sql');
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    db()->exec($statement);
}
db()->exec("INSERT INTO users (email,full_name,password_hash,role,status) VALUES ('mysql-version@example.com','MySQL Version Admin','x','super_admin','active')");

$oldFields = [['key' => 'learner_full_name', 'label' => 'MySQL old', 'x_mm' => 20, 'y_mm' => 80, 'width_mm' => 120, 'font_size_pt' => 24, 'align' => 'center']];
$newFields = [['key' => 'learner_full_name', 'label' => 'MySQL new', 'x_mm' => 30, 'y_mm' => 90, 'width_mm' => 140, 'font_size_pt' => 28, 'align' => 'left']];
$insertTemplate = db()->prepare(
    "INSERT INTO templates
     (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,version,status,created_by)
     VALUES ('MySQL Immutable','workshop','landscape',297,210,'mysql-old.png','image/png',:fields,1,'active',1)"
);
$insertTemplate->execute(['fields' => json_encode($oldFields, JSON_THROW_ON_ERROR)]);
$oldTemplateId = (int) db()->lastInsertId();
db()->prepare(
    "INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status)
     VALUES ('MYSQL-IMM','MySQL Project','workshop','MySQL Course',:template,'active')"
)->execute(['template' => $oldTemplateId]);
$projectId = (int) db()->lastInsertId();
db()->prepare(
    "INSERT INTO participants (project_id,full_name,template_id,status)
     VALUES (:project,'MySQL Learner',:template,'issued')"
)->execute(['project' => $projectId, 'template' => $oldTemplateId]);
$participantId = (int) db()->lastInsertId();
db()->prepare(
    "INSERT INTO certificates
     (cert_no,sequence_value,project_id,participant_id,template_id,learner_full_name,course_name,issue_date,certificate_type,status)
     VALUES ('CERT910001',910001,:project,:participant,:template,'MySQL Learner','MySQL Course','2026-08-03','workshop','issued')"
)->execute(['project' => $projectId, 'participant' => $participantId, 'template' => $oldTemplateId]);
$certificateId = (int) db()->lastInsertId();

$version = (new App\TemplateVersionService())->createVersion($oldTemplateId, $newFields, 1);
$newTemplateId = (int) $version['id'];
$assert($newTemplateId !== $oldTemplateId && $version['version'] === 2, 'MySQL template edit was not immutable.');
$assert((int) db()->query('SELECT default_template_id FROM projects WHERE id = ' . $projectId)->fetchColumn() === $newTemplateId, 'MySQL project reference did not move.');
$assert((int) db()->query('SELECT template_id FROM participants WHERE id = ' . $participantId)->fetchColumn() === $newTemplateId, 'MySQL participant override did not move.');
$assert((int) db()->query('SELECT template_id FROM certificates WHERE id = ' . $certificateId)->fetchColumn() === $oldTemplateId, 'MySQL historical certificate reference changed.');
$assert((string) db()->query('SELECT status FROM templates WHERE id = ' . $oldTemplateId)->fetchColumn() === 'superseded', 'MySQL old template is not historical.');
$assert((int) db()->query('SELECT previous_version_id FROM templates WHERE id = ' . $newTemplateId)->fetchColumn() === $oldTemplateId, 'MySQL version lineage is missing.');

$printed = certificate_print_rows($projectId, [$certificateId]);
$assert($printed[0]['fields'][0]['label'] === 'MySQL old', 'MySQL historical print used the new template fields.');
$library = current_template_library_rows();
$assert(count($library) === 1 && (int) $library[0]['id'] === $newTemplateId, 'MySQL template library exposed a historical version.');

echo "MySQL immutable template versioning tests passed.\n";
