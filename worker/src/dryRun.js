import fs from 'node:fs/promises';
import path from 'node:path';
import { loadSettings, workerRoot } from './settings.js';
import { processJob } from './processor.js';

// Fully local DRY-RUN: fake Wasabi/Bunny/Base44 driven by a fixtures file.
// No network: global fetch is replaced with a thrower for the duration of the run.

export async function runDryRun({ settings = loadSettings({ env: { ...process.env, MIGRATION_MODE: 'dry-run' } }), log = () => {} } = {}) {
  const fixtureFile = path.resolve(workerRoot, settings.dryRun.fixturesFile);
  const fixtures = JSON.parse(await fs.readFile(fixtureFile, 'utf8'));
  const forcedFail = new Set(settings.dryRun.simulateFailureForKeys || []);

  const realFetch = globalThis.fetch;
  let blockedCalls = 0;
  globalThis.fetch = async () => { blockedCalls += 1; throw new Error('DRY-RUN: network access is blocked'); };

  const cfg = {
    worker: { id: 'dry-run-worker' },
    s3: { bucket: settings.wasabi.bucket || 'dry-run-bucket', signedUrlExpiresSeconds: 43200 },
    bunny: {
      libraryId: settings.bunny.libraryId,
      cdnHostname: settings.bunny.cdnHostname,
      maxOutputResolution: settings.bunny.maxOutputResolution,
      keepOriginalEnabled: false,
      mp4FallbackEnabled: false,
      output4kEnabled: false,
      pollMs: 1,
      fetchTimeoutMs: 60000
    }
  };

  const results = [];
  try {
    for (const job of fixtures.jobs) {
      const events = [];
      const polls = { n: 0 };
      const base44 = {
        heartbeat: async (id, p) => events.push({ type: 'heartbeat', status: p.status, progress: p.progress }),
        complete: async (id, p) => events.push({ type: 'complete', playback: p.playback, source_preserved: p.source_preserved }),
        fail: async (id, p) => events.push({ type: 'fail', error: p.error })
      };
      const bunny = {
        fetchVideo: async ({ title }) => ({ guid: `dry-${job.id}`, title }),
        listVideos: async () => ({ items: [] }),
        getVideo: async () => {
          polls.n += 1;
          if (job.simulate === 'encode_failed' || forcedFail.has(job.source_key)) return { status: 'failed', encodeProgress: 0 };
          return polls.n < 3 ? { status: 'encoding', encodeProgress: polls.n * 40 } : { status: 'ready', encodeProgress: 100 };
        }
      };
      const s3Ops = {
        headObject: async ({ key }) => {
          if (job.size_bytes == null) throw new Error(`NotFound: ${key}`);
          return { ContentLength: job.size_bytes };
        },
        signedGetObjectUrl: async ({ key }) => `https://dry-run.invalid/${encodeURIComponent(key)}?signed=dry-run`
      };
      let outcome = 'completed';
      let error = null;
      try {
        await processJob({ job, cfg, s3: {}, bunny, base44, sleepImpl: async () => {}, s3Ops });
      } catch (e) {
        outcome = 'failed';
        error = String(e.message || e);
      }
      results.push({ job_id: job.id, source_key: job.source_key, outcome, error, events });
      log(`${job.id} ${outcome}${error ? ` (${error})` : ''}`);
    }
  } finally {
    globalThis.fetch = realFetch;
  }

  const summary = {
    ok: true,
    mode: 'dry-run',
    provider_calls: 0,
    blocked_network_attempts: blockedCalls,
    jobs: results.length,
    completed: results.filter((r) => r.outcome === 'completed').length,
    failed: results.filter((r) => r.outcome === 'failed').length,
    results
  };
  return summary;
}

export async function writeDryRunReport(summary, settings) {
  const dir = path.resolve(workerRoot, settings.dryRun.outputDir);
  await fs.mkdir(dir, { recursive: true });
  const file = path.join(dir, 'dry-run-report.json');
  await fs.writeFile(file, JSON.stringify(summary, null, 2));
  return file;
}
