# Bunny Provider Setup Runbook

Status: pending Bunny login. Use this after the correct Bunny account is open.

For command-only execution order, use `docs/bunny-migration-quickstart.md`.

## Target

- One Bunny Stream library shared by Base44 onboarding and e-learning.
- Owner account: SolutionsIMPACT/shared company Bunny account, not a disposable personal-only account.
- Team access: use Bunny Team Management/sub-users for individual logins; do not share the owner password.
- Default max output resolution: `720p`.
- Keep original files: off.
- MP4 fallback: off.
- 4K/Premium output: off.
- Wasabi remains source archive. Do not delete source objects.

## Dashboard Steps

1. Open Bunny dashboard -> Account -> Manage Team.
2. Verify this is the intended SolutionsIMPACT/shared owner account.
3. If needed, invite operator accounts with `Manage zones` only; grant `Billing & legal` and `Manage users` only to owner/admin accounts.
4. Open Bunny dashboard -> Stream.
5. Create or select library named `solutionsimpact-shared-video`.
6. Set/verify encoding settings:
   - Max output resolution: `720p`
   - Keep original files: disabled
   - MP4 fallback: disabled
   - 4K output: disabled
   - Premium codecs/encoding: disabled unless separately approved
7. Set/verify playback security:
   - Token authentication/signed playback enabled
   - Allowed referrers/origins include only approved e-learning and Base44 onboarding domains
8. Copy redacted-safe identifiers:
   - Library ID
   - Stream API key presence/fingerprint only
   - CDN hostname
   - Token security key presence/fingerprint only

## Secret Names

Store these only in secret storage or a `chmod 600` env file:

```text
BUNNY_STREAM_LIBRARY_ID=<shared-library-id>
BUNNY_STREAM_API_KEY=<backend-only-stream-library-api-key>
BUNNY_STREAM_CDN_HOSTNAME=<signed-hls-cdn-hostname>
BUNNY_TOKEN_SECURITY_KEY=<signed-playback-token-key>
BUNNY_MAX_OUTPUT_RESOLUTION=720p
BUNNY_KEEP_ORIGINAL_ENABLED=false
BUNNY_MP4_FALLBACK_ENABLED=false
BUNNY_OUTPUT_4K_ENABLED=false
```

## Migration Smoke Test

Before any live provider smoke, run the fail-closed readiness gate:

```bash
STRICT_ENV_VALIDATION=yes \
WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env \
BASE44_EXPECTED_PROJECT_NAME='SolutionsIMPACT Onboard' \
BASE44_CURRENT_PROJECT_NAME='<visible Base44 project name>' \
BASE44_CURRENT_PROJECT_URL='<visible Base44 project URL>' \
npm run readiness:live
```

1. Pick one small Wasabi source video.
2. Create one Base44 migration job with `source_key`.
3. Start worker with the env above.
4. Verify job statuses:
   - `checking_source`
   - `creating_bunny_fetch`
   - `bunny_fetch_queued`
   - `bunny_encoding`
   - `completed`
5. Verify completion payload includes:
   - `provider=bunny_stream`
   - `source_provider=wasabi`
   - `source_preserved=true`
   - `bunny_library_id`
   - `bunny_video_id`
   - `playback.hls_url_template`
   - `direct_mp4_url=null`
   - `bunny_video_id` resolved either directly from fetch response or by exact unique title search
6. Verify source object still exists in Wasabi.

Optional provider-only smoke before Base44 wiring:

```bash
SMOKE_SOURCE_KEY='<small-wasabi-video-key>' CONFIRM_BUNNY_FETCH=yes npm run smoke:bunny-fetch
```

This calls Bunny Fetch Video API once. It redacts the signed Wasabi URL and does not delete the source object.

## Large File Gate

After the small file passes, run exactly one largest-file test before bulk migration.

- Use a Wasabi signed URL TTL long enough for server-side fetch: current worker default is 12 hours.
- Do not queue bulk files until the large file finishes.
- If Bunny returns `429`, pause queueing and retry later with backoff.
- If Bunny fetch fails from signed URL expiry, increase `WASABI_SIGNED_URL_EXPIRES_SECONDS` and retry one file.

## Bulk Migration Manifest

Before bulk queueing, create a manifest from a newline-delimited Wasabi key file:

```bash
MIGRATION_KEYS_FILE='<wasabi-keys.txt>' MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' npm run manifest:from-keys
MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' npm run validate:manifest
MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' MIGRATION_BATCH_DIR='migration-batches' MIGRATION_BATCH_SIZE=5 npm run plan:batches
MIGRATION_BATCH_FILE='migration-batches/batch-0001.jsonl' BASE44_QUEUE_PAYLOAD_FILE='base44-queue-payload-0001.json' npm run base44:payload
MIGRATION_BATCH_FILE='migration-batches/batch-0001.jsonl' BASE44_ROLLBACK_PAYLOAD_FILE='base44-rollback-payload-0001.json' npm run base44:rollback-payload
```

Use the exported Base44 payloads to queue jobs gradually. Do not queue bulk migration until small-file and largest-file gates pass.

## Evidence To Capture

- Fill `docs/bunny-setup-evidence-template.md`; keep raw secrets out of the file.
- Bunny library settings screenshot with account details/secrets redacted.
- Bunny account/team screenshot proving the shared owner account and relevant member permissions, with emails partially redacted.
- Worker `npm run verify:all` output before inserting real provider values.
- Worker `npm run status:report` output for local readiness summary.
- Worker `STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run validate:env` output after inserting real provider values.
- Worker `WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run env:redact` output after inserting real provider values.
- Worker `npm run readiness:live` output before live provider smoke.
- Worker `npm run healthcheck` output.
- Worker `npm run verify:safety` output.
- One small-file job lifecycle with raw secrets hidden.
- One largest-file lifecycle with raw secrets hidden.
- Wasabi source object `HEAD` or dashboard proof after migration.
- Base44 playback proof from signed HLS path with no raw Bunny API key in frontend/network payload.
