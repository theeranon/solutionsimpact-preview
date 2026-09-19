import fs from 'node:fs/promises';
import path from 'node:path';

const manifestPath = process.env.MIGRATION_MANIFEST_FILE || 'migration-manifest.jsonl';
const outputDir = process.env.MIGRATION_BATCH_DIR || 'migration-batches';
const batchSize = Number(process.env.MIGRATION_BATCH_SIZE || 5);

if (!Number.isInteger(batchSize) || batchSize < 1 || batchSize > 50) {
  console.error(JSON.stringify({
    ok: false,
    error: 'MIGRATION_BATCH_SIZE must be an integer from 1 to 50',
    provider_calls: false
  }));
  process.exit(1);
}

try {
  const text = await fs.readFile(manifestPath, 'utf8');
  const rows = text
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => JSON.parse(line));

  await fs.mkdir(outputDir, { recursive: true });

  const batches = [];
  for (let index = 0; index < rows.length; index += batchSize) {
    const batchRows = rows.slice(index, index + batchSize);
    const batchNumber = batches.length + 1;
    const fileName = `batch-${String(batchNumber).padStart(4, '0')}.jsonl`;
    const filePath = path.join(outputDir, fileName);
    await fs.writeFile(filePath, batchRows.map((row) => JSON.stringify(row)).join('\n') + '\n');
    batches.push({
      batch: batchNumber,
      path: filePath,
      row_count: batchRows.length,
      first_source_key: batchRows[0]?.source_key || null,
      last_source_key: batchRows.at(-1)?.source_key || null
    });
  }

  const summaryPath = path.join(outputDir, 'summary.json');
  await fs.writeFile(summaryPath, JSON.stringify({
    manifest_path: manifestPath,
    batch_size: batchSize,
    total_rows: rows.length,
    batch_count: batches.length,
    batches
  }, null, 2));

  console.log(JSON.stringify({
    ok: true,
    manifest_path: manifestPath,
    output_dir: outputDir,
    summary_path: summaryPath,
    total_rows: rows.length,
    batch_size: batchSize,
    batch_count: batches.length,
    provider_calls: false
  }));
} catch (error) {
  console.error(JSON.stringify({
    ok: false,
    manifest_path: manifestPath,
    error: String(error.message || error),
    provider_calls: false
  }));
  process.exit(1);
}
