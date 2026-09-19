<header class="admin-top compact">
  <div>
    <p class="admin-kicker"><a href="<?= e(url('admin/dashboard.php')) ?>">Projects</a> / <a href="<?= e(url('admin/project.php?id=' . $project['id'])) ?>"><?= e($project['project_code']) ?></a> / Print</p>
    <h1><?= e($project['name']) ?> <span class="title-muted">Print Preview</span></h1>
  </div>
  <div class="inline-actions">
    <a class="secondary-action" href="<?= e(url('admin/project.php?id=' . $project['id'])) ?>">Back</a>
    <?php if ($printToken): ?><a class="primary-action" href="<?= e(url('admin/print-pack.php?project_id=' . $project['id'] . '&selection=' . $printToken)) ?>">Open Print Pack</a><?php endif; ?>
  </div>
</header>
<section class="print-scope">
  <div><span>Project</span><strong><?= e($project['project_code'] . ' · ' . $project['name']) ?></strong></div>
  <div><span>Current pack</span><strong><?= count($certificates) ?> certificates</strong></div>
  <div><span>Scope</span><strong><?= $isSelection ? 'Selected records' : 'All issued · batch ' . $page . '/' . $pageCount ?></strong></div>
  <div><span>Pack limit</span><strong><?= e($limit) ?> pages</strong></div>
</section>
<?php if (!$isSelection && $pageCount > 1): ?>
  <nav class="print-pagination" aria-label="Print batches">
    <?php if ($page > 1): ?><a class="secondary-action" href="<?= e(url('admin/print-preview.php?project_id=' . $project['id'] . '&page=' . ($page - 1))) ?>">Previous Pack</a><?php endif; ?>
    <span><?= e($total) ?> issued · pack <?= e($page) ?> of <?= e($pageCount) ?></span>
    <?php if ($page < $pageCount): ?><a class="secondary-action" href="<?= e(url('admin/print-preview.php?project_id=' . $project['id'] . '&page=' . ($page + 1))) ?>">Next Pack</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php if (!$certificates): ?>
  <p class="empty-state">No issued certificates in this selection.</p>
<?php else: ?>
  <section class="preview-layout">
    <aside class="preview-list">
      <p class="list-title">This project · <?= count($certificates) ?> pages</p>
      <?php foreach ($certificates as $index => $cert): ?>
        <a class="<?= $index === 0 ? 'active' : '' ?>" href="#cert-<?= e($cert['id']) ?>">
          <span><?= $index + 1 ?></span><strong><?= e($cert['cert_no']) ?></strong><small><?= e($cert['learner_full_name']) ?></small>
        </a>
      <?php endforeach; ?>
    </aside>
    <div class="preview-stage">
      <?php foreach ($certificates as $cert): $fields = $cert['fields']; ?>
        <div id="cert-<?= e($cert['id']) ?>" class="preview-sheet" style="aspect-ratio:<?= e($cert['page_width_mm']) ?>/<?= e($cert['page_height_mm']) ?>;background-image:url('<?= e(url('media.php?template=' . $cert['template_id'])) ?>');background-size:100% 100%;">
          <?php foreach ($fields as $field): ?>
            <div class="preview-cert-field" style="left:<?= e($field['x_mm'] / $cert['page_width_mm'] * 100) ?>%;top:<?= e($field['y_mm'] / $cert['page_height_mm'] * 100) ?>%;width:<?= e($field['width_mm'] / $cert['page_width_mm'] * 100) ?>%;font-size:clamp(8px,<?= e($field['font_size_pt'] / 8) ?>cqw,<?= e($field['font_size_pt']) ?>pt);text-align:<?= e($field['align']) ?>"><?= e(certificate_field_value($field['key'], $cert)) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
