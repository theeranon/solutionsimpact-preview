import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('migration manifest validator accepts safe Bunny rows', async () => {
  const manifest = await writeManifest([
    safeRow('onboard/video-a.mp4'),
    safeRow('elearning/video-b.mov')
  ]);

  const result = await runValidator(manifest);
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.row_count, 2);
  assert.equal(parsed.provider_calls, false);
});

test('migration manifest validator rejects unsafe rows', async () => {
  const manifest = await writeManifest([
    safeRow('onboard/video-a.mp4'),
    { ...safeRow('onboard/video-a.mp4'), source_preserved: false },
    { ...safeRow('onboard/not-video.pdf'), max_output_resolution: '1080p' }
  ]);

  const result = await runValidator(manifest);
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, false);
  assert.equal(parsed.failures.includes('line 2:duplicate_source_key'), true);
  assert.equal(parsed.failures.includes('line 2:source_preserved'), true);
  assert.equal(parsed.failures.includes('line 3:unsupported_extension'), true);
  assert.equal(parsed.failures.includes('line 3:max_output_resolution'), true);
});

async function writeManifest(rows) {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-manifest-validate-'));
  const manifest = path.join(dir, 'manifest.jsonl');
  await fs.writeFile(manifest, rows.map((row) => JSON.stringify(row)).join('\n') + '\n');
  return manifest;
}

function safeRow(sourceKey) {
  return {
    job_id: `job-${sourceKey}`,
    source_key: sourceKey,
    provider: 'bunny_stream',
    migration_mode: 'wasabi_url_fetch',
    max_output_resolution: '720p',
    source_preserved: true
  };
}

function runValidator(manifest) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/validateMigrationManifest.js'], {
      cwd: process.cwd(),
      env: {
        PATH: process.env.PATH,
        HOME: process.env.HOME,
        MIGRATION_MANIFEST_FILE: manifest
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
