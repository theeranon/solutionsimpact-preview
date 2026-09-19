<header class="admin-top">
    <div><p class="admin-kicker">External integrations</p><h1>API Clients</h1></div>
</header>

<?php if (admin_can('api.manage')): ?>
    <form class="form-panel" method="post">
        <?= App\Csrf::field() ?>
        <div class="field-grid">
            <label>Client name<input name="name" required maxlength="190"></label>
            <label>Issue mode<select name="issue_mode"><?php foreach (['reserve_only', 'issue_immediate', 'issue_pending_review'] as $mode): ?><option <?= $apiDefaultMode === $mode ? 'selected' : '' ?>><?= e($mode) ?></option><?php endforeach; ?></select></label>
            <label>Allowed Project IDs<input name="project_ids" placeholder="1,2 (blank = all)"></label>
            <label>Rate limit / minute<input name="rate_limit" type="number" value="<?= e($apiRateLimit) ?>" min="1" max="10000"></label>
            <label class="full">Scopes<span class="check-list">
                <label><input type="checkbox" name="scopes[]" value="verify" checked> verify</label>
                <label><input type="checkbox" name="scopes[]" value="reserve"> reserve</label>
                <label><input type="checkbox" name="scopes[]" value="issue"> issue</label>
                <label><input type="checkbox" name="scopes[]" value="batch_issue"> batch_issue</label>
            </span></label>
        </div>
        <div class="action-row"><button class="primary-action">Create API Client</button></div>
    </form>
<?php endif; ?>

<section class="table-panel">
    <div class="data-row head"><span>Client</span><span>Mode</span><span>Scopes</span><span>Status</span></div>
    <?php foreach ($clients as $client): ?>
        <div class="data-row">
            <span><strong><?= e($client['name']) ?></strong><br><small><?= e($client['key_prefix']) ?>...</small></span>
            <span><?= e($client['issue_mode']) ?></span>
            <span><?= e(implode(', ', json_decode($client['scopes_json'], true) ?: [])) ?></span>
            <span>
                <i class="status-pill <?= e($client['status']) ?>"><?= e($client['status']) ?></i>
                <?php if ($client['status'] === 'active' && admin_can('api.manage')): ?>
                    <form class="inline-form" method="post">
                        <?= App\Csrf::field() ?>
                        <input type="hidden" name="action" value="disable">
                        <input type="hidden" name="client_id" value="<?= e($client['id']) ?>">
                        <button class="text-action" type="submit">Disable</button>
                    </form>
                <?php endif; ?>
            </span>
        </div>
    <?php endforeach; ?>
</section>
