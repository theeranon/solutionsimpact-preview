<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

$ready = false;
$error = null;
$userCount = 0;
if (request_method('POST')) {
    App\Csrf::verify();
    $providedKey = (string) input('setup_key');
    if ($providedKey === '' || !hash_equals((string) config('app.setup_key'), $providedKey)) {
        usleep(250000);
        http_response_code(404);
        exit('Not found.');
    }
    try {
        $table = App\Database::driver() === 'sqlite' ? "SELECT name FROM sqlite_master WHERE type='table' AND name='users'" : "SHOW TABLES LIKE 'users'";
        $exists = (bool) db()->query($table)->fetchColumn();
        if ($exists) {
            $userCount = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
        }
        if ($userCount > 0) {
            throw new RuntimeException('Setup is locked because an administrator already exists.');
        }
        $driver = App\Database::driver();
        if (!in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new RuntimeException('Automatic setup supports SQLite and MySQL. Import the matching SQL schema manually for this PDO driver.');
        }
        $schemaFile = __DIR__ . '/database/schema.' . $driver . '.sql';
        $schema = (string) file_get_contents($schemaFile);
        if ($driver === 'sqlite') {
            db()->exec($schema);
        } else {
            foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
                db()->exec($statement);
            }
        }
        $email = mb_strtolower(trim((string) input('email')));
        $name = trim((string) input('full_name'));
        $password = (string) input('password');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 12) {
            throw new RuntimeException('Enter a valid email, full name, and password of at least 12 characters.');
        }
        $insert = db()->prepare('INSERT INTO users (email, full_name, password_hash, role, project_access_mode, status, created_at, updated_at) VALUES (:email, :full_name, :password_hash, :role, :project_access_mode, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $insert->execute([
            'email' => $email,
            'full_name' => $name,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin',
            'project_access_mode' => 'all',
            'status' => 'active',
        ]);
        $ready = true;
        $userCount = 1;
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        $error = $exception instanceof RuntimeException && str_starts_with($exception->getMessage(), 'Setup is locked')
            ? $exception->getMessage()
            : 'Setup could not be completed. Check the database configuration and server error log.';
    }
}
?><!doctype html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup | SolutionsIMPACT Certificate</title><link rel="stylesheet" href="assets/app.css"></head>
<body class="admin-shell login-page"><main class="login-card"><img class="admin-logo" src="assets/logo-light-bg.svg" alt="SolutionsIMPACT"><h1>System Setup</h1>
<?php if ($ready): ?><p class="notice success">Setup complete. Remove or rotate the setup key before production use.</p><a class="primary-action" href="admin/index.php">Open Admin</a>
<?php elseif ($userCount > 0): ?><p class="notice">Setup is locked because an administrator already exists.</p><a class="primary-action" href="admin/index.php">Open Admin</a>
<?php else: ?><?php if ($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post"><?= App\Csrf::field() ?><label>Setup key<input name="setup_key" type="password" autocomplete="off" required></label><label>Full name<input name="full_name" required></label><label>Email<input name="email" type="email" required></label><label>Password<input name="password" type="password" minlength="12" autocomplete="new-password" required></label><button class="primary-action" type="submit">Install System</button></form><?php endif; ?>
</main></body></html>
