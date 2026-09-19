<?php
declare(strict_types=1);

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'] ?? [];
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function db(): PDO
{
    return App\Database::connection();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string) config('app.base_url', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function request_method(string $method): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === strtoupper($method);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

function input(string $key, mixed $default = ''): mixed
{
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function json_input(): array
{
    try {
        $data = json_decode(raw_input(), true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('Request body must be valid JSON.', 0, $exception);
    }
    if (!is_array($data)) {
        throw new RuntimeException('Request body must be a JSON object.');
    }
    return $data;
}

function raw_input(): string
{
    static $raw = null;
    if (is_string($raw)) {
        return $raw;
    }
    $maxBytes = max(1024, (int) config('api.max_body_bytes', 2 * 1024 * 1024));
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > $maxBytes) {
        throw new RuntimeException('Request body is too large.');
    }
    $raw = (string) file_get_contents('php://input');
    if (strlen($raw) > $maxBytes) {
        throw new RuntimeException('Request body is too large.');
    }
    return $raw;
}

function render(string $view, array $data = [], string $layout = 'admin'): void
{
    extract($data, EXTR_SKIP);
    $viewFile = APP_ROOT . '/app/views/' . $view . '.php';
    if (!is_file($viewFile)) {
        throw new RuntimeException('View not found: ' . $view);
    }
    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();
    require APP_ROOT . '/app/views/layouts/' . $layout . '.php';
}

function certificate_field_value(string $key, array $certificate): string
{
    return match ($key) {
        'learner_full_name' => (string) $certificate['learner_full_name'],
        'course_name' => (string) $certificate['course_name'],
        'instructor_name' => (string) ($certificate['instructor_name'] ?? ''),
        'issue_date' => (string) $certificate['issue_date'],
        'cert_no' => (string) $certificate['cert_no'],
        'project_name' => (string) ($certificate['project_name'] ?? ''),
        default => (string) ((json_decode((string) ($certificate['metadata_json'] ?? '{}'), true) ?: [])[$key] ?? ''),
    };
}

function setting(string $key, mixed $default = null): mixed
{
    static $values = null;
    if ($values === null) {
        $values = [];
        try {
            foreach (db()->query('SELECT setting_key,setting_value,value_type FROM settings') as $row) {
                $values[$row['setting_key']] = $row['value_type'] === 'json'
                    ? (json_decode((string) $row['setting_value'], true) ?? $default)
                    : $row['setting_value'];
            }
        } catch (Throwable) {
            return $default;
        }
    }
    return $values[$key] ?? $default;
}

function setting_list(string $key, array $default): array
{
    $value = setting($key, $default);
    if (is_array($value)) {
        return array_values(array_filter(array_map('trim', $value)));
    }
    return array_values(array_filter(array_map('trim', explode(',', (string) $value)))) ?: $default;
}

function project_statuses(): array
{
    return setting_list('project_statuses', ['draft', 'active', 'locked', 'archived']);
}

function project_editable_statuses(): array
{
    return array_values(array_intersect(
        setting_list('project_editable_statuses', ['draft', 'active']),
        project_statuses()
    ));
}

function project_issuable_statuses(): array
{
    return array_values(array_intersect(
        setting_list('project_issuable_statuses', ['active']),
        project_statuses()
    ));
}

function admin_can(string $permission, ?int $projectId = null): bool
{
    $user = App\Auth::user();
    return is_array($user) && App\Permissions::can($user, $permission, $projectId);
}

function current_template_library_rows(): array
{
    return db()->query(
        "SELECT t.*,
                (SELECT COUNT(*) FROM projects p WHERE p.default_template_id = t.id) AS project_count
         FROM templates t
         WHERE t.status = 'active'
         ORDER BY t.id DESC"
    )->fetchAll();
}

function print_pack_limit(): int
{
    $fallback = (int) config('printing.max_pack_size', 100);
    return max(1, min(500, (int) setting('print_pack_limit', $fallback)));
}

function store_print_selection(int $projectId, array $certificateIds): string
{
    $certificateIds = array_values(array_unique(array_filter(
        array_map('intval', $certificateIds),
        static fn (int $id): bool => $id > 0
    )));
    if ($projectId < 1 || !$certificateIds || count($certificateIds) > print_pack_limit()) {
        throw new RuntimeException('Print selection is invalid or exceeds the configured pack limit.');
    }

    $now = time();
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $selections = is_array($_SESSION['_print_selections'] ?? null) ? $_SESSION['_print_selections'] : [];
    foreach ($selections as $token => $selection) {
        if (!is_array($selection)
            || (int) ($selection['user_id'] ?? 0) !== $userId
            || $now - (int) ($selection['created_at'] ?? 0) > 1800
        ) {
            unset($selections[$token]);
        }
    }
    while (count($selections) >= 12) {
        array_shift($selections);
    }

    $token = bin2hex(random_bytes(24));
    $selections[$token] = [
        'user_id' => $userId,
        'project_id' => $projectId,
        'certificate_ids' => $certificateIds,
        'created_at' => $now,
    ];
    $_SESSION['_print_selections'] = $selections;
    return $token;
}

function read_print_selection(string $token, int $projectId): array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
        throw new RuntimeException('Print selection is invalid or expired.');
    }
    $selection = $_SESSION['_print_selections'][$token] ?? null;
    if (!is_array($selection)
        || (int) ($selection['user_id'] ?? 0) !== (int) ($_SESSION['user_id'] ?? 0)
        || (int) ($selection['project_id'] ?? 0) !== $projectId
        || time() - (int) ($selection['created_at'] ?? 0) > 1800
    ) {
        unset($_SESSION['_print_selections'][$token]);
        throw new RuntimeException('Print selection is invalid or expired.');
    }

    $certificateIds = array_values(array_unique(array_filter(
        array_map('intval', (array) ($selection['certificate_ids'] ?? [])),
        static fn (int $id): bool => $id > 0
    )));
    if (!$certificateIds || count($certificateIds) > print_pack_limit()) {
        throw new RuntimeException('Print selection is invalid or expired.');
    }
    return $certificateIds;
}

