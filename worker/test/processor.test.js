import test from 'node:test';
import assert from 'node:assert/strict';
import { processJob } from '../src/processor.js';

test('processor migrates Wasabi source to Bunny and completes Base44 job', async () => {
  const calls = [];
  const cfg = {
    worker: { id: 'worker-1' },
    s3: { bucket: 'videos', signedUrlExpiresSeconds: 43200 },
    bunny: {
      libraryId: '123',
      cdnHostname: 'vz-test.b-cdn.net',
      maxOutputResolution: '720p',
      keepOriginalEnabled: false,
      mp4FallbackEnabled: false,
      output4kEnabled: false,
      pollMs: 1,
      fetchTimeoutMs: 1000
    }
  };

  const base44 = {
    heartbeat: async (jobId, payload) => calls.push(['heartbeat', jobId, payload]),
    complete: async (jobId, payload) => calls.push(['complete', jobId, payload]),
    fail: async (jobId, payload) => calls.push(['fail', jobId, payload])
  };

  const bunny = {
    fetchVideo: async ({ url, title }) => {
      assert.equal(url.includes('signed=yes'), true);
      assert.equal(title, 'si-job-job-1-lesson.mp4');
      return { videoId: 'bunny-video-1' };
    },
    getVideo: async () => ({ encodeProgress: 100, status: 'ready' })
  };

  const result = await processJob({
    job: { id: 'job-1', source_key: 'onboard/lesson.mp4', title: 'lesson.mp4' },
    cfg,
    s3: {},
    bunny,
    base44,
    sleepImpl: async () => {},
    s3Ops: {
      headObject: async () => ({ ContentLength: 12345 }),
      signedGetObjectUrl: async () => 'https://wasabi.test/source.mp4?signed=yes'
    }
  });

  const complete = calls.find((call) => call[0] === 'complete');
  assert.equal(result.bunnyVideoId, 'bunny-video-1');
  assert.equal(complete[2].provider, 'bunny_stream');
  assert.equal(complete[2].source_preserved, true);
  assert.equal(complete[2].playback.direct_mp4_url, null);
});

test('processor resolves Bunny video id from list when fetch response omits id', async () => {
  const calls = [];
  const cfg = {
    worker: { id: 'worker-1' },
    s3: { bucket: 'videos', signedUrlExpiresSeconds: 43200 },
    bunny: {
      libraryId: '123',
      cdnHostname: 'vz-test.b-cdn.net',
      maxOutputResolution: '720p',
      keepOriginalEnabled: false,
      mp4FallbackEnabled: false,
      output4kEnabled: false,
      pollMs: 1,
      fetchTimeoutMs: 1000
    }
  };

  const base44 = {
    heartbeat: async (jobId, payload) => calls.push(['heartbeat', jobId, payload]),
    complete: async (jobId, payload) => calls.push(['complete', jobId, payload]),
    fail: async (jobId, payload) => calls.push(['fail', jobId, payload])
  };

  const bunny = {
    fetchVideo: async ({ title }) => {
      assert.equal(title, 'si-job-job-2-lesson-2.mp4');
      return { success: true, statusCode: 200 };
    },
    listVideos: async ({ search }) => ({
      items: [{ title: search, guid: 'listed-video-1' }]
    }),
    getVideo: async () => ({ encodeProgress: 100, status: 'ready' })
  };

  await processJob({
    job: { id: 'job-2', source_key: 'onboard/lesson 2.mp4' },
    cfg,
    s3: {},
    bunny,
    base44,
    sleepImpl: async () => {},
    s3Ops: {
      headObject: async () => ({ ContentLength: 12345 }),
      signedGetObjectUrl: async () => 'https://wasabi.test/source.mp4?signed=yes'
    }
  });

  const complete = calls.find((call) => call[0] === 'complete');
  assert.equal(complete[2].bunny_video_id, 'listed-video-1');
});
