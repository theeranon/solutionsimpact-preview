<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$client = App\ApiAuth::client('batch_issue');
App\ApiAuth::idempotent($client, static function () use ($client): array {
    $data = json_input();
    $projectId = (int) ($data['project_id'] ?? 0);
    App\ApiAuth::projectAllowed($client, $projectId);
    $learners = $data['learners'] ?? [];
    if (!is_array($learners) || !$learners) {
        throw new RuntimeException('learners is required.');
    }
    $status = match ($client['issue_mode']) {
        'issue_immediate' => 'issued',
        'issue_pending_review' => 'pending_review',
        'reserve_only' => 'reserved',
        default => 'pending_review',
    };
    $certificates = (new App\CertificateService())->issuePayloads($projectId, $learners, 'api', (int) $client['id'], $status);
    return [201, ['ok' => true, 'mode' => $client['issue_mode'], 'certificates' => $certificates]];
});
