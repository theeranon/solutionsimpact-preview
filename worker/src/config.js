import os from 'node:os';

export function requireEnv(name) {
  const value = process.env[name];
  if (!value || !value.trim()) {
    throw new Error(`Missing required env var: ${name}`);
  }
  return value.trim();
}

export function loadConfig(env = process.env) {
  const config = {
    base44: {
      baseUrl: requireFrom(env, 'BASE44_WORKER_API_BASE_URL').replace(/\/+$/, ''),
      token: requireFrom(env, 'BASE44_WORKER_TOKEN'),
      claimPath: env.BASE44_CLAIM_PATH || '/api/compression/jobs/claim',
      heartbeatPath: env.BASE44_HEARTBEAT_PATH || '/api/compression/jobs/:id/heartbeat',
      completePath: env.BASE44_COMPLETE_PATH || '/api/compression/jobs/:id/complete',
      failPath: env.BASE44_FAIL_PATH || '/api/compression/jobs/:id/fail',
      pollMs: Number(env.WORKER_POLL_MS || 5000),
      heartbeatMs: Number(env.WORKER_HEARTBEAT_MS || 15000)
    },
    s3: {
      endpoint: requireFrom(env, 'WASABI_ENDPOINT'),
      region: requireFrom(env, 'WASABI_REGION'),
      bucket: requireFrom(env, 'WASABI_BUCKET'),
      accessKeyId: requireFrom(env, 'WASABI_ACCESS_KEY_ID'),
      secretAccessKey: requireFrom(env, 'WASABI_SECRET_ACCESS_KEY'),
      signedUrlExpiresSeconds: Number(env.WASABI_SIGNED_URL_EXPIRES_SECONDS || 12 * 60 * 60)
    },
    bunny: {
      libraryId: requireFrom(env, 'BUNNY_STREAM_LIBRARY_ID'),
      apiKey: requireFrom(env, 'BUNNY_STREAM_API_KEY'),
      cdnHostname: requireFrom(env, 'BUNNY_STREAM_CDN_HOSTNAME'),
      maxOutputResolution: env.BUNNY_MAX_OUTPUT_RESOLUTION || '720p',
      keepOriginalEnabled: parseBoolean(env.BUNNY_KEEP_ORIGINAL_ENABLED, false),
      mp4FallbackEnabled: parseBoolean(env.BUNNY_MP4_FALLBACK_ENABLED, false),
      output4kEnabled: parseBoolean(env.BUNNY_OUTPUT_4K_ENABLED, false),
      pollMs: Number(env.BUNNY_POLL_MS || 30000),
      fetchTimeoutMs: Number(env.BUNNY_FETCH_TIMEOUT_MS || 12 * 60 * 60 * 1000)
    },
    worker: {
      id: env.WORKER_ID || `bunny-migration-${os.hostname()}`,
      tmpDir: env.WORKER_TMP_DIR || '/var/tmp/video-bunny-migration-worker',
      maxRuntimeMs: Number(env.WORKER_MAX_RUNTIME_MS || 6 * 60 * 60 * 1000)
    }
  };

  validateConfig(config);
  return config;
}

function requireFrom(env, name) {
  const value = env[name];
  if (!value || !value.trim()) {
    throw new Error(`Missing required env var: ${name}`);
  }
  return value.trim();
}

function parseBoolean(value, fallback) {
  if (value == null || value === '') return fallback;
  return ['1', 'true', 'yes', 'on'].includes(String(value).toLowerCase());
}

function validateConfig(config) {
  const allowedResolutions = ['480p', '720p', '1080p'];
  if (!allowedResolutions.includes(config.bunny.maxOutputResolution)) {
    throw new Error(`BUNNY_MAX_OUTPUT_RESOLUTION must be one of: ${allowedResolutions.join(', ')}`);
  }

  if (config.bunny.keepOriginalEnabled) {
    throw new Error('BUNNY_KEEP_ORIGINAL_ENABLED must be false for this migration worker');
  }

  if (config.bunny.mp4FallbackEnabled) {
    throw new Error('BUNNY_MP4_FALLBACK_ENABLED must be false for this migration worker');
  }

  if (config.bunny.output4kEnabled) {
    throw new Error('BUNNY_OUTPUT_4K_ENABLED must be false for this migration worker');
  }

  if (!Number.isFinite(config.s3.signedUrlExpiresSeconds) || config.s3.signedUrlExpiresSeconds < 3600) {
    throw new Error('WASABI_SIGNED_URL_EXPIRES_SECONDS must be at least 3600 seconds');
  }

  if (!Number.isFinite(config.bunny.pollMs) || config.bunny.pollMs < 1000) {
    throw new Error('BUNNY_POLL_MS must be at least 1000 milliseconds');
  }

  if (!Number.isFinite(config.bunny.fetchTimeoutMs) || config.bunny.fetchTimeoutMs < 60 * 60 * 1000) {
    throw new Error('BUNNY_FETCH_TIMEOUT_MS must be at least 3600000 milliseconds');
  }
}
