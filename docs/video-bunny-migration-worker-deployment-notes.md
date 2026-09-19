# Video Bunny Migration Worker Deployment Notes

Status: Bunny login/provider setup pending. No Bunny library configured yet. No Base44 publish/deploy done.

## Local Artifacts

- Worker package: `worker/`
- Systemd unit: `worker/deploy/video-bunny-migration-worker.service`
- Env template: `worker/.env.example`
- Main flow: Wasabi source object -> presigned GET URL -> Bunny Stream Fetch Video API -> Bunny encoded HLS playback -> Base44 completion payload.
- Fetch ID resolution: worker assigns a unique `si-job-...` title; if Bunny Fetch response does not return a video ID, worker resolves it with `List Videos` search by that exact title.

## Provider Target

- Provider: Bunny Stream.
- One shared library for onboarding and e-learning.
- Account ownership: library must live under the intended SolutionsIMPACT/shared Bunny account; use team members/sub-users instead of shared credentials.
- Max output resolution: `720p`.
- Keep original: off.
- MP4 fallback: off.
- 4K output: off.
- Wasabi source: preserved, never deleted by this worker.

## Worker Bootstrap Checklist

1. Install base packages:
   `sudo apt-get update && sudo apt-get install -y nodejs npm fail2ban unattended-upgrades rsync`
   Or run `worker/deploy/bootstrap-ubuntu.sh` after copying the repository.
2. Create service account:
   `sudo useradd --system --create-home --shell /usr/sbin/nologin video-worker`
3. Copy worker to `/opt/video-bunny-migration-worker`.
4. Create `/etc/video-bunny-migration-worker/worker.env` with `chmod 600`.
5. Populate only secret storage or the `600` env file with Base44, Wasabi, and Bunny values from `worker/.env.example`.
6. Validate real env without exposing secrets:
   `STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run validate:env`
7. Run live readiness gate before any provider smoke:
   `STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env BASE44_CURRENT_PROJECT_NAME='<visible Base44 project name>' BASE44_CURRENT_PROJECT_URL='<visible Base44 project URL>' npm run readiness:live`
8. Enable service:
   `sudo systemctl enable --now video-bunny-migration-worker`
9. Verify:
   `npm run healthcheck`, `systemctl status video-bunny-migration-worker`, `journalctl -u video-bunny-migration-worker -n 100`

## Base44 Minimal Change Contract

Base44 should keep the existing `CompressionJob` flow if available, but change the video path only:

- Before sending changes, prove the correct project with `npm run base44:guard` using the visible Base44 project name and URL.
- Job input remains `source_key` from Wasabi.
- Worker claim capability should accept `provider=bunny_stream` and `migration_mode=wasabi_url_fetch`.
- Job status should support `checking_source`, `creating_bunny_fetch`, `bunny_fetch_queued`, `bunny_encoding`, `completed`, `failed`.
- Completion payload must store `bunny_library_id`, `bunny_video_id`, `playback.hls_url_template`, `max_output_resolution`, `source_preserved`.
- Frontend learner/onboard playback should use signed HLS backend flow, not raw Bunny API key and not direct Wasabi video URL.

## Rollback

1. Stop worker: `sudo systemctl stop video-bunny-migration-worker`
2. Disable autostart: `sudo systemctl disable video-bunny-migration-worker`
3. Export rollback payload for the affected batch:
   `MIGRATION_BATCH_FILE='migration-batches/batch-0001.jsonl' BASE44_ROLLBACK_PAYLOAD_FILE='base44-rollback-payload-0001.json' npm run base44:rollback-payload`
4. In Base44, apply rollback payload or switch video playback path back to previous Wasabi/Cloudinary path if needed.
5. Keep original Wasabi source video objects untouched.

## Pending Evidence

- Bunny shared library ID and CDN hostname.
- Bunny library setting proof: max 720p, keep original off, MP4 fallback off, 4K off.
- Strict real-env validation proof after Bunny/Base44/Wasabi values are installed.
- `npm run readiness:live` proof before live Bunny smoke.
- Base44 endpoint contract verified in real app.
- One small Wasabi source migration smoke test.
- One largest-file migration smoke test.
- Bulk manifest validation and batch plan proof before queueing more than one file.
- Rollback payload proof for each batch before queueing it.
- Direct playback security proof: no raw Bunny API key in frontend, signed HLS only.
