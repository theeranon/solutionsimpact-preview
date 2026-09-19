import fs from 'node:fs/promises';
import crypto from 'node:crypto';

const envPath = process.env.WORKER_ENV_FILE || '.env.example';
const secretKeys = new Set([
  'BASE44_WORKER_TOKEN',
  'WASABI_ACCESS_KEY_ID',
  'WASABI_SECRET_ACCESS_KEY',
  'BUNNY_STREAM_API_KEY',
  'BUNNY_TOKEN_SECURITY_KEY'
]);

try {
  const values = parseEnv(await fs.readFile(envPath, 'utf8'));
  const report = Object.fromEntries(Object.entries(values).map(([key, value]) => {
    if (secretKeys.has(key)) {
      return [key, {
        present: Boolean(value),
        placeholder: isPlaceholder(value),
        fingerprint: isPlaceholder(value) ? null : fingerprint(value)
      }];
    }
    return [key, {
      present: Boolean(value),
      placeholder: isPlaceholder(value),
      value: redactNonSecret(key, value)
    }];
  }));

  console.log(JSON.stringify({
    ok: true,
    env_path: envPath,
    redacted: true,
    keys: report
  }, null, 2));
} catch (error) {
  console.error(JSON.stringify({
    ok: false,
    env_path: envPath,
    error: String(error.message || error),
    redacted: true
  }));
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

function isPlaceholder(value = '') {
  return /^(replace-|<|.*example|.*placeholder)/i.test(value);
}

function fingerprint(value) {
  return crypto.createHash('sha256').update(value).digest('hex').slice(0, 12);
}

function redactNonSecret(key, value) {
  if (key.endsWith('_URL') || key.includes('HOSTNAME') || key.includes('ENDPOINT')) {
    return value.replace(/([?&](token|key|signature|expires)=)[^&]+/gi, '$1[redacted]');
  }
  return value;
}
