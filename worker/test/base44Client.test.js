import test from 'node:test';
import assert from 'node:assert/strict';
import { Base44Client } from '../src/base44Client.js';

test('Base44 client sends bearer token and JSON body', async () => {
  const calls = [];
  const client = new Base44Client({
    baseUrl: 'https://example.test',
    token: 'secret-token',
    workerId: 'worker-1',
    claimPath: '/claim',
    heartbeatPath: '/jobs/:id/heartbeat',
    completePath: '/jobs/:id/complete',
    failPath: '/jobs/:id/fail'
  }, async (url, init) => {
    calls.push({ url, init });
    return new Response(JSON.stringify({ job: null }), { status: 200 });
  });

  await client.claim();
  assert.equal(calls[0].url, 'https://example.test/claim');
  assert.equal(calls[0].init.headers.authorization, 'Bearer secret-token');
  assert.equal(JSON.parse(calls[0].init.body).worker_id, 'worker-1');
});
