import { loadSettings } from './settings.js';
import { runDryRun, writeDryRunReport } from './dryRun.js';

const settings = loadSettings({ env: { ...process.env, MIGRATION_MODE: 'dry-run' } });
const summary = await runDryRun({ settings, log: (m) => console.error(`[dry-run] ${m}`) });
const file = await writeDryRunReport(summary, settings);
console.log(JSON.stringify({ ...summary, results: undefined, report_file: file }));
