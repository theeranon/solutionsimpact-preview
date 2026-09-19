import test from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';

test('status report summarizes local readiness without provider calls', async () => {
  const result = await runReport();
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.provider_calls, false);
  assert.equal(parsed.live_complete, false);
  assert.equal(parsed.local_ready_for_provider_setup, true);
  assert.equal(parsed.missing_files.length, 0);
  assert.equal(parsed.missing_scripts.length, 0);
  assert.equal(parsed.remaining_external_gates.includes('Bunny company account login'), true);
});

function runReport() {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/statusReport.js'], {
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