function certificate_print_rows(int $projectId, array $certificateIds): array
{
    $certificateIds = array_values(array_unique(array_filter(array_map('intval', $certificateIds))));
    if ($projectId < 1 || !$certificateIds || count($certificateIds) > print_pack_limit()) {
        throw new RuntimeException('Print selection is invalid or exceeds the configured pack limit.');
    }

    $holders = implode(',', array_fill(0, count($certificateIds), '?'));
    $statement = db()->prepare(
        "SELECT c.*, p.name AS project_name, p.project_code, t.orientation, t.page_width_mm,
                t.page_height_mm, t.fields_json
         FROM certificates c
         JOIN projects p ON p.id = c.project_id
         JOIN templates t ON t.id = c.template_id
         WHERE c.project_id = ?
           AND c.status IN ('issued','issued_imported')
           AND c.id IN ($holders)
         ORDER BY c.sequence_value"
    );
    $statement->execute([$projectId, ...$certificateIds]);
    $certificates = $statement->fetchAll();
    if (count($certificates) !== count($certificateIds)) {
        throw new RuntimeException('Print selection contains unavailable certificates.');
    }

    $allowedFields = setting_list('template_field_types', [
        'learner_full_name',
        'course_name',
        'instructor_name',
        'issue_date',
        'cert_no',
        'project_name',
        'custom',
    ]);
    foreach ($certificates as &$certificate) {
        $decoded = json_decode((string) $certificate['fields_json'], true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Template fields are invalid.');
        }
        $certificate['fields'] = App\TemplateFields::normalize(
            $decoded,
            (float) $certificate['page_width_mm'],
            (float) $certificate['page_height_mm'],
            $allowedFields
        );
    }
    unset($certificate);
    return $certificates;
}
