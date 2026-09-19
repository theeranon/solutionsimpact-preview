import test from 'node:test';
import assert from 'node:assert/strict';
import { loadConfig } from '../src/config.js';

const baseEnv = {
  BASE44_WORKER_API_BASE_URL: 'https://base44.test',
  BASE44_WORKER_TOKEN: 'base44-token',
  WASABI_ENDPOINT: 'https://s3.ap-southeast-1.wasabisys.com',
  WASABI_REGION: 'ap-southeast-1',
  WASABI_BUCKET: 'solutionsimpact',
  WASABI_ACCESS_KEY_ID: 'wasabi-key',
  WASABI_SECRET_ACCESS_KEY: 'wasabi-secret',
  BUNNY_STREAM_LIBRARY_ID: '123',
  BUNNY_STREAM_API_KEY: 'bunny-key',
  BUNNY_STREAM_CDN_HOSTNAME: 'vz-test.b-cdn.net'
};

test('config defaults to safe Bunny migration settings', () => {
  const config = loadConfig(baseEnv);

  assert.equal(config.bunny.maxOutputResolution, '720p');
  assert.equal(config.bunny.keepOriginalEnabled, false);
  assert.equal(config.bunny.mp4FallbackEnabled, false);
  assert.equal(config.bunny.output4kEnabled, false);
  assert.equal(config.s3.signedUrlExpiresSeconds, 43200);
});

test('config rejects unsafe Bunny output settings', () => {
  assert.throws(
    () => loadConfig({ ...baseEnv, BUNNY_KEEP_ORIGINAL_ENABLED: 'true' }),
    /BUNNY_KEEP_ORIGINAL_ENABLED must be false/
  );

  assert.throws(
    () => loadConfig({ ...baseEnv, BUNNY_MP4_FALLBACK_ENABLED: 'true' }),
    /BUNNY_MP4_FALLBACK_ENABLED must be false/
  );

  assert.throws(
    () => loadConfig({ ...baseEnv, BUNNY_OUTPUT_4K_ENABLED: 'true' }),
    /BUNNY_OUTPUT_4K_ENABLED must be false/
  );
});

test('config rejects too-short Wasabi signed URL TTL', () => {
  assert.throws(
    () => loadConfig({ ...baseEnv, WASABI_SIGNED_URL_EXPIRES_SECONDS: '300' }),
    /WASABI_SIGNED_URL_EXPIRES_SECONDS/
  );
});
