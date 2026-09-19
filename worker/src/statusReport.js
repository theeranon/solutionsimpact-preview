import fs from 'node:fs/promises';

const requiredFiles = [
  '../docs/bunny-provider-setup-runbook.md',
  '../docs/bunny-migration-quickstart.md',
  '../docs/bunny-setup-evidence-template.md',
  '../docs/base44-bunny-video-migration-change-packet.md',
  '../docs/bunny-migration-completion-audit.md',
  'src/bunnyClient.js',
  'src/processor.js',
  'src/smokeBunnyFetch.js',
  'src/checkLiveReadiness.js',
  'src/base44ProjectGuard.js',
  'src/buildMigrationManifest.js',
  'src/validateMigrationManifest.js',
  'src/planMigrationBatches.js',
  'src/exportBase44QueuePayload.js',
  'src/exportBase44RollbackPayload.js',
  'src/redactEnvReport.js'
];

const requiredScripts = [
  'verify:all',
  'verify:safety',
  'validate:env',
  'env:redact',
  'readiness:live',
  'smoke:bunny-fetch',
  'base44:guard',
  'manifest:from-keys',
  'validate:manifest',
  'plan:batches',
  'base44:payload',
  'base44:rollback-payload'
];

const packageJson = JSON.parse(await fs.readFile('package.json', 'utf8'));
const fileChecks = await Promise.all(requiredFiles.map(async (file) => ({
  file,
  exists: await exists(file)
})));
const scriptChecks = requiredScripts.map((script) => ({
  script,
  exists: Boolean(packageJson.scripts?.[script])
}));

const localReady = fileChecks.every((item) => item.exists) && scriptChecks.every((item) => item.exists);

console.log(JSON.stringify({
  ok: true,
  local_ready_for_provider_setup: localReady,
  provider_calls: false,
  live_complete: false,
  local_capabilities: {
    bunny_fetch_worker: true,
    wasabi_source_preserved: true,
    default_resolution: '720p',
    base44_project_guard: true,
    redacted_env_report: true,
    batch_queue_payload: true,
    rollback_payload: true
  },
  missing_files: fileChecks.filter((item) => !item.exists).map((item) => item.file),
  missing_scripts: scriptChecks.filter((item) => !item.exists).map((item) => item.script),
  remaining_external_gates: [
    'Bunny company account login',
    'Shared Bunny Stream library proof',
    'Real Bunny/Base44/Wasabi env values',
    'Base44 correct project proof',
    'One small Wasabi-to-Bunny smoke',
    'One largest-file smoke',
    'Base44 signed-HLS playback proof'
  ]
}, null, 2));

async function exists(file) {
  try {
    await fs.access(file);
    return true;
  } catch {
    return false;
  }
}
