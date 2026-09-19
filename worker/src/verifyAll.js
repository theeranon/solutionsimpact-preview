import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const checks = [];

if (process.env.VERIFY_ALL_SKIP_NESTED_TEST !== 'yes') {
  checks.push(await run('npm', ['test'], { expectCode: 0 }));
}
checks.push(await run('npm', ['run', 'verify:safety'], { expectCode: 0 }));
checks.push(await run('npm', ['run', 'validate:env'], { expectCode: 0 }));
checks.push(await run('npm', ['run', 'env:redact'], {
  expectCode: 0,
  expectStdoutIncludes: '"redacted": true'
}));
checks.push(await run('npm', ['run', 'status:report'], {
  expectCode: 0,
  expectStdoutIncludes: '"provider_calls": false'
}));
checks.push(await run('npm', ['run', 'base44:guard'], {
  expectCode: 1,
  expectStdoutIncludes: 'BASE44_CURRENT_PROJECT_NAME'
}));
checks.push(await run('npm', ['run', 'readiness:live'], {
  expectCode: 1,
  expectStdoutIncludes: 'strict env validation'
}));
checks.push(await run('npm', ['run', 'smoke:bunny-fetch'], {
  env: { SMOKE_SOURCE_KEY: 'verify/no-provider-call.mp4' },
  expectCode: 1,
  expectStdoutIncludes: 'Set CONFIRM_BUNNY_FETCH=yes'
}));

const tmpDir = await fs.mkdtemp(path.join(os.tmpdir(), 'bunny-verify-all-'));
const keysPath = path.join(tmpDir, 'keys.txt');
const manifestPath = path.join(tmpDir, 'manifest.jsonl');
const batchDir = path.join(tmpDir, 'batches');
await fs.writeFile(keysPath, 'onboard/a.mp4\nonboard/b.mp4\nonboard/a.mp4\n');
checks.push(await run('npm', ['run', 'manifest:from-keys'], {
  env: {
    MIGRATION_KEYS_FILE: keysPath,
    MIGRATION_MANIFEST_FILE: manifestPath
  },
  expectCode: 0,
  expectStdoutIncludes: '"duplicate_count":1'
}));
checks.push(await run('npm', ['run', 'validate:manifest'], {
  env: {
    MIGRATION_MANIFEST_FILE: manifestPath
  },
  expectCode: 0,
  expectStdoutIncludes: '"row_count":2'
}));
checks.push(await run('npm', ['run', 'plan:batches'], {
  env: {
    MIGRATION_MANIFEST_FILE: manifestPath,
    MIGRATION_BATCH_DIR: batchDir,
    MIGRATION_BATCH_SIZE: '1'
  },
  expectCode: 0,
  expectStdoutIncludes: '"batch_count":2'
}));
checks.push(await run('npm', ['run', 'base44:payload'], {
  env: {
    MIGRATION_BATCH_FILE: path.join(batchDir, 'batch-0001.jsonl'),
    BASE44_QUEUE_PAYLOAD_FILE: path.join(tmpDir, 'base44-payload.json')
  },
  expectCode: 0,
  expectStdoutIncludes: '"job_count":1'
}));
checks.push(await run('npm', ['run', 'base44:rollback-payload'], {
  env: {
    MIGRATION_BATCH_FILE: path.join(batchDir, 'batch-0001.jsonl'),
    BASE44_ROLLBACK_PAYLOAD_FILE: path.join(tmpDir, 'base44-rollback.json')
  },
  expectCode: 0,
  expectStdoutIncludes: '"job_count":1'
}));

const failed = checks.filter((check) => !check.ok);
if (failed.length) {
  console.error(JSON.stringify({ ok: false, failed, checks }, null, 2));
  process.exit(1);
}

console.log(JSON.stringify({
  ok: true,
  checks: checks.map(({ name, code }) => ({ name, code })),
  provider_calls: false
}));

async function run(command, args, { env = {}, expectCode = 0, expectStdoutIncludes } = {}) {
  const name = [command, ...args].join(' ');
  const result = await spawnCommand(command, args, { ...process.env, ...env });
  const output = `${result.stdout}\n${result.stderr}`;
  const ok = result.code === expectCode
    && (!expectStdoutIncludes || output.includes(expectStdoutIncludes));

  return {
    name,
    ok,
    code: result.code,
    expected_code: expectCode,
    expected_output: expectStdoutIncludes || null
  };
}

function spawnCommand(command, args, env) {
  return new Promise((resolve) => {
    const child = spawn(command, args, {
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
