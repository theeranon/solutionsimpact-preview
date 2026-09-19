import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('manifest builder writes unique Wasabi migration jobs', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-manifest-'));
  const input = path.join(dir, 'keys.txt');
  const output = path.join(dir, 'manifest.jsonl');
  await fs.writeFile(input, [
    '# source keys',
    'onboard/video-a.mp4',
    'onboard/video-b.mp4',
    'onboard/video-a.mp4',
    ''
  ].join('\n'));

  const result = await runNode(['src/buildMigrationManifest.js'], {
    ...process.env,
    MIGRATION_KEYS_FILE: input,
    MIGRATION_MANIFEST_FILE: output
  });

  assert.equal(result.code, 0);
  const summary = JSON.parse(result.stdout.trim());
  assert.equal(summary.row_count, 2);
  assert.equal(summary.duplicate_count, 1);

  const rows = (await fs.readFile(output, 'utf8'))
    .trim()
    .split('\n')
    .map((line) => JSON.parse(line));

  assert.equal(rows[0].source_key, 'onboard/video-a.mp4');
  assert.equal(rows[0].provider, 'bunny_stream');
  assert.equal(rows[0].source_preserved, true);
});

function runNode(args, env) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, args, {
      cwd: process.cwd(),
      env,
      stdio: ['ignore', 'pipe', 'pipe']
    });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('close', (code) => resolve({ code, stdout, stderr }));
  });
}
