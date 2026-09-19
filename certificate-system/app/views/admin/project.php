<?php
$projectId = (int) $project['id'];
$canManageProject = admin_can('projects.manage', $projectId);
$canImport = admin_can('certificates.import', $projectId);
$canIssue = admin_can('certificates.issue', $projectId);
$canPrint = admin_can('certificates.print', $projectId);
$canVoid = admin_can('certificates.void', $projectId);
$projectIsEditable = in_array($project['status'], project_editable_statuses(), true);
$canManageRoster = $canManageProject && $projectIsEditable;
$canImportNow = $canImport && $projectIsEditable;
$canIssueNow = $canIssue && in_array($project['status'], project_issuable_statuses(), true);
$hasBulkActions = $canManageRoster || $canIssueNow || $canPrint || $canVoid;
?>
<header class="admin-top compact">
    <div>
        <p class="admin-kicker"><?= e($project['project_code']) ?></p>
        <h1><?= e($project['name']) ?></h1>
    </div>
    <?php if ($canManageProject || $canPrint): ?>
        <div class="inline-actions">
            <?php if ($canManageProject): ?><a class="secondary-action" href="<?= e(url('admin/project-edit.php?id=' . $projectId)) ?>">Edit Project</a><?php endif; ?>
            <?php if ($canPrint): ?><a class="secondary-action" href="<?= e(url('admin/print-preview.php?project_id=' . $projectId)) ?>">Preview Project Print</a><?php endif; ?>
        </div>
    <?php endif; ?>
</header>

<section class="project-strip">
    <div><span>Type</span><strong><?= e($project['certificate_type']) ?></strong></div>
    <div><span>Template</span><strong><?= e($project['template_name'] ?: 'Not selected') ?></strong></div>
    <div><span>Course</span><strong><?= e($project['course_name']) ?></strong></div>
    <div><span>Status</span><strong><?= e($project['status']) ?></strong></div>
</section>

<?php if ($canManageRoster): ?>
    <section class="form-panel compact-form">
        <form class="inline-form" method="post">
            <?= App\Csrf::field() ?>
            <input type="hidden" name="action" value="add_participant">
            <input name="full_name" placeholder="Learner full name" required>
            <input name="email" type="email" placeholder="Email">
            <input name="external_id" placeholder="External ID">
            <button class="primary-action" type="submit">Add Participant</button>
        </form>
    </section>
<?php endif; ?>

<form method="post" class="table-panel project-participants">
    <?= App\Csrf::field() ?>
    <div class="<?= $hasBulkActions ? 'project-actions-sticky' : '' ?>">
        <div class="panel-head">
            <div>
                <h2>Participants</h2>
                <p class="panel-sub"><?= count($participants) ?> records · issue and print stay inside this project</p>
            </div>
            <?php if ($canImportNow || $canIssueNow || $canPrint): ?>
                <div class="inline-actions">
                    <?php if ($canImportNow): ?><a class="secondary-action" data-mobile-label="Import" href="<?= e(url('admin/import.php?project_id=' . $projectId)) ?>">Import CSV</a><?php endif; ?>
                    <?php if ($canIssueNow): ?><button class="primary-action" data-mobile-label="Issue" name="action" value="issue" type="submit">Issue Selected</button><?php endif; ?>
                    <?php if ($canPrint): ?><button class="secondary-action" data-mobile-label="Preview" name="action" value="preview" type="submit">Preview Selected</button><?php endif; ?>
                    <?php if ($canPrint): ?><a class="secondary-action" data-mobile-label="Print All" href="<?= e(url('admin/print-preview.php?project_id=' . $projectId)) ?>">Preview All Issued</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($canManageRoster || $canVoid): ?>
            <div class="selection-bar">
                <strong>Bulk actions</strong>
                <?php if ($canManageRoster): ?>
                    <button name="action" value="select" formaction="<?= e(url('admin/participants-bulk-edit.php?project_id=' . $projectId)) ?>">Edit selected</button>
                    <select name="template_id" aria-label="Template override">
                        <option value="">Template override</option>
                        <?php foreach ($templates as $template): ?><option value="<?= e($template['id']) ?>"><?= e($template['name']) ?></option><?php endforeach; ?>
                    </select>
                    <button name="action" value="override_template">Apply</button>
                <?php endif; ?>
                <?php if ($canVoid): ?><button class="danger-action" name="action" value="void" onclick="return confirm('Void certificates for selected participants?')">Void</button><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="table-scroll">
        <div class="data-row participant head <?= $hasBulkActions ? '' : 'participant-readonly' ?>">
            <?php if ($hasBulkActions): ?><span><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('[name=&quot;participant_ids[]&quot;]').forEach(c=>c.checked=this.checked)"></span><?php endif; ?>
            <span>Name</span><span>Cert No.</span><span>External ID</span><span>Status</span>
        </div>
        <?php foreach ($participants as $participant): ?>
            <div class="data-row participant <?= $hasBulkActions ? '' : 'participant-readonly' ?>">
                <?php if ($hasBulkActions): ?><span><input type="checkbox" name="participant_ids[]" value="<?= e($participant['id']) ?>"></span><?php endif; ?>
                <span><strong><?= e($participant['full_name']) ?></strong><br><small><?= e($participant['email']) ?></small></span>
                <span><?= e($participant['cert_no'] ?: '-') ?></span>
                <span><?= e($participant['external_id'] ?: '-') ?></span>
                <span><i class="status-pill <?= e($participant['certificate_status'] ?: $participant['status']) ?>"><?= e($participant['certificate_status'] ?: $participant['status']) ?></i></span>
            </div>
        <?php endforeach; ?>
        <?php if (!$participants): ?><p class="empty-state">Add participants to begin.</p><?php endif; ?>
    </div>
</form>
