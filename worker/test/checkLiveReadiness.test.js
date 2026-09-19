import test from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';

test('live readiness fails closed without real env and Base44 project evidence', async () => {
  const result = await runReadiness();
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, false);
  assert.equal(parsed.provider_calls, false);
  assert.equal(parsed.failed.includes('strict env validation'), true);
  assert.equal(parsed.failed.includes('Base44 project guard'), true);
});

function runReadiness() {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/checkLiveReadiness.js'], {
      cwd: process.cwd(),
      env: {
        PATH: process.env.PATH,
        HOME: process.env.HOME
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
