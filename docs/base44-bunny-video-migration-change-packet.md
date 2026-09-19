# Base44 Bunny Video Migration Change Packet

Status: draft only. Do not submit until Bunny library values exist and the correct Base44 project is open.

## Project Guard Before Submit

Run or manually satisfy this guard before pasting the prompt:

```bash
BASE44_EXPECTED_PROJECT_NAME='SolutionsIMPACT Onboard' \
BASE44_CURRENT_PROJECT_NAME='<visible Base44 project name>' \
BASE44_CURRENT_PROJECT_URL='<visible Base44 project URL>' \
BASE44_ALLOWED_PROJECT_URL_PATTERN='solutionsimpact|onboard' \
npm run base44:guard
```

If this fails, stop. Do not submit the prompt.

## One-Prompt Base44 Instruction

Migrate only the existing video streaming/compression path from Cloudinary/Wasabi direct playback to Bunny Stream while preserving every unrelated Cloudinary feature and all existing onboarding workflows — use the existing CompressionJob flow if present; do not create a second video management system; do not delete source Wasabi files; add or adapt backend endpoints so the external worker can claim one pending video job, receive `source_key`, accept batch queue payloads shaped as `{ provider, migration_mode, max_output_resolution, source_preserved, jobs: [{ idempotency_key, source_key, title, target_system }] }`, accept rollback payloads shaped as `{ provider, action: "rollback_batch", reason, source_preserved, jobs: [{ idempotency_key, source_key, target_system, rollback_status, restore_playback_from_source }] }`, report heartbeat statuses `checking_source`, `creating_bunny_fetch`, `bunny_fetch_queued`, `bunny_encoding`, `completed`, `failed`, and complete with `provider=bunny_stream`, `bunny_library_id`, `bunny_video_id`, `playback.hls_url_template`, `max_output_resolution=720p`, `source_preserved=true`; accept worker completion where `bunny_video_id` is resolved after Bunny Fetch using the worker's unique `si-job-...` title; store Bunny identifiers on the existing lesson/onboarding video record; learner/onboard playback must call a backend signed-HLS endpoint and must never expose `BUNNY_STREAM_API_KEY`, Wasabi secret, raw signed Wasabi URL, or Bunny API credentials in frontend code or data tables; add duplicate-job protection so the same `source_key` cannot create multiple active migrations; add admin UI status/progress/retry/cancel/bulk-select only where the current video manager already exists; keep Cloudinary config untouched except no longer using it for this video migration path; add environment/secret names only as placeholders: `BUNNY_STREAM_LIBRARY_ID`, `BUNNY_STREAM_API_KEY`, `BUNNY_STREAM_CDN_HOSTNAME`, `BUNNY_TOKEN_SECURITY_KEY`, `BUNNY_MAX_OUTPUT_RESOLUTION=720p`, `BUNNY_KEEP_ORIGINAL_ENABLED=false`, `BUNNY_MP4_FALLBACK_ENABLED=false`, `BUNNY_OUTPUT_4K_ENABLED=false`; finish all code/data/backend changes in this one run with no continue prompt; after implementation, report exact changed files/entities/functions, how to verify in preview, and whether Publish is required.

## Verification Required Before Accepting Base44 Reply

- Data: `CompressionJob` or equivalent has fields for `bunny_library_id`, `bunny_video_id`, status/progress/error, and no raw secrets.
- Code: worker endpoints require bearer auth and never return raw Bunny/Wasabi secrets to frontend.
- Behavior: create one small Wasabi video migration job, worker claims it, Bunny fetch queues, status updates, completion stores Bunny video ID.
- Playback: onboard video player uses signed HLS backend flow, not direct Wasabi URL and not Bunny API key.
- Safety: duplicate source video cannot create two active jobs; retry/cancel work.

## Stop Conditions

- Correct Base44 project is not open.
- `npm run base44:guard` fails or project identity is unclear.
- Bunny library/API values do not exist yet.
- Base44 asks to publish. Publish requires fresh user confirmation.
- Any screen asks for paid plan, card, destructive delete, or visible secret entry.
