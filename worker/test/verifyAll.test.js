import test from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';

test('verify all bundle passes without provider calls', async () => {
  const result = await runNode(['src/verifyAll.js']);
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.provider_calls, false);
});

function runNode(args) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, args, {
      cwd: process.cwd(),
      env: { ...process.env, VERIFY_ALL_SKIP_NESTED_TEST: 'yes' },
      stdio: ['ignore', 'pipe', 'pipe']
    });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('close', (code) => resolve({ code, stdout, stderr }));
  });
}
