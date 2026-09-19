<?php
declare(strict_types=1);

$databaseFile = sys_get_temp_dir() . '/cert-template-version-' . bin2hex(random_bytes(6)) . '.sqlite';
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = [
    'app' => ['timezone' => 'Asia/Bangkok'],
    'database' => ['dsn' => 'sqlite:' . $databaseFile, 'username' => null, 'password' => null, 'options' => []],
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

try {
    // Reproduce a deployed pre-versioning templates table, then run the migration twice.
    db()->exec(
        "CREATE TABLE templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            certificate_type TEXT NOT NULL,
            orientation TEXT NOT NULL,
            page_width_mm REAL NOT NULL,
            page_height_mm REAL NOT NULL,
            background_path TEXT NOT NULL,
            background_mime TEXT NOT NULL,
            fields_json TEXT NOT NULL DEFAULT '[]',
            version INTEGER NOT NULL DEFAULT 1,
            status TEXT NOT NULL DEFAULT 'active',
            created_by INTEGER,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
    );
    App\TemplateVersionService::ensureSchema();
    App\TemplateVersionService::ensureSchema();

    $columns = array_column(db()->query('PRAGMA table_info(templates)')->fetchAll(), 'name');
    $assert(in_array('previous_version_id', $columns, true), 'Idempotent migration did not add previous_version_id.');
    $indexes = db()->query('PRAGMA index_list(templates)')->fetchAll();
    $versionIndex = array_values(array_filter(
        $indexes,
        static fn (array $index): bool => $index['name'] === 'uq_templates_previous_version' && (int) $index['unique'] === 1
    ));
    $assert(count($versionIndex) === 1, 'Idempotent migration did not create the unique predecessor index.');

    db()->exec((string) file_get_contents(APP_ROOT . '/database/schema.sqlite.sql'));
    db()->exec("INSERT INTO users (email,full_name,password_hash,role,status) VALUES ('version@example.com','Version Admin','x','super_admin','active')");

    $oldFields = [[
        'key' => 'learner_full_name',
        'label' => 'Original learner',
        'x_mm' => 20,
        'y_mm' => 80,
        'width_mm' => 120,
        'font_size_pt' => 24,
        'align' => 'center',
    ]];
    $newFields = [[
        'key' => 'learner_full_name',
        'label' => 'Moved learner',
        'x_mm' => 35,
        'y_mm' => 95,
        'width_mm' => 150,
        'font_size_pt' => 28,
        'align' => 'left',
    ]];
    $insertTemplate = db()->prepare(
        "INSERT INTO templates
         (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,version,status,created_by)
         VALUES ('Immutable','workshop','landscape',297,210,'immutable-v1.png','image/png',:fields,1,'active',1)"
    );
    $insertTemplate->execute(['fields' => json_encode($oldFields, JSON_THROW_ON_ERROR)]);
    $oldTemplateId = (int) db()->lastInsertId();

    db()->prepare(
        "INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status)
         VALUES ('IMM-1','Project One','workshop','Course One',:template,'active'),
                ('IMM-2','Project Two','workshop','Course Two',:template,'active')"
    )->execute(['template' => $oldTemplateId]);
    db()->prepare(
        "INSERT INTO participants (project_id,full_name,template_id,status)
         VALUES (1,'Existing Learner',:template,'issued'),
                (1,'Default Learner',NULL,'ready'),
                (2,'Override Learner',:template,'ready')"
    )->execute(['template' => $oldTemplateId]);
    db()->prepare(
        "INSERT INTO certificates
         (cert_no,sequence_value,project_id,participant_id,template_id,learner_full_name,course_name,issue_date,certificate_type,status)
         VALUES ('CERT900001',900001,1,1,:template,'Existing Learner','Course One','2026-08-03','workshop','issued')"
    )->execute(['template' => $oldTemplateId]);
    $historicalCertificateId = (int) db()->lastInsertId();

    $version = (new App\TemplateVersionService())->createVersion($oldTemplateId, $newFields, 1);
    $newTemplateId = (int) $version['id'];
    $assert($newTemplateId !== $oldTemplateId, 'Template edit reused the original row.');
    $assert($version['version'] === 2, 'Template version was not incremented.');
    $assert($version['moved_projects'] === 2, 'Project references were not intentionally moved.');
    $assert($version['moved_participants'] === 2, 'Participant overrides were not intentionally moved.');

    $oldTemplate = db()->query('SELECT * FROM templates WHERE id = ' . $oldTemplateId)->fetch();
    $newTemplate = db()->query('SELECT * FROM templates WHERE id = ' . $newTemplateId)->fetch();
    $assert($oldTemplate['status'] === 'superseded', 'Old template was not marked historical.');
    $assert($oldTemplate['background_path'] === 'immutable-v1.png', 'Old template background changed.');
    $assert(json_decode($oldTemplate['fields_json'], true) === $oldFields, 'Old template fields changed.');
    $assert($newTemplate['status'] === 'active', 'New template is not current.');
    $assert((int) $newTemplate['previous_version_id'] === $oldTemplateId, 'Version lineage is missing.');
    $assert(json_decode($newTemplate['fields_json'], true) === $newFields, 'New template fields were not stored.');

    $projectTemplateIds = db()->query('SELECT DISTINCT default_template_id FROM projects')->fetchAll(PDO::FETCH_COLUMN);
    $assert($projectTemplateIds === [$newTemplateId], 'Projects still reference the historical template.');
    $overrideIds = db()->query('SELECT template_id FROM participants ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $assert((int) $overrideIds[0] === $newTemplateId && $overrideIds[1] === null && (int) $overrideIds[2] === $newTemplateId, 'Participant template overrides moved incorrectly.');
    $assert((int) db()->query('SELECT template_id FROM certificates WHERE id = ' . $historicalCertificateId)->fetchColumn() === $oldTemplateId, 'Issued certificate was moved to the new template.');

    $library = current_template_library_rows();
    $assert(count($library) === 1 && (int) $library[0]['id'] === $newTemplateId, 'Template library did not hide historical versions.');
    $historicalPrint = certificate_print_rows(1, [$historicalCertificateId]);
    $assert((int) $historicalPrint[0]['template_id'] === $oldTemplateId, 'Historical print did not resolve the original template row.');
    $assert($historicalPrint[0]['fields'][0]['label'] === 'Original learner', 'Historical print used the new field layout.');

    db()->prepare(
        "INSERT INTO certificates
         (cert_no,sequence_value,project_id,participant_id,template_id,learner_full_name,course_name,issue_date,certificate_type,status)
         VALUES ('CERT900002',900002,1,2,:template,'Default Learner','Course One','2026-08-03','workshop','issued')"
    )->execute(['template' => $newTemplateId]);
    $futureCertificateId = (int) db()->lastInsertId();
    $futurePrint = certificate_print_rows(1, [$futureCertificateId]);
    $assert((int) $futurePrint[0]['template_id'] === $newTemplateId, 'Future print did not resolve the new template version.');
    $assert($futurePrint[0]['fields'][0]['label'] === 'Moved learner', 'Future print used historical fields.');

    try {
        (new App\TemplateVersionService())->createVersion($oldTemplateId, $newFields, 1);
        throw new RuntimeException('Historical template accepted another edit.');
    } catch (RuntimeException $exception) {
        $assert($exception->getMessage() === 'Historical template versions are read-only.', 'Historical edit failed for the wrong reason.');
    }
    $assert((int) db()->query('SELECT COUNT(*) FROM templates')->fetchColumn() === 2, 'Failed historical edit left a partial template row.');

    echo "Immutable template versioning tests passed.\n";
} finally {
    @unlink($databaseFile);
}
