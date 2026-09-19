# onboard STATUS

Updated 2026-09-20 (Claude, autonomous pass; local only, nothing pushed/deployed).

- Redesign V4-V11 preview pages: committed. V11 is the current one.
- certificate-system (PHP/SQLite dev, MySQL prod): php -l clean on all files; 7 SQLite tests pass; MySQL tests not run (no MySQL server here). Not deployed. See `certificate-system/deployment/RUNBOOK.md`.
- worker/ (Wasabi to Bunny migration): `npm test` 31/31, `verify:all` ok, `npm run dry-run` works against fixtures with zero provider calls. Live mode is off by default (see `docs/bunny-dry-run.md`). No Bunny/Wasabi API has been called.
- certificate-prototype/: static prototype, committed as-is, not reviewed.
- Open: live cutover needs James (Bunny library id, credentials, go decision).
