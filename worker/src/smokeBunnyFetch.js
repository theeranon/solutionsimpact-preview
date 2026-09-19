import { loadConfig } from './config.js';
import { createS3, headObject, signedGetObjectUrl } from './s3.js';
import { BunnyClient, extractVideoId } from './bunnyClient.js';

const sourceKey = process.env.SMOKE_SOURCE_KEY;
const confirmed = process.env.CONFIRM_BUNNY_FETCH === 'yes';

if (!sourceKey) {
  console.error(JSON.stringify({ ok: false, error: 'Missing SMOKE_SOURCE_KEY' }));
  process.exit(1);
}

if (!confirmed) {
  console.error(JSON.stringify({
    ok: false,
    error: 'Set CONFIRM_BUNNY_FETCH=yes to call Bunny Fetch Video API',
    source_key: sourceKey
  }));
  process.exit(1);
}

try {
  const cfg = loadConfig();
  const s3 = createS3(cfg.s3);
  const bunny = new BunnyClient(cfg.bunny);
  const source = await headObject({ s3, bucket: cfg.s3.bucket, key: sourceKey });
  const signedUrl = await signedGetObjectUrl({
    s3,
    bucket: cfg.s3.bucket,
    key: sourceKey,
    expiresIn: cfg.s3.signedUrlExpiresSeconds
  });

  const response = await bunny.fetchVideo({
    url: signedUrl,
    title: process.env.SMOKE_TITLE || `si-smoke-${Date.now()}-${sourceKey.split('/').pop() || sourceKey}`
  });

  console.log(JSON.stringify({
    ok: true,
    provider: 'bunny_stream',
    source_provider: 'wasabi',
    source_key: sourceKey,
    source_bytes: source.ContentLength,
    source_preserved: true,
    bunny_library_id: cfg.bunny.libraryId,
    bunny_video_id: extractVideoId(response),
    raw_signed_url_redacted: true,
    at: new Date().toISOString()
  }));
} catch (error) {
  console.error(JSON.stringify({ ok: false, error: String(error.message || error) }));
  process.exit(1);
}
