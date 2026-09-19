# Bunny migration worker: local DRY-RUN

Runs the real `processJob` logic against fixtures with fake Wasabi/Bunny/Base44. No network, no credentials.

```bash
cd worker && npm ci && npm run dry-run   # writes worker/dry-run-output/dry-run-report.json (gitignored)
npm test                                 # includes test/dryRun.test.js
```

Expected on the shipped fixtures: 4 jobs, 2 completed, 2 failed (missing Wasabi object, simulated encode failure), `provider_calls: 0`.

## Settings (`worker/config/migration.settings.json`)

Precedence: safe defaults < settings file < env override. Secrets (Base44 token, Wasabi keys, Bunny API key) are never in this file; they stay in the 600 env file.

| Setting | Env override | Default |
| --- | --- | --- |
| `mode` | `MIGRATION_MODE` | `dry-run` |
| `wasabi.endpoint/region/bucket` | `WASABI_ENDPOINT/REGION/BUCKET` | Singapore / `solutionsimpact` |
| `bunny.libraryId` | `BUNNY_STREAM_LIBRARY_ID` | placeholder |
| `bunny.cdnHostname` | `BUNNY_STREAM_CDN_HOSTNAME` | placeholder |
| `bunny.maxOutputResolution` | `BUNNY_MAX_OUTPUT_RESOLUTION` | `720p` |
| `base44.baseUrl` | `BASE44_WORKER_API_BASE_URL` | placeholder |
| `cutover.liveProviderCallsEnabled` | `CUTOVER_LIVE_PROVIDER_CALLS_ENABLED` | `false` |
| `cutover.base44WriteBackEnabled` | `CUTOVER_BASE44_WRITE_BACK_ENABLED` | `false` |
| `cutover.playbackSwitchToBunnyEnabled` | `CUTOVER_PLAYBACK_SWITCH_ENABLED` | `false` |
| `cutover.deleteWasabiSourceAfterMigration` | none | `false` (validator rejects `true`) |
| `dryRun.simulateFailureForKeys` | none | `[]` |

`npm start` refuses to run (exit 2) unless `mode=live` AND `cutover.liveProviderCallsEnabled=true`. Going live is a separate, human-approved step; see `bunny-migration-quickstart.md`.

`base44WriteBackEnabled` and `playbackSwitchToBunnyEnabled` are recorded for the cutover plan but are not yet consumed by code; they are placeholders for the Base44 side.
