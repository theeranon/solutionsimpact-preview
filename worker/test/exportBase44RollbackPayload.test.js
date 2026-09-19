import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('Base44 rollback payload exporter writes source-preserving rollback jobs', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-base44-rollback-'));
  const batch = path.join(dir, 'batch-0001.jsonl');
  const output = path.join(dir, 'rollback.json');
  await fs.writeFile(batch, [
    JSON.stringify(row('wasabi-a', 'onboard/a.mp4', 'onboard')),
    JSON.stringify(row('wasabi-b', 'elearning/b.mp4', 'elearning'))
  ].join('\n') + '\n');

  const result = await runExporter(batch, output);
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.provider_calls, false);
  assert.equal(parsed.job_count, 2);

  const payload = JSON.parse(await fs.readFile(output, 'utf8'));
  assert.equal(payload.action, 'rollback_batch');
  assert.equal(payload.source_preserved, true);
  assert.equal(payload.jobs[0].restore_playback_from_source, true);
  assert.equal(payload.jobs[1].target_system, 'elearning');
});

function row(jobId, sourceKey, targetSystem) {
  return {
    job_id: jobId,
    source_key: sourceKey,
    target_system: targetSystem,
    provider: 'bunny_stream',
    migration_mode: 'wasabi_url_fetch',
    max_output_resolution: '720p',
    source_preserved: true
  };
}

function runExporter(batch, output) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/exportBase44RollbackPayload.js'], {
      cwd: process.cwd(),
      env: {
        PATH: process.env.PATH,
        HOME: process.env.HOME,
        MIGRATION_BATCH_FILE: batch,
        BASE44_ROLLBACK_PAYLOAD_FILE: output
      },
      stdio: ['ignore', 'pipe', 'pipe']
    });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('close', (code) => resolve({ code, stdout, stderr }));
  });
}
