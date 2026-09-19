import fs from 'node:fs/promises';

const batchPath = process.env.MIGRATION_BATCH_FILE;
const outputPath = process.env.BASE44_ROLLBACK_PAYLOAD_FILE || 'base44-rollback-payload.json';
const reason = process.env.BASE44_ROLLBACK_REASON || 'rollback_requested';

if (!batchPath) {
  console.error(JSON.stringify({
    ok: false,
    error: 'Missing MIGRATION_BATCH_FILE',
    provider_calls: false
  }));
  process.exit(1);
}

try {
  const rows = (await fs.readFile(batchPath, 'utf8'))
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => JSON.parse(line));

  const payload = {
    provider: 'bunny_stream',
    action: 'rollback_batch',
    reason,
    source_preserved: true,
    jobs: rows.map((row) => ({
      idempotency_key: row.job_id,
      source_key: row.source_key,
      target_system: row.target_system || 'onboard',
      rollback_status: 'rollback_requested',
      restore_playback_from_source: true
    }))
  };

  await fs.writeFile(outputPath, JSON.stringify(payload, null, 2));

  console.log(JSON.stringify({
    ok: true,
    batch_path: batchPath,
    output_path: outputPath,
    job_count: payload.jobs.length,
    provider_calls: false
  }));
} catch (error) {
  console.error(JSON.stringify({
    ok: false,
    batch_path: batchPath,
    error: String(error.message || error),
    provider_calls: false
  }));
  process.exit(1);
}
