<?php
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
$user = App\Auth::user();
$flashes = consume_flashes();
$sections = [
    'dashboard.php' => 'projects',
    'project.php' => 'projects',
    'project-new.php' => 'projects',
    'project-edit.php' => 'projects',
    'import.php' => 'projects',
    'print-preview.php' => 'projects',
    'templates.php' => 'templates',
    'template-new.php' => 'templates',
    'template-edit.php' => 'templates',
    'certificates.php' => 'certificates',
    'api-clients.php' => 'api',
    'audit-logs.php' => 'audit',
    'settings.php' => 'settings',
    'users.php' => 'settings',
    'user-edit.php' => 'settings',
];
$activeSection = $sections[$current] ?? '';
$navigation = [
    ['dashboard.php', 'Projects', 'projects.view', 'projects'],
    ['templates.php', 'Templates', 'templates.view', 'templates'],
    ['certificates.php', 'Certificates', 'certificates.view', 'certificates'],
    ['api-clients.php', 'API Clients', 'api.view', 'api'],
    ['audit-logs.php', 'Audit Logs', 'audit.view', 'audit'],
    ['settings.php', 'Settings', 'settings.view', 'settings'],
];
?><!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title ?? config('app.name')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>">
</head>
<body class="admin-shell">
<div class="admin-layout">
    <aside class="sidebar">
        <img class="admin-logo" src="<?= e(url('assets/logo-light-bg.svg')) ?>" alt="SolutionsIMPACT">
        <nav aria-label="Admin navigation">
            <?php foreach ($navigation as [$file, $label, $permission, $section]): ?>
                <?php if (App\Permissions::can($user, $permission)): ?>
                    <a class="<?= $activeSection === $section ? 'active' : '' ?>"
                       href="<?= e(url('admin/' . $file)) ?>"
                       <?= $activeSection === $section ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-account">
            <span title="<?= e($user['full_name'] ?? '') ?>"><?= e($user['full_name'] ?? '') ?></span>
            <form method="post" action="<?= e(url('admin/logout.php')) ?>">
                <?= App\Csrf::field() ?>
                <button class="text-action" type="submit">Logout</button>
            </form>
        </div>
    </aside>
    <main class="admin-main">
        <?php foreach ($flashes as $flash): ?>
            <div class="notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<script>
if (window.matchMedia('(max-width: 820px)').matches) {
    document.querySelector('.sidebar nav a.active')?.scrollIntoView({block: 'nearest', inline: 'center'});
}
</script>
</body>
</html>
