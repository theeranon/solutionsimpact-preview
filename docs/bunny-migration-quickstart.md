# Bunny Migration Quickstart

Status: use only after Bunny is opened with the SolutionsIMPACT/shared company account.

## 1. Prove Bunny Setup

Fill this first. Do not paste raw secrets.

```text
docs/bunny-setup-evidence-template.md
```

Required Bunny settings:

- Library: `solutionsimpact-shared-video`
- Max output resolution: `720p`
- Keep original files: disabled
- MP4 fallback: disabled
- 4K output: disabled
- Token authentication/signed playback: enabled
- Wasabi originals: preserved

Optional local status report:

```bash
npm run status:report
```

## 2. Install Worker Env

Put real values into `/etc/video-bunny-migration-worker/worker.env` with permission `600`.

```bash
STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run validate:env
WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run env:redact
```

## 3. Prove Correct Base44 Project

```bash
BASE44_EXPECTED_PROJECT_NAME='SolutionsIMPACT Onboard' \
BASE44_CURRENT_PROJECT_NAME='<visible Base44 project name>' \
BASE44_CURRENT_PROJECT_URL='<visible Base44 project URL>' \
BASE44_ALLOWED_PROJECT_URL_PATTERN='solutionsimpact|onboard' \
npm run base44:guard
```

## 4. Run Readiness Gate

```bash
STRICT_ENV_VALIDATION=yes \
WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env \
BASE44_EXPECTED_PROJECT_NAME='SolutionsIMPACT Onboard' \
BASE44_CURRENT_PROJECT_NAME='<visible Base44 project name>' \
BASE44_CURRENT_PROJECT_URL='<visible Base44 project URL>' \
npm run readiness:live
```

## 5. Run One Provider Smoke

```bash
SMOKE_SOURCE_KEY='<small-wasabi-video-key>' CONFIRM_BUNNY_FETCH=yes npm run smoke:bunny-fetch
```

Stop if the source object is missing, Bunny fetch fails, encode fails, or any raw secret appears in output.

## 6. Queue One Base44 Batch

The files below are local runtime artifacts. Do not commit them.

```bash
MIGRATION_KEYS_FILE='<wasabi-keys.txt>' MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' npm run manifest:from-keys
MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' npm run validate:manifest
MIGRATION_MANIFEST_FILE='migration-manifest.jsonl' MIGRATION_BATCH_DIR='migration-batches' MIGRATION_BATCH_SIZE=5 npm run plan:batches
MIGRATION_BATCH_FILE='migration-batches/batch-0001.jsonl' BASE44_QUEUE_PAYLOAD_FILE='base44-queue-payload-0001.json' npm run base44:payload
MIGRATION_BATCH_FILE='migration-batches/batch-0001.jsonl' BASE44_ROLLBACK_PAYLOAD_FILE='base44-rollback-payload-0001.json' npm run base44:rollback-payload
```

Queue only `batch-0001` first. Do not queue the next batch until playback and Wasabi source preservation are verified.

## Stop Conditions

- Bunny asks for card, paid plan, or paid consent.
- OTP/CAPTCHA appears.
- Base44 project name or URL is unclear.
- `npm run readiness:live` fails.
- Source Wasabi object cannot be proven still present.
