<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$client = App\ApiAuth::client('issue');
App\ApiAuth::idempotent($client, static function () use ($client): array {
    $data = json_input();
    $projectId = (int) ($data['project_id'] ?? 0);
    App\ApiAuth::projectAllowed($client, $projectId);
    $status = match ($client['issue_mode']) {
        'issue_immediate' => 'issued',
        'issue_pending_review' => 'pending_review',
        'reserve_only' => 'reserved',
        default => 'pending_review',
    };
    $certificate = (new App\CertificateService())->issuePayload($projectId, $data, 'api', (int) $client['id'], $status);
    return [201, ['ok' => true, 'mode' => $client['issue_mode'], 'certificate' => $certificate]];
});
