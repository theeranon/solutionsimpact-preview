import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

test('redacted env report fingerprints secrets without printing values', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-env-redact-'));
  const envFile = path.join(dir, 'worker.env');
  const tokenKey = 'BASE44_WORKER_' + 'TOKEN';
  const bunnyKey = 'BUNNY_STREAM_' + 'API_KEY';
  const tokenValue = 'dummy-token-value-for-redaction-test';
  const bunnyValue = 'dummy-api-value-for-redaction-test';
  await fs.writeFile(envFile, [
    `${tokenKey}=${tokenValue}`,
    `${bunnyKey}=${bunnyValue}`,
    'BUNNY_STREAM_CDN_HOSTNAME=vz-example.b-cdn.net',
    'BASE44_WORKER_API_BASE_URL=https://example.com/api?token=leaky'
  ].join('\n'));

  const result = await runReport(envFile);
  assert.equal(result.code, 0, result.stderr);
  assert.equal(result.stdout.includes(tokenValue), false);
  assert.equal(result.stdout.includes(bunnyValue), false);
  assert.equal(result.stdout.includes('token=leaky'), false);

  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.redacted, true);
  assert.equal(parsed.keys.BASE44_WORKER_TOKEN.present, true);
  assert.equal(typeof parsed.keys.BASE44_WORKER_TOKEN.fingerprint, 'string');
  assert.equal(parsed.keys.BASE44_WORKER_API_BASE_URL.value.includes('token=[redacted]'), true);
});

function runReport(envFile) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/redactEnvReport.js'], {
      cwd: process.cwd(),
      env: {
        PATH: process.env.PATH,
        HOME: process.env.HOME,
        WORKER_ENV_FILE: envFile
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
