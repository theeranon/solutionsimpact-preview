<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$client = App\ApiAuth::client('reserve');
App\ApiAuth::idempotent($client, static function () use ($client): array {
    $data = json_input();
    $projectId = (int) ($data['project_id'] ?? 0);
    App\ApiAuth::projectAllowed($client, $projectId);
    $certificate = (new App\CertificateService())->issuePayload($projectId, $data, 'api', (int) $client['id'], 'reserved');
    return [201, ['ok' => true, 'certificate' => $certificate]];
});
