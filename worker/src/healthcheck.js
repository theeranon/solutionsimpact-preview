import { loadConfig } from './config.js';

const requiredBinaries = ['node'];

try {
  loadConfig();
  console.log(JSON.stringify({
    ok: true,
    checked: requiredBinaries,
    provider: 'bunny_stream',
    mode: 'wasabi_url_fetch',
    at: new Date().toISOString()
  }));
} catch (error) {
  console.error(JSON.stringify({ ok: false, error: String(error.message || error) }));
  process.exit(1);
}
