<?php
$printMargin = (string) setting('print_margin', 'none');
$pageMarginRule = $printMargin === 'default' ? '' : ' margin: 0;';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Project Print Pack</title>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>">
  <style>
    @page landscape { size: A4 landscape;<?= e($pageMarginRule) ?> }
    @page portrait { size: A4 portrait;<?= e($pageMarginRule) ?> }
    .print-sheet.landscape { page: landscape; width: 297mm; height: 210mm; }
    .print-sheet.portrait { page: portrait; width: 210mm; height: 297mm; }
  </style>
</head>
<body class="print-shell">
  <div class="print-actions">
    <a href="<?= e(url('admin/print-preview.php?project_id=' . $projectId . '&selection=' . $selection)) ?>">Back to Project Preview</a>
    <span><?= e(count($certificates)) ?> pages</span>
    <button type="button" onclick="window.print()">Print Project Certificates</button>
  </div>
  <main class="print-pack">
    <?php foreach ($certificates as $cert): $fields = $cert['fields']; ?>
      <div class="print-page-frame <?= e($cert['orientation']) ?>">
        <section class="print-sheet <?= e($cert['orientation']) ?>" style="background:url('<?= e(url('media.php?template=' . $cert['template_id'])) ?>') center/100% 100% no-repeat">
          <?php foreach ($fields as $field): ?>
            <div class="print-dynamic-field" data-max-font-size="<?= e($field['font_size_pt']) ?>" style="left:<?= e($field['x_mm']) ?>mm;top:<?= e($field['y_mm']) ?>mm;width:<?= e($field['width_mm']) ?>mm;font-size:<?= e($field['font_size_pt']) ?>pt;text-align:<?= e($field['align']) ?>"><?= e(certificate_field_value($field['key'], $cert)) ?></div>
          <?php endforeach; ?>
        </section>
      </div>
    <?php endforeach; ?>
  </main>
  <script>
    (() => {
      const fitDynamicFields = () => {
        document.querySelectorAll('.print-dynamic-field').forEach((field) => {
          const maximum = Number.parseFloat(field.dataset.maxFontSize || '12');
          let size = Number.isFinite(maximum) ? maximum : 12;
          field.style.fontSize = `${size}pt`;
          while (field.scrollWidth > field.clientWidth + 1 && size > 6) {
            size -= .5;
            field.style.fontSize = `${size}pt`;
          }
        });
      };
      const fitPages = () => {
        fitDynamicFields();
        const availableWidth = Math.max(1, document.documentElement.clientWidth - 16);
        document.querySelectorAll('.print-page-frame').forEach((frame) => {
          const sheet = frame.querySelector('.print-sheet');
          sheet.style.transform = 'none';
          const scale = Math.min(1, availableWidth / sheet.offsetWidth);
          sheet.style.transform = `scale(${scale})`;
          frame.style.width = `${sheet.offsetWidth * scale}px`;
          frame.style.height = `${sheet.offsetHeight * scale}px`;
        });
      };
      window.addEventListener('resize', fitPages, { passive: true });
      window.addEventListener('load', fitPages);
      window.addEventListener('beforeprint', fitDynamicFields);
      document.fonts?.ready.then(fitPages);
      fitPages();
    })();
  </script>
</body>
</html>
