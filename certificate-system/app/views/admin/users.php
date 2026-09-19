<header class="admin-top">
    <div><p class="admin-kicker">Access control</p><h1>Users & Permissions</h1></div>
    <a class="secondary-action" href="<?= e(url('admin/settings.php')) ?>">Back to Settings</a>
</header>

<form class="form-panel" method="post">
    <?= App\Csrf::field() ?>
    <div class="field-grid">
        <label>Full name<input name="full_name" required maxlength="190"></label>
        <label>Email<input name="email" type="email" required maxlength="190" autocomplete="off"></label>
        <label>Temporary password<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
        <label>Role template<select name="role"><?php foreach ($createRoles as $role): ?><option><?= e($role) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="action-row"><button class="primary-action">Create User</button></div>
</form>

<section class="table-panel">
    <div class="data-row head"><span>User</span><span>Role Template</span><span>Project Access</span><span>Status</span></div>
    <?php foreach ($users as $row): ?>
        <a class="data-row" href="<?= e(url('admin/user-edit.php?id=' . $row['id'])) ?>">
            <span><strong><?= e($row['full_name']) ?></strong><br><small><?= e($row['email']) ?></small></span>
            <span><?= e($row['role']) ?></span>
            <span><?= e($row['project_access_mode']) ?></span>
            <span><i class="status-pill <?= e($row['status']) ?>"><?= e($row['status']) ?></i></span>
        </a>
    <?php endforeach; ?>
</section>
