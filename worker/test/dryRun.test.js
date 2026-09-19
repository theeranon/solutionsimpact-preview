import test from 'node:test';
import assert from 'node:assert/strict';
import { runDryRun } from '../src/dryRun.js';
import { loadSettings, isLiveAllowed, validateSettings } from '../src/settings.js';

test('default settings are dry-run and live is not allowed', () => {
  const s = loadSettings({ env: {} });
  assert.equal(s.mode, 'dry-run');
  assert.equal(isLiveAllowed(s), false);
});

test('live needs both mode=live and the cutover toggle', () => {
  assert.equal(isLiveAllowed(loadSettings({ env: { MIGRATION_MODE: 'live' } })), false);
  assert.equal(isLiveAllowed(loadSettings({ env: { MIGRATION_MODE: 'live', CUTOVER_LIVE_PROVIDER_CALLS_ENABLED: 'true' } })), true);
});

test('deleting Wasabi sources is rejected', () => {
  const s = loadSettings({ env: {} });
  s.cutover.deleteWasabiSourceAfterMigration = true;
  assert.throws(() => validateSettings(s), /never deletes/);
});

test('dry-run processes fixtures with zero provider calls', async () => {
  const before = globalThis.fetch;
  const summary = await runDryRun({ settings: loadSettings({ env: {} }) });
  assert.equal(globalThis.fetch, before);
  assert.equal(summary.provider_calls, 0);
  assert.equal(summary.blocked_network_attempts, 0);
  assert.equal(summary.jobs, 4);
  assert.equal(summary.completed, 2);
  assert.equal(summary.failed, 2);
  const ok = summary.results.find((r) => r.job_id === 'fx-001');
  assert.equal(ok.events.at(-1).source_preserved, true);
});
