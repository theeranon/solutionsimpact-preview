<?php
declare(strict_types=1);

namespace App;

use JsonException;
use PDO;
use RuntimeException;
use Throwable;

final class CertificateService
{
    private const ISSUE_STATUSES = ['issued', 'pending_review', 'reserved'];
    private static int $savepointCounter = 0;

    public function issueParticipants(
        int $projectId,
        array $participantIds,
        string $source = 'admin',
        ?int $apiClientId = null,
        ?int $userId = null,
        string $status = 'issued'
    ): array {
        $participantIds = $this->participantIds($participantIds);
        $pdo = \db();
        [$ownsTransaction, $savepoint] = $this->beginTransactionScope($pdo);
        try {
            $project = $this->project($pdo, $projectId);
            $issued = $this->issueParticipantsLocked(
                $pdo,
                $project,
                $participantIds,
                $source,
                $apiClientId,
                $userId,
                $status
            );
            $this->writeRequiredAudits($pdo, $projectId, $issued, $source, $status);
            $this->commitTransactionScope($pdo, $ownsTransaction, $savepoint);
        } catch (Throwable $exception) {
            $this->rollBackTransactionScope($pdo, $ownsTransaction, $savepoint);
            throw $exception;
        }
        return $issued;
    }

    public function issuePayload(
        int $projectId,
        array $payload,
        string $source,
        ?int $apiClientId,
        string $status
    ): array {
        return $this->issuePayloads($projectId, [$payload], $source, $apiClientId, $status)[0];
    }

