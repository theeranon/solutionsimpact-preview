import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('env validator accepts template-safe defaults without printing secrets', async () => {
  const result = await runNode(['src/validateEnvFile.js'], { WORKER_ENV_FILE: '.env.example' });
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.strict, false);
  assert.equal(parsed.redacted, true);
  assert.equal(result.stdout.includes('replace-in-secret-store-or-600-env-file'), false);
});

test('env validator rejects placeholders in strict mode', async () => {
  const result = await runNode(['src/validateEnvFile.js'], {
    WORKER_ENV_FILE: '.env.example',
    STRICT_ENV_VALIDATION: 'yes'
  });
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, false);
  assert.equal(parsed.strict, true);
  assert.equal(parsed.placeholders.includes('BUNNY_STREAM_API_KEY'), true);
});

test('env validator rejects unsafe Bunny flags', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-env-'));
  const envFile = path.join(dir, 'worker.env');
  const template = await fs.readFile('.env.example', 'utf8');
  await fs.writeFile(envFile, template.replace('BUNNY_OUTPUT_4K_ENABLED=false', 'BUNNY_OUTPUT_4K_ENABLED=true'));

  const result = await runNode(['src/validateEnvFile.js'], { WORKER_ENV_FILE: envFile });
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.unsafe.includes('BUNNY_OUTPUT_4K_ENABLED'), true);
});

function runNode(args, env) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, args, {
      cwd: process.cwd(),
      env: { ...process.env, ...env },
      stdio: ['ignore', 'pipe', 'pipe']
    });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('close', (code) => resolve({ code, stdout, stderr }));
  });
}
