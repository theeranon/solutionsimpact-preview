<header class="admin-top compact">
    <div>
        <p class="admin-kicker"><?= e($project['project_code']) ?> / Participants</p>
        <h1>Bulk Edit</h1>
    </div>
    <a class="secondary-action" href="<?= e(url('admin/project.php?id=' . $project['id'])) ?>">Cancel</a>
</header>

<p class="notice">Changes update the project roster only. Certificates already issued keep their original name, course, date, and template.</p>

<form class="table-panel bulk-edit-panel" method="post">
    <?= App\Csrf::field() ?>
    <input type="hidden" name="project_id" value="<?= e($project['id']) ?>">
    <input type="hidden" name="action" value="save">
    <?php foreach ($participantIds as $participantId): ?>
        <input type="hidden" name="participant_ids[]" value="<?= e($participantId) ?>">
    <?php endforeach; ?>
    <div class="table-scroll">
        <div class="data-row participant-edit head"><span>Full name</span><span>Email</span><span>External ID</span><span>Template override</span></div>
        <?php foreach ($participants as $participant): ?>
            <div class="data-row participant-edit">
                <span><input name="participants[<?= e($participant['id']) ?>][full_name]" value="<?= e($participant['full_name']) ?>" required></span>
                <span><input name="participants[<?= e($participant['id']) ?>][email]" type="email" value="<?= e($participant['email']) ?>"></span>
                <span><input name="participants[<?= e($participant['id']) ?>][external_id]" value="<?= e($participant['external_id']) ?>"></span>
                <span><select name="participants[<?= e($participant['id']) ?>][template_id]"><option value="">Project default</option><?php foreach ($templates as $template): ?><option value="<?= e($template['id']) ?>" <?= (int) $participant['template_id'] === (int) $template['id'] ? 'selected' : '' ?>><?= e($template['name']) ?></option><?php endforeach; ?></select></span>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="action-row"><button class="primary-action" type="submit">Save <?= e(count($participants)) ?> Participants</button></div>
</form>
