<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final class TemplateVersionService
{
    private const MIGRATION_LOCK = 'solutionsimpact_template_version_schema';

    private static bool $schemaReady = false;

    public static function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        $pdo = \db();
        if (Database::driver() === 'sqlite') {
            self::ensureSqliteSchema($pdo);
        } elseif (Database::driver() === 'mysql') {
            self::ensureMysqlSchema($pdo);
        } else {
            throw new RuntimeException('Template version migration supports SQLite and MySQL only.');
        }

        self::$schemaReady = true;
    }

    public function createVersion(int $templateId, array $fields, int $actorId): array
    {
        if ($templateId < 1 || $actorId < 1) {
            throw new RuntimeException('Template version request is invalid.');
        }

        self::ensureSchema();
        $pdo = \db();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            if (Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
        }

        try {
            $sql = 'SELECT * FROM templates WHERE id = :id';
            if (Database::driver() === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $select = $pdo->prepare($sql);
            $select->execute(['id' => $templateId]);
            $template = $select->fetch();
            if (!$template) {
                throw new RuntimeException('Template not found.');
            }
            if (($template['status'] ?? '') !== 'active') {
                throw new RuntimeException('Historical template versions are read-only.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO templates
                 (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,
                  fields_json,version,previous_version_id,status,created_by,created_at,updated_at)
                 VALUES
                 (:name,:certificate_type,:orientation,:page_width_mm,:page_height_mm,:background_path,:background_mime,
                  :fields_json,:version,:previous_version_id,:status,:created_by,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)'
            );
            $insert->execute([
                'name' => $template['name'],
                'certificate_type' => $template['certificate_type'],
                'orientation' => $template['orientation'],
                'page_width_mm' => $template['page_width_mm'],
                'page_height_mm' => $template['page_height_mm'],
                'background_path' => $template['background_path'],
                'background_mime' => $template['background_mime'],
                'fields_json' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'version' => (int) $template['version'] + 1,
                'previous_version_id' => $templateId,
                'status' => 'active',
                'created_by' => $actorId,
            ]);
            $newTemplateId = (int) $pdo->lastInsertId();

            $supersede = $pdo->prepare(
                "UPDATE templates SET status = 'superseded', updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = 'active'"
            );
            $supersede->execute(['id' => $templateId]);
            if ($supersede->rowCount() !== 1) {
                throw new RuntimeException('Template changed concurrently. Reload and try again.');
            }

            $moveProjects = $pdo->prepare(
                'UPDATE projects SET default_template_id = :new_id, updated_at = CURRENT_TIMESTAMP
                 WHERE default_template_id = :old_id'
            );
            $moveProjects->execute(['new_id' => $newTemplateId, 'old_id' => $templateId]);

            $moveParticipants = $pdo->prepare(
                'UPDATE participants SET template_id = :new_id, updated_at = CURRENT_TIMESTAMP
                 WHERE template_id = :old_id'
            );
            $moveParticipants->execute(['new_id' => $newTemplateId, 'old_id' => $templateId]);

            $result = [
                'id' => $newTemplateId,
                'version' => (int) $template['version'] + 1,
                'previous_version_id' => $templateId,
                'moved_projects' => $moveProjects->rowCount(),
                'moved_participants' => $moveParticipants->rowCount(),
            ];
            Audit::required($pdo, 'version_template', 'template', $newTemplateId, [
                'previous_version_id' => $templateId,
                'version' => $result['version'],
                'moved_projects' => $result['moved_projects'],
                'moved_participants' => $result['moved_participants'],
                'actor_id' => $actorId,
            ]);
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function ensureSqliteSchema(PDO $pdo): void
    {
        $columns = $pdo->query('PRAGMA table_info(templates)')->fetchAll();
        $columnNames = array_column($columns, 'name');
        if (!in_array('previous_version_id', $columnNames, true)) {
            $pdo->exec('ALTER TABLE templates ADD COLUMN previous_version_id INTEGER NULL');
        }
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_templates_previous_version ON templates(previous_version_id)');
    }

    private static function ensureMysqlSchema(PDO $pdo): void
    {
        $lock = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
        $lock->execute(['lock_name' => self::MIGRATION_LOCK]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire the template schema migration lock.');
        }

        try {
            $column = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'templates' AND COLUMN_NAME = 'previous_version_id'"
            );
            $column->execute();
            if ((int) $column->fetchColumn() === 0) {
                $pdo->exec('ALTER TABLE templates ADD COLUMN previous_version_id BIGINT UNSIGNED NULL AFTER version');
            }

            $index = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'templates' AND INDEX_NAME = 'uq_templates_previous_version'"
            );
            $index->execute();
            if ((int) $index->fetchColumn() === 0) {
                $pdo->exec('CREATE UNIQUE INDEX uq_templates_previous_version ON templates(previous_version_id)');
            }
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name' => self::MIGRATION_LOCK]);
        }
    }
}
