<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('project_id');
$user = App\Permissions::require('certificates.import', $projectId);
$projectStatement = db()->prepare('SELECT * FROM projects WHERE id = :id');
$projectStatement->execute(['id' => $projectId]);
$project = $projectStatement->fetch();
if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}
$allowedImportColumns = setting_list('import_mapping', ['full_name', 'email', 'external_id', 'cert_no', 'issue_date']);

if (request_method('POST')) {
    App\Csrf::verify();
    $handle = null;
    $pdo = db();
    try {
        if (!in_array($project['status'], project_editable_statuses(), true)) {
            throw new RuntimeException('Certificates cannot be imported into a locked or archived project.');
        }
        if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Select a CSV file.');
        }
        $maxBytes = max(1024, (int) config('imports.max_bytes', 5 * 1024 * 1024));
        if ((int) $_FILES['csv']['size'] < 1 || (int) $_FILES['csv']['size'] > $maxBytes) {
            throw new RuntimeException('CSV file size is invalid.');
        }
        $handle = fopen((string) $_FILES['csv']['tmp_name'], 'rb');
        if (!$handle) {
            throw new RuntimeException('Cannot read CSV file.');
        }
        $headers = fgetcsv($handle, 65536, ',', '"', '\\');
        if (!$headers || count($headers) > 100) {
            throw new RuntimeException('CSV header is missing or has too many columns.');
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(static fn(mixed $header): string => strtolower(trim((string) $header)), $headers);
        if (count($headers) !== count(array_unique($headers))) {
            throw new RuntimeException('CSV headers must be unique.');
        }
        foreach ($headers as $header) {
            if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $header)) {
                throw new RuntimeException('CSV contains an invalid column name.');
            }
            if (!in_array($header, $allowedImportColumns, true)) {
                throw new RuntimeException('CSV column ' . $header . ' is not enabled in Settings > Import Mapping.');
            }
        }
        if (!in_array('full_name', $headers, true)) {
            throw new RuntimeException('CSV requires full_name column.');
        }

        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        $lockedProjectSql = 'SELECT * FROM projects WHERE id = :id';
        if (App\Database::driver() === 'mysql') {
            $lockedProjectSql .= ' FOR UPDATE';
        }
        $lockedProjectStatement = $pdo->prepare($lockedProjectSql);
        $lockedProjectStatement->execute(['id' => $projectId]);
        $lockedProject = $lockedProjectStatement->fetch();
        if (!$lockedProject) {
            throw new RuntimeException('Project not found.');
        }
        if (App\Database::driver() === 'mysql') {
            $pdo->query("SELECT sequence_key FROM number_sequences WHERE sequence_key = 'certificate' FOR UPDATE")->fetchColumn();
        }

        $participantInsert = $pdo->prepare('INSERT INTO participants (project_id,full_name,email,external_id,custom_data_json,status,created_at,updated_at) VALUES (:project,:name,:email,:external,:metadata,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
        $certificateInsert = $pdo->prepare('INSERT INTO certificates (cert_no,sequence_value,project_id,participant_id,template_id,learner_full_name,course_name,instructor_name,issue_date,certificate_type,status,source,metadata_json,issued_by,issued_at,created_at,updated_at) VALUES (:cert_no,:sequence,:project,:participant,:template,:name,:course,:instructor,:issue_date,:type,:status,:source,:metadata,:user,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
        $count = 0;
        $maxSequence = 0;
        $maxRows = max(1, (int) config('imports.max_rows', 5000));

        while (($row = fgetcsv($handle, 65536, ',', '"', '\\')) !== false) {
            if (count(array_filter($row, static fn(mixed $value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $count++;
            if ($count > $maxRows) {
                throw new RuntimeException('CSV exceeds the maximum of ' . $maxRows . ' data rows.');
            }
            if (count($row) !== count($headers)) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' has the wrong number of columns.');
            }
            $data = array_combine($headers, $row);
            $name = trim((string) ($data['full_name'] ?? ''));
            $email = trim((string) ($data['email'] ?? ''));
            $externalId = trim((string) ($data['external_id'] ?? ''));
            if ($name === '' || mb_strlen($name) > 190) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' has an invalid full_name.');
            }
            if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' has an invalid email.');
            }
            if (mb_strlen($externalId) > 190) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' has an invalid external_id.');
            }

            $certNo = strtoupper(trim((string) ($data['cert_no'] ?? '')));
            $issueDate = trim((string) ($data['issue_date'] ?? '')) ?: ($lockedProject['issue_date'] ?: date('Y-m-d'));
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $issueDate);
            if (!$date || $date->format('Y-m-d') !== $issueDate) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' has an invalid issue_date.');
            }
            $metadata = $data;
            unset($metadata['full_name'], $metadata['email'], $metadata['external_id'], $metadata['cert_no'], $metadata['issue_date']);
            $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($metadataJson) > 65535) {
                throw new RuntimeException('CSV row ' . ($count + 1) . ' metadata is too large.');
            }

            $participantInsert->execute([
                'project' => $projectId,
                'name' => $name,
                'email' => $email !== '' ? $email : null,
                'external' => $externalId !== '' ? $externalId : null,
                'metadata' => $metadataJson,
                'status' => $certNo !== '' ? 'issued' : 'ready',
            ]);
            $participantId = (int) $pdo->lastInsertId();

            if ($certNo !== '') {
                if (empty($lockedProject['default_template_id'])) {
                    throw new RuntimeException('Project requires a default template before importing certificates.');
                }
                if (mb_strlen($certNo) > 80 || !preg_match('/([0-9]+)$/', $certNo, $match) || (int) $match[1] < 1) {
                    throw new RuntimeException('CSV row ' . ($count + 1) . ' has an invalid cert_no.');
                }
                $sequence = (int) $match[1];
                $maxSequence = max($maxSequence, $sequence);
                $certificateInsert->execute([
                    'cert_no' => $certNo,
                    'sequence' => $sequence,
                    'project' => $projectId,
                    'participant' => $participantId,
                    'template' => $lockedProject['default_template_id'],
                    'name' => $name,
                    'course' => $lockedProject['course_name'],
                    'instructor' => $lockedProject['instructor_name'],
                    'issue_date' => $issueDate,
                    'type' => $lockedProject['certificate_type'],
                    'status' => 'issued_imported',
                    'source' => 'legacy_import',
                    'metadata' => $metadataJson,
                    'user' => $user['id'],
                ]);
            }
        }
        if ($count === 0) {
            throw new RuntimeException('CSV has no data rows.');
        }
        if ($maxSequence > 0) {
            $pdo->prepare('UPDATE number_sequences SET next_value=CASE WHEN next_value<=:max_value THEN :next_value ELSE next_value END,updated_at=CURRENT_TIMESTAMP WHERE sequence_key=:key')->execute([
                'max_value' => $maxSequence,
                'next_value' => $maxSequence + 1,
                'key' => 'certificate',
            ]);
        }
        App\Audit::required($pdo, 'import_legacy', 'project', $projectId, ['rows' => $count]);
        $pdo->commit();
        flash('success', $count . ' row(s) imported.');
        redirect('admin/project.php?id=' . $projectId);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('CSV import failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to import the CSV file.');
        redirect('admin/import.php?project_id=' . $projectId);
    } finally {
        if (is_resource($handle)) {
            fclose($handle);
        }
    }
}

render('admin/import', compact('project', 'allowedImportColumns') + ['title' => 'Import CSV']);
