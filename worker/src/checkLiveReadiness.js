import { spawn } from 'node:child_process';

const checks = [
  {
    name: 'strict env validation',
    command: 'npm',
    args: ['run', 'validate:env'],
    env: { STRICT_ENV_VALIDATION: 'yes' },
    expectCode: 0
  },
  {
    name: 'Base44 project guard',
    command: 'npm',
    args: ['run', 'base44:guard'],
    expectCode: 0
  },
  {
    name: 'Bunny smoke explicit confirmation guard',
    command: 'npm',
    args: ['run', 'smoke:bunny-fetch'],
    env: { SMOKE_SOURCE_KEY: 'readiness/no-provider-call.mp4' },
    expectCode: 1,
    expectOutput: 'Set CONFIRM_BUNNY_FETCH=yes'
  }
];

const results = [];

for (const check of checks) {
  results.push(await run(check));
}

const failed = results.filter((result) => !result.ok);

console.log(JSON.stringify({
  ok: failed.length === 0,
  ready_for_live_provider_smoke: failed.length === 0,
  provider_calls: false,
  checks: results.map(({ name, code, ok, expected_code: expectedCode }) => ({
    name,
    ok,
    code,
    expected_code: expectedCode
  })),
  failed: failed.map(({ name }) => name),
  redacted: true
}, null, 2));

process.exit(failed.length === 0 ? 0 : 1);

function run({ name, command, args, env = {}, expectCode, expectOutput }) {
  return new Promise((resolve) => {
    const child = spawn(command, args, {
      cwd: process.cwd(),
      env: { ...process.env, ...env },
      stdio: ['ignore', 'pipe', 'pipe']
    });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (chunk) => { stdout += chunk; });
    child.stderr.on('data', (chunk) => { stderr += chunk; });
    child.on('close', (code) => {
      const output = `${stdout}\n${stderr}`;
      resolve({
        name,
        ok: code === expectCode && (!expectOutput || output.includes(expectOutput)),
        code,
        expected_code: expectCode
      });
    });
  });
}
