<?php
$actor = App\Auth::user();
$canManageTarget = App\Permissions::mayManageTarget($actor, $editUser);
$canManageRoles = $canManageTarget && admin_can('roles.manage');
?>
<header class="admin-top">
    <div><p class="admin-kicker"><?= e($editUser['email']) ?></p><h1><?= e($editUser['full_name']) ?></h1></div>
    <a class="secondary-action" href="<?= e(url('admin/users.php')) ?>">Back</a>
</header>

<form class="form-panel" method="post">
    <?= App\Csrf::field() ?>
    <fieldset class="plain-fieldset" <?= $canManageTarget ? '' : 'disabled' ?>>
        <div class="field-grid">
            <label>Role template
                <select name="role" <?= $canManageRoles ? '' : 'disabled' ?>><?php foreach ($roles as $role): ?><option <?= $editUser['role'] === $role ? 'selected' : '' ?>><?= e($role) ?></option><?php endforeach; ?></select>
                <?php if (!$canManageRoles): ?><input type="hidden" name="role" value="<?= e($editUser['role']) ?>"><?php endif; ?>
            </label>
            <label>Status<select name="status"><option <?= $editUser['status'] === 'active' ? 'selected' : '' ?>>active</option><option <?= $editUser['status'] === 'disabled' ? 'selected' : '' ?>>disabled</option></select></label>
            <label>Project access
                <select name="project_access_mode" <?= $canManageRoles ? '' : 'disabled' ?>><option value="all" <?= $editUser['project_access_mode'] === 'all' ? 'selected' : '' ?>>All projects</option><option value="selected" <?= $editUser['project_access_mode'] === 'selected' ? 'selected' : '' ?>>Selected projects</option></select>
                <?php if (!$canManageRoles): ?><input type="hidden" name="project_access_mode" value="<?= e($editUser['project_access_mode']) ?>"><?php endif; ?>
            </label>
            <label>Project IDs
                <input name="project_ids" value="<?= e(implode(',', json_decode((string) $editUser['project_ids_json'], true) ?: [])) ?>" placeholder="1,2,3" <?= $canManageRoles ? '' : 'disabled' ?>>
                <?php if (!$canManageRoles): ?><input type="hidden" name="project_ids" value="<?= e(implode(',', json_decode((string) $editUser['project_ids_json'], true) ?: [])) ?>"><?php endif; ?>
            </label>
            <label class="full">New password (optional)<input name="new_password" type="password" minlength="12" autocomplete="new-password" placeholder="Leave blank to keep current password"></label>
        </div>
        <h2>Per-user overrides</h2>
        <div class="permission-list">
            <?php foreach ($permissionKeys as $key): $value = array_key_exists($key, $overrides) ? ($overrides[$key] ? 'allow' : 'deny') : 'inherit'; ?>
                <div class="setting-row">
                    <span><?= e($key) ?></span>
                    <select name="permission[<?= e($key) ?>]" <?= $canManageRoles ? '' : 'disabled' ?>><option value="inherit" <?= $value === 'inherit' ? 'selected' : '' ?>>Inherit role</option><option value="allow" <?= $value === 'allow' ? 'selected' : '' ?>>Allow</option><option value="deny" <?= $value === 'deny' ? 'selected' : '' ?>>Deny</option></select>
                    <?php if (!$canManageRoles): ?><input type="hidden" name="permission[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endif; ?>
                    <small>Server-side permission</small>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($canManageTarget): ?><div class="action-row"><button class="primary-action">Save User</button></div><?php endif; ?>
    </fieldset>
</form>
