<?php $canManageSettings=admin_can('settings.manage'); ?>
<form method="post"><?= App\Csrf::field() ?><header class="admin-top compact sticky-page-actions"><div><p class="admin-kicker">System configuration</p><h1>Settings</h1></div><?php if($canManageSettings):?><button class="primary-action" type="submit">Save Changes</button><?php endif;?></header><fieldset class="settings-fieldset" <?= $canManageSettings?'':'disabled' ?>><div class="settings-list">
<section class="settings-section"><div class="settings-section-head"><div><h2>Users & Permissions</h2><p>Role defaults; each user can still have project scope and overrides</p></div><?php if(admin_can('users.manage')):?><a class="secondary-action" href="<?= e(url('admin/users.php')) ?>">Manage Users</a><?php endif;?></div></div>
<div class="setting-row role-reserved"><span>super_admin</span><small>Reserved system role with full access</small></div>
<div class="role-definition-list" id="role-definition-list" data-next-index="<?= count($roleDefinitions) ?>">
<?php $roleIndex=0; foreach($roleDefinitions as $roleName=>$rolePermissions): ?>
<div class="role-definition-row" data-role-definition>
    <div class="role-definition-head"><label>Role name<input name="role_definitions[<?= $roleIndex ?>][name]" value="<?= e($roleName) ?>" pattern="[a-z][a-z0-9_]{1,29}" required <?= $canManageRoles?'':'disabled' ?>></label><?php if($canManageRoles):?><button class="icon-action role-remove" type="button" title="Remove role" aria-label="Remove role">&times;</button><?php endif;?></div>
    <div class="role-permission-grid"><?php foreach($permissionKeys as $permission):?><label><input type="checkbox" name="role_definitions[<?= $roleIndex ?>][permissions][]" value="<?= e($permission) ?>" <?= in_array($permission,$rolePermissions,true)?'checked':'' ?> <?= $canManageRoles?'':'disabled' ?>> <?= e($permission) ?></label><?php endforeach;?></div>
