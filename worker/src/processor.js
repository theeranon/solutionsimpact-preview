import { setTimeout as sleep } from 'node:timers/promises';
import { headObject, signedGetObjectUrl } from './s3.js';
import { extractVideoId, isVideoFailed, isVideoReady } from './bunnyClient.js';

export async function processJob({
  job,
  cfg,
  s3,
  bunny,
  base44,
  sleepImpl = sleep,
  s3Ops = { headObject, signedGetObjectUrl }
}) {
  const sourceKey = job.source_key;
  if (!sourceKey) {
    throw new Error('Missing job.source_key');
  }

  const startedAt = new Date().toISOString();
  const title = buildBunnyTitle(job, sourceKey);

  try {
    await base44.heartbeat(job.id, {
      status: 'checking_source',
      progress: 5,
      worker_id: cfg.worker.id
    });

    const source = await s3Ops.headObject({ s3, bucket: cfg.s3.bucket, key: sourceKey });

    await base44.heartbeat(job.id, {
      status: 'creating_bunny_fetch',
      progress: 15,
      worker_id: cfg.worker.id,
      source_bytes: source.ContentLength
    });

    const signedUrl = await s3Ops.signedGetObjectUrl({
      s3,
      bucket: cfg.s3.bucket,
      key: sourceKey,
      expiresIn: cfg.s3.signedUrlExpiresSeconds
    });

    const fetchResponse = await bunny.fetchVideo({ url: signedUrl, title });
    const bunnyVideoId = await resolveFetchedVideoId({
      bunny,
      fetchResponse,
      title,
      pollMs: cfg.bunny.pollMs,
      timeoutMs: Math.min(cfg.bunny.fetchTimeoutMs, 10 * 60 * 1000),
      sleepImpl
    });
    if (!bunnyVideoId) {
      throw new Error(`Could not resolve Bunny video id for fetched title: ${title}`);
    }

    await base44.heartbeat(job.id, {
      status: 'bunny_fetch_queued',
      progress: 25,
      worker_id: cfg.worker.id,
      bunny_library_id: cfg.bunny.libraryId,
      bunny_video_id: bunnyVideoId
    });

    const deadline = Date.now() + cfg.bunny.fetchTimeoutMs;
    let status = null;

    while (Date.now() < deadline) {
      status = await bunny.getVideo(bunnyVideoId);
      const encodeProgress = Number(status?.encodeProgress ?? status?.EncodeProgress ?? 0);

      if (isVideoFailed(status)) {
        throw new Error(`Bunny encoding failed for ${bunnyVideoId}`);
      }

      if (isVideoReady(status)) {
        break;
      }

      await base44.heartbeat(job.id, {
        status: 'bunny_encoding',
        progress: Math.max(30, Math.min(95, encodeProgress || 30)),
        worker_id: cfg.worker.id,
        bunny_library_id: cfg.bunny.libraryId,
        bunny_video_id: bunnyVideoId,
        encode_progress: encodeProgress
      });

      await sleepImpl(cfg.bunny.pollMs);
    }

    if (!status || !isVideoReady(status)) {
      throw new Error(`Bunny fetch/encoding timed out for ${bunnyVideoId}`);
    }

    const playback = buildPlayback({ cfg, videoId: bunnyVideoId });
    await base44.complete(job.id, {
      status: 'completed',
      progress: 100,
      worker_id: cfg.worker.id,
      provider: 'bunny_stream',
      source_provider: 'wasabi',
      source_key: sourceKey,
      source_bytes: source.ContentLength,
      bunny_library_id: cfg.bunny.libraryId,
      bunny_video_id: bunnyVideoId,
      bunny_status: status?.status ?? status?.Status ?? null,
      encode_progress: Number(status?.encodeProgress ?? status?.EncodeProgress ?? 100),
      max_output_resolution: cfg.bunny.maxOutputResolution,
      keep_original_enabled: cfg.bunny.keepOriginalEnabled,
      mp4_fallback_enabled: cfg.bunny.mp4FallbackEnabled,
      output_4k_enabled: cfg.bunny.output4kEnabled,
      playback,
      source_preserved: true,
      started_at: startedAt,
      completed_at: new Date().toISOString()
    });

    return { bunnyVideoId, playback, status };
  } catch (error) {
    await base44.fail(job.id, {
      status: 'failed',
      worker_id: cfg.worker.id,
      provider: 'bunny_stream',
      source_provider: 'wasabi',
      source_key: sourceKey,
      error: String(error.message || error).slice(0, 1000),
      failed_at: new Date().toISOString()
    }).catch(() => {});
    throw error;
  }
}

function buildPlayback({ cfg, videoId }) {
  const host = cfg.bunny.cdnHostname;
  return {
    type: 'hls',
    tokenized: true,
    hls_path: `/${videoId}/playlist.m3u8`,
    hls_url_template: `https://${host}/${videoId}/playlist.m3u8`,
    direct_mp4_url: null,
    raw_bunny_api_key_exposed: false
  };
}

function buildBunnyTitle(job, sourceKey) {
  const basename = job.title || job.filename || sourceKey.split('/').pop() || 'video';
  const jobId = job.id || 'manual';
  return `si-job-${safeTitlePart(jobId)}-${safeTitlePart(basename)}`.slice(0, 180);
}

async function resolveFetchedVideoId({ bunny, fetchResponse, title, pollMs, timeoutMs, sleepImpl }) {
  const directId = extractVideoId(fetchResponse);
  if (directId) return directId;

  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    const listing = await bunny.listVideos({ search: title, itemsPerPage: 25 });
    const match = (listing?.items || []).find((video) => video?.title === title);
    const id = match?.guid || match?.videoId || match?.id || null;
    if (id) return id;
    await sleepImpl(Math.min(pollMs, 10000));
  }

  return null;
}

function safeTitlePart(value) {
  return String(value).replace(/[^a-zA-Z0-9._ -]/g, '_').replace(/\s+/g, '-');
}
