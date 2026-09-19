# Bunny Migration Completion Audit

Status: not complete. Local worker/package is ready for provider smoke, but Bunny and Base44 live gates remain.

## Requirements

| Requirement | Current evidence | Status |
| --- | --- | --- |
| Setup Bunny shared Stream library | `docs/bunny-provider-setup-runbook.md` exists, but dashboard is still at login gate | Missing external proof |
| Use correct Bunny owner account/team | Runbook requires SolutionsIMPACT/shared owner account and team/sub-user access; no dashboard proof yet | Missing external proof |
| Capture Bunny setup evidence without secrets | `docs/bunny-setup-evidence-template.md` exists for redacted account/library/settings proof | Template ready, not filled |
| Provide operator quickstart | `docs/bunny-migration-quickstart.md` gives exact post-login command order | Locally proven |
| Provide local status report | `npm run status:report` summarizes local readiness and remaining external gates without provider calls | Locally proven |
| Migrate Wasabi video to Bunny | Worker implements Wasabi signed GET -> Bunny Fetch -> poll -> Base44 complete; no live source key tested yet | Local ready, live unverified |
| Preserve Wasabi originals | Worker has no delete API; completion payload sends `source_preserved=true`; `npm run verify:safety` checks no delete commands | Locally proven |
| Default 720p and unsafe outputs off | `loadConfig()` defaults 720p and rejects keep-original, MP4 fallback, and 4K true values | Locally proven |
| Handle Bunny Fetch API response shape | Worker resolves video id directly or via `List Videos` exact unique title search | Locally proven |
| Prepare minimal Base44 change | `docs/base44-bunny-video-migration-change-packet.md` exists and is scoped to video streaming path | Draft ready, not submitted |
| Prevent wrong Base44 project submit | `npm run base44:guard` fails closed unless visible current project evidence matches expected project | Locally proven |
| Bulk migration control | `npm run manifest:from-keys` creates de-duplicated JSONL manifest; `npm run validate:manifest` rejects duplicate/unsafe rows; `npm run plan:batches` creates bounded batch files; `npm run base44:payload` exports queue body; `npm run base44:rollback-payload` exports rollback body | Locally proven |
| Real env validation | `STRICT_ENV_VALIDATION=yes` rejects placeholder provider values before any live provider call | Locally proven |
| Redacted env evidence | `npm run env:redact` prints presence/fingerprints without raw secrets | Locally proven |
| Live readiness gate | `npm run readiness:live` combines strict env, Base44 project guard, and no-confirm Bunny smoke guard without provider calls | Locally proven |
| Provider smoke | `npm run smoke:bunny-fetch` exists and is gated by `CONFIRM_BUNNY_FETCH=yes` | Ready, not run against Bunny |

## Latest Local Proof

```text
npm test -> 27 pass, 0 fail
npm run verify:safety -> ok=true
npm run validate:env -> ok=true for template-safe defaults, placeholders listed without printing secret values
WORKER_ENV_FILE=.env.example npm run env:redact -> prints redacted key report and no raw secret values
npm run status:report -> summarizes local readiness and remaining external gates without provider calls
STRICT_ENV_VALIDATION=yes npm run validate:env -> rejects placeholder provider values
npm run base44:guard -> fails closed until current Base44 project name/URL are provided
npm run readiness:live -> fails closed until strict real env and Base44 project proof exist
npm run verify:all -> ok=true, provider_calls=false, includes fail-closed readiness/Base44 and no-confirm Bunny smoke gates
manifest dry-run -> de-dupes source_key and writes JSONL
npm run validate:manifest -> verifies Bunny provider, 720p, source_preserved, video extensions, no duplicate source_key
npm run plan:batches -> writes bounded batch JSONL files and summary without provider calls
npm run base44:payload -> writes Base44 queue payload from one batch without provider calls
npm run base44:rollback-payload -> writes Base44 rollback payload from one batch without provider calls
```

## Remaining Gates

1. Login Bunny dashboard.
2. Verify the account is the intended SolutionsIMPACT/shared owner account.
3. Invite/use team members with least privilege instead of sharing owner credentials.
4. Create/select shared Stream library.
5. Configure max 720p, keep original off, MP4 fallback off, 4K off.
6. Put Bunny values into secret storage or `chmod 600` env file.
7. Run `STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run validate:env`.
8. Run/pass `npm run readiness:live`.
9. Run provider-only smoke with one small Wasabi source key.
10. Run one largest-file smoke.
11. Run/pass `npm run base44:guard` with visible Base44 project name and URL.
12. Submit Base44 one-prompt packet only in the correct project.
13. Verify Base44 data/code/behavior/playback/security before publish.
