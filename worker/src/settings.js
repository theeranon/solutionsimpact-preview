import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
export const workerRoot = path.resolve(here, '..');
export const defaultSettingsPath = path.join(workerRoot, 'config', 'migration.settings.json');

const SAFE_DEFAULTS = {
  mode: 'dry-run',
  wasabi: { endpoint: '', region: '', bucket: '' },
  bunny: { libraryId: '', cdnHostname: '', maxOutputResolution: '720p' },
  base44: { baseUrl: '' },
  cutover: {
    liveProviderCallsEnabled: false,
    base44WriteBackEnabled: false,
    playbackSwitchToBunnyEnabled: false,
    deleteWasabiSourceAfterMigration: false
  },
  dryRun: { fixturesFile: 'fixtures/dry-run-jobs.json', outputDir: 'dry-run-output', simulateFailureForKeys: [] }
};

function merge(base, over) {
  const out = { ...base };
  for (const [k, v] of Object.entries(over || {})) {
    if (k.startsWith('_')) continue;
    out[k] = v && typeof v === 'object' && !Array.isArray(v) ? merge(base[k] || {}, v) : v;
  }
  return out;
}

function bool(v) {
  return ['1', 'true', 'yes', 'on'].includes(String(v).toLowerCase());
}

// Settings precedence: safe defaults < settings file < env overrides.
export function loadSettings({ env = process.env, file = env.MIGRATION_SETTINGS_FILE || defaultSettingsPath } = {}) {
  let fromFile = {};
  if (fs.existsSync(file)) fromFile = JSON.parse(fs.readFileSync(file, 'utf8'));
  const s = merge(SAFE_DEFAULTS, fromFile);
  if (env.MIGRATION_MODE) s.mode = env.MIGRATION_MODE;
  if (env.WASABI_ENDPOINT) s.wasabi.endpoint = env.WASABI_ENDPOINT;
  if (env.WASABI_REGION) s.wasabi.region = env.WASABI_REGION;
  if (env.WASABI_BUCKET) s.wasabi.bucket = env.WASABI_BUCKET;
  if (env.BUNNY_STREAM_LIBRARY_ID) s.bunny.libraryId = env.BUNNY_STREAM_LIBRARY_ID;
  if (env.BUNNY_STREAM_CDN_HOSTNAME) s.bunny.cdnHostname = env.BUNNY_STREAM_CDN_HOSTNAME;
  if (env.BUNNY_MAX_OUTPUT_RESOLUTION) s.bunny.maxOutputResolution = env.BUNNY_MAX_OUTPUT_RESOLUTION;
  if (env.BASE44_WORKER_API_BASE_URL) s.base44.baseUrl = env.BASE44_WORKER_API_BASE_URL;
  if (env.CUTOVER_LIVE_PROVIDER_CALLS_ENABLED) s.cutover.liveProviderCallsEnabled = bool(env.CUTOVER_LIVE_PROVIDER_CALLS_ENABLED);
  if (env.CUTOVER_BASE44_WRITE_BACK_ENABLED) s.cutover.base44WriteBackEnabled = bool(env.CUTOVER_BASE44_WRITE_BACK_ENABLED);
  if (env.CUTOVER_PLAYBACK_SWITCH_ENABLED) s.cutover.playbackSwitchToBunnyEnabled = bool(env.CUTOVER_PLAYBACK_SWITCH_ENABLED);
  validateSettings(s);
  return s;
}

export function validateSettings(s) {
  if (!['dry-run', 'live'].includes(s.mode)) throw new Error(`mode must be "dry-run" or "live", got "${s.mode}"`);
  if (s.cutover.deleteWasabiSourceAfterMigration) {
    throw new Error('cutover.deleteWasabiSourceAfterMigration must stay false: this worker never deletes Wasabi sources');
  }
}

// Live provider calls need BOTH mode=live AND the explicit cutover toggle.
export function isLiveAllowed(s) {
  return s.mode === 'live' && s.cutover.liveProviderCallsEnabled === true;
}

// Env for the strict loadConfig(): non-secret ids come from settings, secrets only from env.
export function envFromSettings(s, env = process.env) {
  return {
    ...env,
    WASABI_ENDPOINT: env.WASABI_ENDPOINT || s.wasabi.endpoint,
    WASABI_REGION: env.WASABI_REGION || s.wasabi.region,
    WASABI_BUCKET: env.WASABI_BUCKET || s.wasabi.bucket,
    BUNNY_STREAM_LIBRARY_ID: env.BUNNY_STREAM_LIBRARY_ID || s.bunny.libraryId,
    BUNNY_STREAM_CDN_HOSTNAME: env.BUNNY_STREAM_CDN_HOSTNAME || s.bunny.cdnHostname,
    BUNNY_MAX_OUTPUT_RESOLUTION: env.BUNNY_MAX_OUTPUT_RESOLUTION || s.bunny.maxOutputResolution,
    BASE44_WORKER_API_BASE_URL: env.BASE44_WORKER_API_BASE_URL || s.base44.baseUrl
  };
}
