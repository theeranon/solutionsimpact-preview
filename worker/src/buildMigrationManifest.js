import fs from 'node:fs/promises';
import crypto from 'node:crypto';

const inputPath = process.env.MIGRATION_KEYS_FILE;
const outputPath = process.env.MIGRATION_MANIFEST_FILE || 'migration-manifest.jsonl';
const targetSystem = process.env.MIGRATION_TARGET_SYSTEM || 'onboard';

if (!inputPath) {
  console.error(JSON.stringify({ ok: false, error: 'Missing MIGRATION_KEYS_FILE' }));
  process.exit(1);
}

try {
  const raw = await fs.readFile(inputPath, 'utf8');
  const keys = raw
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter((line) => line && !line.startsWith('#'));

  const seen = new Set();
  const rows = [];
  const duplicates = [];

  for (const key of keys) {
    if (seen.has(key)) {
      duplicates.push(key);
      continue;
    }
    seen.add(key);

    const id = `wasabi-${hash(key)}`;
    rows.push({
      job_id: id,
      source_key: key,
      title: key.split('/').pop() || key,
      target_system: targetSystem,
      provider: 'bunny_stream',
      migration_mode: 'wasabi_url_fetch',
      max_output_resolution: '720p',
      source_preserved: true
    });
  }

  await fs.writeFile(outputPath, rows.map((row) => JSON.stringify(row)).join('\n') + (rows.length ? '\n' : ''));

  console.log(JSON.stringify({
    ok: true,
    input_path: inputPath,
    output_path: outputPath,
    row_count: rows.length,
    duplicate_count: duplicates.length,
    duplicates
  }));
} catch (error) {
  console.error(JSON.stringify({ ok: false, error: String(error.message || error) }));
  process.exit(1);
}

function hash(value) {
  return crypto.createHash('sha256').update(value).digest('hex').slice(0, 16);
}
