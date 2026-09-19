import test from 'node:test';
import assert from 'node:assert/strict';
import { BunnyClient, extractVideoId, isVideoReady } from '../src/bunnyClient.js';

test('Bunny client calls fetch endpoint with AccessKey header', async () => {
  const calls = [];
  const client = new BunnyClient({
    libraryId: '123',
    apiKey: 'stream-key'
  }, async (url, init) => {
    calls.push({ url, init });
    return new Response(JSON.stringify({ success: true, videoId: 'video-1' }), { status: 200 });
  });

  await client.fetchVideo({ url: 'https://wasabi.test/source.mp4', title: 'source.mp4' });

  assert.equal(calls[0].url, 'https://video.bunnycdn.com/library/123/videos/fetch');
  assert.equal(calls[0].init.headers.AccessKey, 'stream-key');
  assert.equal(JSON.parse(calls[0].init.body).url, 'https://wasabi.test/source.mp4');
});

test('Bunny client lists videos with search query', async () => {
  const calls = [];
  const client = new BunnyClient({
    libraryId: '123',
    apiKey: 'stream-key'
  }, async (url, init) => {
    calls.push({ url, init });
    return new Response(JSON.stringify({ items: [] }), { status: 200 });
  });

  await client.listVideos({ search: 'si-job-1-source.mp4', itemsPerPage: 25 });

  assert.equal(calls[0].url, 'https://video.bunnycdn.com/library/123/videos?page=1&itemsPerPage=25&search=si-job-1-source.mp4');
  assert.equal(calls[0].init.headers.AccessKey, 'stream-key');
});

test('Bunny helpers handle common response shapes', () => {
  assert.equal(extractVideoId({ guid: 'abc' }), 'abc');
  assert.equal(extractVideoId({ data: { videoId: 'def' } }), 'def');
  assert.equal(isVideoReady({ encodeProgress: 100 }), true);
  assert.equal(isVideoReady({ status: 'ready' }), true);
});
