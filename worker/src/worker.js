import { setTimeout as sleep } from 'node:timers/promises';
import { loadConfig } from './config.js';
import { Base44Client } from './base44Client.js';
import { createS3 } from './s3.js';
import { BunnyClient } from './bunnyClient.js';
import { processJob } from './processor.js';
import { loadSettings, isLiveAllowed, envFromSettings } from './settings.js';

const settings = loadSettings();
if (!isLiveAllowed(settings)) {
  console.error(JSON.stringify({
    ok: false,
    mode: settings.mode,
    error: 'Live mode is off. Use `npm run dry-run`, or set mode=live AND cutover.liveProviderCallsEnabled=true in config/migration.settings.json (or MIGRATION_MODE=live + CUTOVER_LIVE_PROVIDER_CALLS_ENABLED=true).'
  }));
  process.exit(2);
}

const cfg = loadConfig(envFromSettings(settings));
const s3 = createS3(cfg.s3);
const bunny = new BunnyClient(cfg.bunny);
const base44 = new Base44Client({
  baseUrl: cfg.base44.baseUrl,
  token: cfg.base44.token,
  workerId: cfg.worker.id,
  claimPath: cfg.base44.claimPath,
  heartbeatPath: cfg.base44.heartbeatPath,
  completePath: cfg.base44.completePath,
  failPath: cfg.base44.failPath
});

let stopping = false;
process.on('SIGTERM', () => { stopping = true; });
process.on('SIGINT', () => { stopping = true; });

while (!stopping) {
  try {
    const claim = await base44.claim();
    if (!claim?.job) {
      await sleep(cfg.base44.pollMs);
      continue;
    }
    await processJob({ job: claim.job, cfg, s3, bunny, base44 });
  } catch (error) {
    console.error(new Date().toISOString(), error.message || error);
    await sleep(Math.max(cfg.base44.pollMs, 10000));
  }
}