    public function issuePayloads(
        int $projectId,
        array $payloads,
        string $source,
        ?int $apiClientId,
        string $status
    ): array {
        $maxBatch = max(1, (int) \config('api.max_batch_size', 200));
        if (!$payloads) {
            throw new RuntimeException('learners is required.');
        }
        if (count($payloads) > $maxBatch) {
            throw new RuntimeException('Batch exceeds the maximum of ' . $maxBatch . ' learners.');
        }

        $pdo = \db();
        [$ownsTransaction, $savepoint] = $this->beginTransactionScope($pdo);
        try {
            $project = $this->project($pdo, $projectId);
            $insert = $pdo->prepare('INSERT INTO participants (project_id, full_name, email, external_id, custom_data_json, status, created_at, updated_at) VALUES (:project_id, :full_name, :email, :external_id, :custom_data_json, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
            $participantIds = [];
            foreach ($payloads as $payload) {
                if (!is_array($payload)) {
                    throw new RuntimeException('Every learner must be a JSON object.');
                }
                $learner = $this->normalizePayload($payload);
                $insert->execute([
                    'project_id' => $projectId,
                    'full_name' => $learner['full_name'],
                    'email' => $learner['email'],
                    'external_id' => $learner['external_id'],
                    'custom_data_json' => $learner['metadata_json'],
                    'status' => 'ready',
                ]);
                $participantIds[] = (int) $pdo->lastInsertId();
            }
            $issued = $this->issueParticipantsLocked(
                $pdo,
                $project,
                $participantIds,
                $source,
                $apiClientId,
                null,
                $status
            );
            $this->writeRequiredAudits($pdo, $projectId, $issued, $source, $status);
            $this->commitTransactionScope($pdo, $ownsTransaction, $savepoint);
        } catch (Throwable $exception) {
            $this->rollBackTransactionScope($pdo, $ownsTransaction, $savepoint);
            throw $exception;
        }
        return $issued;
    }

    private function issueParticipantsLocked(
        PDO $pdo,
        array $project,
        array $participantIds,
        string $source,
        ?int $apiClientId,
        ?int $userId,
        string $status
    ): array {
        if (!in_array($status, self::ISSUE_STATUSES, true)) {
            throw new RuntimeException('Certificate status is not allowed for issuance.');
        }
        if (!in_array((string) ($project['status'] ?? ''), \project_issuable_statuses(), true)) {
            throw new RuntimeException('Project status does not allow certificate issuance or approval.');
        }
        if (empty($project['default_template_id'])) {
            throw new RuntimeException('Project requires a default template before issuing.');
        }

        $placeholders = implode(',', array_fill(0, count($participantIds), '?'));
        $sql = "SELECT p.*, c.id AS certificate_id, c.cert_no AS existing_cert_no, c.status AS certificate_status
                FROM participants p
                LEFT JOIN certificates c ON c.participant_id = p.id AND c.status <> 'voided'
                WHERE p.project_id = ? AND p.id IN ($placeholders)";
        if (Database::driver() === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $statement = $pdo->prepare($sql);
        $statement->execute([(int) $project['id'], ...$participantIds]);
        $participants = $statement->fetchAll();
        if (count($participants) !== count($participantIds)) {
            throw new RuntimeException('One or more participants are invalid or already have multiple active certificates.');
        }

        $insert = $pdo->prepare('INSERT INTO certificates (cert_no, sequence_value, project_id, participant_id, template_id, learner_full_name, course_name, instructor_name, issue_date, certificate_type, status, source, api_client_id, metadata_json, issued_by, issued_at, created_at, updated_at) VALUES (:cert_no, :sequence_value, :project_id, :participant_id, :template_id, :learner_full_name, :course_name, :instructor_name, :issue_date, :certificate_type, :status, :source, :api_client_id, :metadata_json, :issued_by, :issued_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $updateParticipant = $pdo->prepare('UPDATE participants SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $approve = $pdo->prepare("UPDATE certificates SET status = 'issued', issued_by = :issued_by, issued_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status IN ('reserved', 'pending_review')");
        $linkReplacement = $pdo->prepare("UPDATE certificates SET replacement_certificate_id = :replacement, updated_at = CURRENT_TIMESTAMP WHERE participant_id = :participant AND status = 'voided' AND replacement_certificate_id IS NULL");

        $newParticipants = [];
        $results = [];
        foreach ($participants as $participant) {
            if (empty($participant['certificate_id'])) {
                $newParticipants[] = $participant;
                continue;
            }
            $approved = false;
            if ($status === 'issued' && in_array($participant['certificate_status'], ['reserved', 'pending_review'], true)) {
                $approve->execute(['issued_by' => $userId, 'id' => $participant['certificate_id']]);
                $updateParticipant->execute(['status' => 'issued', 'id' => $participant['id']]);
                $approved = $approve->rowCount() === 1;
            }
            $results[] = [
                'id' => (int) $participant['certificate_id'],
                'cert_no' => (string) $participant['existing_cert_no'],
                'participant_id' => (int) $participant['id'],
                'existing' => true,
                'approved' => $approved,
            ];
        }

        if ($newParticipants) {
            $numbers = $this->allocateNumbers($pdo, count($newParticipants));
            foreach ($newParticipants as $index => $participant) {
                $number = $numbers[$index];
                $insert->execute([
                    'cert_no' => $number['cert_no'],
                    'sequence_value' => $number['sequence_value'],
                    'project_id' => $project['id'],
                    'participant_id' => $participant['id'],
                    'template_id' => $participant['template_id'] ?: $project['default_template_id'],
                    'learner_full_name' => $participant['full_name'],
                    'course_name' => $project['course_name'],
                    'instructor_name' => $project['instructor_name'],
                    'issue_date' => $project['issue_date'] ?: date('Y-m-d'),
                    'certificate_type' => $project['certificate_type'],
                    'status' => $status,
                    'source' => $source,
                    'api_client_id' => $apiClientId,
                    'metadata_json' => $participant['custom_data_json'],
                    'issued_by' => $status === 'issued' ? $userId : null,
                    'issued_at' => $status === 'issued' ? date('Y-m-d H:i:s') : null,
                ]);
                $certificateId = (int) $pdo->lastInsertId();
                $linkReplacement->execute(['replacement' => $certificateId, 'participant' => $participant['id']]);
                $participantStatus = match ($status) {
                    'issued' => 'issued',
                    'pending_review' => 'pending_review',
                    default => 'reserved',
                };
                $updateParticipant->execute(['status' => $participantStatus, 'id' => $participant['id']]);
                $results[] = [
                    'id' => $certificateId,
                    'cert_no' => $number['cert_no'],
                    'participant_id' => (int) $participant['id'],
                    'existing' => false,
                    'approved' => false,
                ];
            }
        }

        usort($results, static fn(array $left, array $right): int => array_search($left['participant_id'], $participantIds, true) <=> array_search($right['participant_id'], $participantIds, true));
        return $results;
    }

    private function writeRequiredAudits(PDO $pdo, int $projectId, array $results, string $source, string $status): void
    {
        $newCertificates = array_values(array_filter(
            $results,
            static fn(array $certificate): bool => !($certificate['existing'] ?? false)
        ));
        if ($newCertificates) {
            $action = match ($status) {
                'reserved' => 'batch_reserve',
                'pending_review' => 'batch_submit_review',
                default => 'batch_issue',
            };
            Audit::required($pdo, $action, 'project', $projectId, [
                'certificate_ids' => array_column($newCertificates, 'id'),
                'participant_ids' => array_column($newCertificates, 'participant_id'),
                'source' => $source,
                'status' => $status,
            ]);
        }

        $approvedCertificates = array_values(array_filter(
            $results,
            static fn(array $certificate): bool => (bool) ($certificate['approved'] ?? false)
        ));
        if ($approvedCertificates) {
            Audit::required($pdo, 'batch_review_approve', 'project', $projectId, [
                'certificate_ids' => array_column($approvedCertificates, 'id'),
                'participant_ids' => array_column($approvedCertificates, 'participant_id'),
                'source' => $source,
                'status' => 'issued',
            ]);
        }
    }

    private function normalizePayload(array $payload): array
    {
        $fullName = trim((string) ($payload['full_name'] ?? ''));
        if ($fullName === '' || mb_strlen($fullName) > 190) {
            throw new RuntimeException('full_name is required and must not exceed 190 characters.');
        }
        $email = trim((string) ($payload['email'] ?? ''));
        if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new RuntimeException('email is invalid.');
        }
        $externalId = trim((string) ($payload['external_id'] ?? ''));
        if (mb_strlen($externalId) > 190) {
            throw new RuntimeException('external_id must not exceed 190 characters.');
        }
        $metadata = $payload['metadata'] ?? [];
        if (!is_array($metadata)) {
            throw new RuntimeException('metadata must be a JSON object.');
        }
        try {
            $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR, 32);
        } catch (JsonException $exception) {
            throw new RuntimeException('metadata is invalid.', 0, $exception);
        }
        if (strlen($metadataJson) > 65535) {
            throw new RuntimeException('metadata is too large.');
        }
        return [
            'full_name' => $fullName,
            'email' => $email !== '' ? $email : null,
            'external_id' => $externalId !== '' ? $externalId : null,
            'metadata_json' => $metadataJson,
        ];
    }

    private function participantIds(array $participantIds): array
    {
        $participantIds = array_values(array_unique(array_filter(array_map('intval', $participantIds), static fn(int $id): bool => $id > 0)));
        if (!$participantIds) {
            throw new RuntimeException('Select at least one participant.');
        }
        if (count($participantIds) > 5000) {
            throw new RuntimeException('A single operation may include at most 5,000 participants.');
        }
        return $participantIds;
    }

    private function allocateNumbers(PDO $pdo, int $count): array
    {
        $sql = 'SELECT * FROM number_sequences WHERE sequence_key = :key';
        if (Database::driver() === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $statement = $pdo->prepare($sql);
        $statement->execute(['key' => 'certificate']);
        $sequence = $statement->fetch();
        if (!$sequence) {
            throw new RuntimeException('Certificate number sequence is not configured.');
        }
        $start = (int) $sequence['next_value'];
        $pdo->prepare('UPDATE number_sequences SET next_value = :next_value, updated_at = CURRENT_TIMESTAMP WHERE sequence_key = :key')->execute([
            'next_value' => $start + $count,
            'key' => 'certificate',
        ]);
        $numbers = [];
        for ($offset = 0; $offset < $count; $offset++) {
            $value = $start + $offset;
            $numbers[] = [
                'sequence_value' => $value,
                'cert_no' => $sequence['prefix'] . str_pad((string) $value, (int) $sequence['padding'], '0', STR_PAD_LEFT),
            ];
        }
        return $numbers;
    }

    private function beginLockedTransaction(PDO $pdo): void
    {
        if (Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            return;
        }
        $pdo->beginTransaction();
    }

    private function beginTransactionScope(PDO $pdo): array
    {
        if (!$pdo->inTransaction()) {
            $this->beginLockedTransaction($pdo);
            return [true, null];
        }

        $savepoint = 'certificate_service_' . ++self::$savepointCounter;
        $pdo->exec('SAVEPOINT ' . $savepoint);
        return [false, $savepoint];
    }

    private function commitTransactionScope(PDO $pdo, bool $ownsTransaction, ?string $savepoint): void
    {
        if ($ownsTransaction) {
            $pdo->commit();
            return;
        }
        if ($savepoint !== null) {
            $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
    }

    private function rollBackTransactionScope(PDO $pdo, bool $ownsTransaction, ?string $savepoint): void
    {
        if (!$pdo->inTransaction()) {
            return;
        }
        if ($ownsTransaction) {
            $pdo->rollBack();
            return;
        }
        if ($savepoint !== null) {
            $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
    }

    private function project(PDO $pdo, int $projectId): array
    {
        if ($projectId < 1) {
            throw new RuntimeException('project_id is required.');
        }
        $sql = 'SELECT * FROM projects WHERE id = :id';
        if (Database::driver() === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $statement = $pdo->prepare($sql);
        $statement->execute(['id' => $projectId]);
        $project = $statement->fetch();
        if (!$project) {
            throw new RuntimeException('Project not found.');
        }
        return $project;
    }
}
