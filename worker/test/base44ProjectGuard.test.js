import test from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';

test('Base44 project guard rejects missing current project evidence', async () => {
  const result = await runGuard({});
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, false);
  assert.equal(parsed.failures.includes('BASE44_CURRENT_PROJECT_NAME'), true);
  assert.equal(parsed.failures.includes('BASE44_CURRENT_PROJECT_URL'), true);
});

test('Base44 project guard rejects wrong project name', async () => {
  const result = await runGuard({
    BASE44_CURRENT_PROJECT_NAME: 'Wrong Project',
    BASE44_CURRENT_PROJECT_URL: 'https://base44.app/projects/wrong'
  });
  assert.equal(result.code, 1);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.failures.includes('BASE44_CURRENT_PROJECT_NAME_MISMATCH'), true);
});

test('Base44 project guard accepts expected project evidence', async () => {
  const result = await runGuard({
    BASE44_EXPECTED_PROJECT_NAME: 'SolutionsIMPACT Onboard',
    BASE44_CURRENT_PROJECT_NAME: '  solutionsimpact   onboard ',
    BASE44_CURRENT_PROJECT_URL: 'https://base44.app/projects/solutionsimpact-onboard',
    BASE44_ALLOWED_PROJECT_URL_PATTERN: 'solutionsimpact-onboard'
  });
  assert.equal(result.code, 0, result.stderr);
  const parsed = JSON.parse(result.stdout);
  assert.equal(parsed.ok, true);
  assert.equal(parsed.redacted, true);
});

function runGuard(env) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, ['src/base44ProjectGuard.js'], {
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