</div>
<?php $roleIndex++; endforeach; ?>
</div>
<?php if($canManageRoles):?><button class="secondary-action role-add" type="button" id="add-role">Add Role</button><?php endif;?>
</section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Certificate Numbering</h2><p>One locked sequence across every project</p></div></div><div class="setting-row"><label>Prefix</label><input name="prefix" value="<?= e($sequence['prefix']) ?>"><small>Example: <?= e($sequence['prefix'].str_pad((string)$sequence['next_value'],(int)$sequence['padding'],'0',STR_PAD_LEFT)) ?></small></div><div class="setting-row"><label>Digits</label><input name="padding" type="number" min="1" max="12" value="<?= e($sequence['padding']) ?>"><small>Zero-padded running number</small></div><div class="setting-row"><label>Next number</label><input name="next_value" type="number" value="<?= e($sequence['next_value']) ?>"><small>Cannot move below issued numbers</small></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Certificate Rules</h2><p>Editable values used by forms and validation</p></div></div><div class="setting-row"><label>Certificate types</label><input name="certificate_types" value="<?= e($settings['certificate_types']??'e-learning, workshop, skill qualification, certified rank') ?>"><small>Comma separated</small></div><div class="setting-row"><label>Project statuses</label><input name="project_statuses" value="<?= e($settings['project_statuses']??'draft, active, locked, archived') ?>"><small>Every available project status</small></div><div class="setting-row"><label>Roster editable</label><input name="project_editable_statuses" value="<?= e($settings['project_editable_statuses']??'draft, active') ?>"><small>Statuses that allow participant and template changes</small></div><div class="setting-row"><label>Certificate issuance</label><input name="project_issuable_statuses" value="<?= e($settings['project_issuable_statuses']??'active') ?>"><small>Statuses that allow Admin and API issuance</small></div><div class="setting-row"><label>Template field types</label><input name="template_field_types" value="<?= e($settings['template_field_types']??'learner_full_name, course_name, instructor_name, issue_date, cert_no, project_name, custom') ?>"><small>Allowed designer fields</small></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Public Verification</h2><p>Fields displayed for a valid certificate</p></div></div><div class="setting-row"><span>Visible fields</span><div class="check-list"><?php foreach(['full_name'=>'Full name','course_name'=>'Course','issue_date'=>'Issue date','certificate_type'=>'Certificate type','project'=>'Project','instructor_name'=>'Instructor'] as $key=>$label):?><label><input type="checkbox" name="public_fields[]" value="<?= e($key) ?>" <?= in_array($key,$publicFields,true)?'checked':'' ?>> <?= e($label) ?></label><?php endforeach;?></div></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Print Defaults</h2><p>A4 HTML browser print</p></div></div><div class="setting-row"><label>Margin</label><select name="print_margin"><option value="none">None / Borderless</option><option value="default" <?= ($settings['print_margin']??'')==='default'?'selected':'' ?>>Browser default</option></select><small>Orientation comes from each template</small></div><div class="setting-row"><label>Pack size</label><input name="print_pack_limit" type="number" min="1" max="500" value="<?= e($settings['print_pack_limit']??100) ?>"><small>Certificates per preview and browser print batch</small></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>API Modes & Scopes</h2><p>Defaults for new external clients</p></div><?php if(admin_can('api.view')):?><a class="secondary-action" href="<?= e(url('admin/api-clients.php')) ?>"><?= admin_can('api.manage')?'Manage':'View' ?> Clients</a><?php endif;?></div><div class="setting-row"><label>Default issue mode</label><select name="api_default_mode"><?php foreach(['reserve_only','issue_immediate','issue_pending_review'] as $mode):?><option <?= ($settings['api_default_mode']??'issue_pending_review')===$mode?'selected':'' ?>><?= e($mode) ?></option><?php endforeach;?></select><small>Client-specific mode may override</small></div><div class="setting-row"><label>Default rate limit</label><input name="api_rate_limit" type="number" min="1" max="10000" value="<?= e($settings['api_rate_limit']??120) ?>"><small>Requests per minute</small></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Import Mapping</h2><p>Allowed CSV column contract</p></div></div><div class="setting-row"><label>Columns</label><input name="import_mapping" value="<?= e($settings['import_mapping']??'full_name,email,external_id,cert_no,issue_date') ?>"><small>full_name is required; add custom metadata columns here before import</small></div></section>
<section class="settings-section"><div class="settings-section-head"><div><h2>Brand</h2><p>Public certificate identity</p></div></div><div class="setting-row"><label>Issuer name</label><input name="issuer_name" value="<?= e($settings['issuer_name']??config('app.name')) ?>"><small>Shown on public verification</small></div></section>
</div></fieldset></form>
<?php if($canManageRoles):?>
<template id="role-definition-template"><div class="role-definition-row" data-role-definition><div class="role-definition-head"><label>Role name<input name="role_definitions[__INDEX__][name]" pattern="[a-z][a-z0-9_]{1,29}" required></label><button class="icon-action role-remove" type="button" title="Remove role" aria-label="Remove role">&times;</button></div><div class="role-permission-grid"><?php foreach($permissionKeys as $permission):?><label><input type="checkbox" name="role_definitions[__INDEX__][permissions][]" value="<?= e($permission) ?>"> <?= e($permission) ?></label><?php endforeach;?></div></div></template>
<script>
(() => {
    const list = document.getElementById('role-definition-list');
    const template = document.getElementById('role-definition-template');
    const add = document.getElementById('add-role');
    if (!list || !template || !add) return;
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('.role-remove');
        if (remove) remove.closest('[data-role-definition]')?.remove();
    });
    add.addEventListener('click', () => {
        const index = Number(list.dataset.nextIndex || 0);
        list.dataset.nextIndex = String(index + 1);
        const html = template.innerHTML.replaceAll('__INDEX__', String(index));
        list.insertAdjacentHTML('beforeend', html);
        list.lastElementChild?.querySelector('input')?.focus();
    });
})();
</script>
<?php endif;?>
