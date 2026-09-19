<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
if (App\Auth::user()) { redirect('admin/dashboard.php'); }
$error = null;
if (request_method('POST')) {
    App\Csrf::verify();
    App\RateLimiter::check('login_failed', 10, 15);
    if (App\Auth::attempt((string) input('email'), (string) input('password'))) {
        $user = App\Auth::user();
        foreach ([
            ['projects.view', 'admin/dashboard.php'],
            ['templates.view', 'admin/templates.php'],
            ['certificates.view', 'admin/certificates.php'],
            ['api.view', 'admin/api-clients.php'],
            ['audit.view', 'admin/audit-logs.php'],
            ['settings.view', 'admin/settings.php'],
            ['users.manage', 'admin/users.php'],
        ] as [$permission, $destination]) {
            if (App\Permissions::can($user, $permission)) {
                redirect($destination);
            }
        }
        App\Auth::logout();
        $error = 'This account has no Admin access assigned.';
    }
    if ($error === null) { $error = 'Email or password is incorrect.'; }
}
?><!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin Login</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@300;400;500;600&display=swap" rel="stylesheet"><link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>"></head><body class="admin-shell login-page"><main class="login-card"><img class="admin-logo" src="<?= e(url('assets/logo-light-bg.svg')) ?>" alt="SolutionsIMPACT"><p class="admin-kicker">Certificate Administration</p><h1>Sign in</h1><?php if ($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?><form method="post"><?= App\Csrf::field() ?><label>Email<input name="email" type="email" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button class="primary-action" type="submit">Sign in</button></form></main></body></html>
