import fs from 'node:fs/promises';

const manifestPath = process.env.MIGRATION_MANIFEST_FILE || 'migration-manifest.jsonl';
const allowedExtensions = ['.mp4', '.mov', '.m4v', '.webm'];

try {
  const text = await fs.readFile(manifestPath, 'utf8');
  const rows = text
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line, index) => parseRow(line, index + 1));

  const failures = [];
  const seenKeys = new Set();

  for (const row of rows) {
    const prefix = `line ${row.__line}`;
    if (!row.source_key) failures.push(`${prefix}:source_key`);
    if (seenKeys.has(row.source_key)) failures.push(`${prefix}:duplicate_source_key`);
    seenKeys.add(row.source_key);
    if (!hasAllowedExtension(row.source_key)) failures.push(`${prefix}:unsupported_extension`);
    if (row.provider !== 'bunny_stream') failures.push(`${prefix}:provider`);
    if (row.migration_mode !== 'wasabi_url_fetch') failures.push(`${prefix}:migration_mode`);
    if (row.max_output_resolution !== '720p') failures.push(`${prefix}:max_output_resolution`);
    if (row.source_preserved !== true) failures.push(`${prefix}:source_preserved`);
  }

  console.log(JSON.stringify({
    ok: failures.length === 0,
    manifest_path: manifestPath,
    row_count: rows.length,
    failures,
    provider_calls: false
  }));

  process.exit(failures.length === 0 ? 0 : 1);
} catch (error) {
  console.error(JSON.stringify({
    ok: false,
    manifest_path: manifestPath,
    error: String(error.message || error),
    provider_calls: false
  }));
  process.exit(1);
}

function parseRow(line, lineNumber) {
  const row = JSON.parse(line);
  return { ...row, __line: lineNumber };
}

function hasAllowedExtension(sourceKey = '') {
  const lower = sourceKey.toLowerCase();
  return allowedExtensions.some((extension) => lower.endsWith(extension));
}
