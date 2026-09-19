import fs from 'node:fs/promises';

const envPath = process.env.WORKER_ENV_FILE || '.env.example';
const strict = process.env.STRICT_ENV_VALIDATION === 'yes';
const requiredKeys = [
  'BASE44_WORKER_API_BASE_URL',
  'BASE44_WORKER_TOKEN',
  'WASABI_ENDPOINT',
  'WASABI_REGION',
  'WASABI_BUCKET',
  'WASABI_ACCESS_KEY_ID',
  'WASABI_SECRET_ACCESS_KEY',
  'WASABI_SIGNED_URL_EXPIRES_SECONDS',
  'BUNNY_STREAM_LIBRARY_ID',
  'BUNNY_STREAM_API_KEY',
  'BUNNY_STREAM_CDN_HOSTNAME',
  'BUNNY_MAX_OUTPUT_RESOLUTION',
  'BUNNY_KEEP_ORIGINAL_ENABLED',
  'BUNNY_MP4_FALLBACK_ENABLED',
  'BUNNY_OUTPUT_4K_ENABLED'
];

try {
  const values = parseEnv(await fs.readFile(envPath, 'utf8'));
  const missing = requiredKeys.filter((key) => !(key in values));
  const placeholders = Object.entries(values)
    .filter(([key, value]) => requiredKeys.includes(key) && /^(replace-|<|.*example|.*placeholder)/i.test(value))
    .map(([key]) => key);
  const unsafe = [];

  if (!['480p', '720p', '1080p'].includes(values.BUNNY_MAX_OUTPUT_RESOLUTION)) {
    unsafe.push('BUNNY_MAX_OUTPUT_RESOLUTION');
  }
  for (const key of ['BUNNY_KEEP_ORIGINAL_ENABLED', 'BUNNY_MP4_FALLBACK_ENABLED', 'BUNNY_OUTPUT_4K_ENABLED']) {
    if (String(values[key]).toLowerCase() !== 'false') unsafe.push(key);
  }
  if (Number(values.WASABI_SIGNED_URL_EXPIRES_SECONDS) < 3600) {
    unsafe.push('WASABI_SIGNED_URL_EXPIRES_SECONDS');
  }

  const ok = missing.length === 0 && unsafe.length === 0 && (!strict || placeholders.length === 0);
  console.log(JSON.stringify({
    ok,
    env_path: envPath,
    strict,
    missing,
    placeholders,
    unsafe,
    redacted: true
  }));
  process.exit(ok ? 0 : 1);
} catch (error) {
  console.error(JSON.stringify({ ok: false, env_path: envPath, error: String(error.message || error), redacted: true }));
  process.exit(1);
}

function parseEnv(text) {
  const values = {};
  for (const line of text.split(/\r?\n/)) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const index = trimmed.indexOf('=');
    if (index === -1) continue;
    const key = trimmed.slice(0, index).trim();
    const value = trimmed.slice(index + 1).trim().replace(/^['"]|['"]$/g, '');
    values[key] = value;
  }
  return values;
}
