import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('migration batch planner writes bounded batch files and summary', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-batches-'));
  const manifest = path.join(dir, 'manifest.jsonl');
  const outputDir = path.join(dir, 'batches');
  await fs.writeFile(manifest, [
    row('onboard/a.mp4'),
    row('onboard/b.mp4'),
    row('onboard/c.mp4'),
    row('onboard/d.mp4'),
    row('onboard/e.mp4')
  ].map((item) => JSON.stringify(item)).join('\n') + '\n');

  const result = await runPlanner({
    MIGRATION_MANIFEST_FILE: manifest,
    MIGRATION_BATCH_DIR: outputDir,
    MIGRATION_BATCH_SIZE: '2'
  });

  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.provider_calls, false);
  assert.equal(parsed.batch_count, 3);

  const summary = JSON.parse(await fs.readFile(path.join(outputDir, 'summary.json'), 'utf8'));
  assert.equal(summary.batches[0].row_count, 2);
  assert.equal(summary.batches[2].row_count, 1);
});

test('migration batch planner rejects oversized batches', async () => {
  const result = await runPlanner({ MIGRATION_BATCH_SIZE: '500' });
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stderr);
  assert.equal(parsed.ok, false);
  assert.equal(parsed.provider_calls, false);
});

function row(sourceKey) {
  return {
    job_id: `job-${sourceKey}`,
    source_key: sourceKey,
    provider: 'bunny_stream',
    migration_mode: 'wasabi_url_fetch',
    max_output_resolution: '720p',
    source_preserved: true
  };
}

function runPlanner(env) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/planMigrationBatches.js'], {
      cwd: process.cwd(),
      env: {
        PATH: process.env.PATH,
        HOME: process.env.HOME,
        ...env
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
