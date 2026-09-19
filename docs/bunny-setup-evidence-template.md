# Bunny Setup Evidence Template

Use this file after Bunny dashboard is open. Do not paste raw API keys, token keys, passwords, or signed URLs.

## Account

- Bunny login email domain: `<company-domain-only>`
- Owner account name shown in dashboard: `<redacted-safe-account-name>`
- Account type: `SolutionsIMPACT/shared company account`
- Team/sub-users enabled: `<yes/no>`
- Personal operator email invited: `<yes/no>`
- Billing/card prompt seen: `<yes/no>`
- Paid-plan consent required: `<yes/no>`

## Stream Library

- Library name: `solutionsimpact-shared-video`
- Library ID: `<library-id>`
- CDN hostname: `<hostname>`
- Created/verified date: `<YYYY-MM-DD>`
- Used by systems:
  - onboarding: `<yes/no>`
  - e-learning: `<yes/no>`

## Encoding Settings

- Max output resolution: `720p`
- Keep original files: `disabled`
- MP4 fallback: `disabled`
- 4K output: `disabled`
- Premium codecs/encoding: `disabled unless separately approved`

## Security Settings

- Token authentication/signed playback: `<enabled/disabled>`
- Allowed origins/referrers:
  - `<Base44 onboarding domain>`
  - `<e-learning domain>`
- Stream API key stored backend-only: `<yes/no>`
- Stream API key fingerprint only: `<first-4-last-4>`
- Token security key stored backend-only: `<yes/no>`
- Token security key fingerprint only: `<first-4-last-4>`

## Worker Env Install

- Env file path: `/etc/video-bunny-migration-worker/worker.env`
- Env file permission: `600`
- Real env strict validation:
  - command: `STRICT_ENV_VALIDATION=yes WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run validate:env`
  - result: `<ok/fail>`
- Redacted env report:
  - command: `WORKER_ENV_FILE=/etc/video-bunny-migration-worker/worker.env npm run env:redact`
  - result: `<ok/fail>`
- Live readiness:
  - command: `npm run readiness:live`
  - result: `<ok/fail>`

## Smoke Evidence

- Small Wasabi source key: `<source-key>`
- Bunny video ID: `<video-id>`
- Bunny encode status: `<status>`
- Base44 job ID: `<job-id>`
- Playback proof: `<signed-hls-backend-route-or-redacted-note>`
- Wasabi source HEAD after migration: `<exists/not-checked>`

## Blockers

- OTP/CAPTCHA: `<yes/no>`
- Card/paid consent: `<yes/no>`
- Missing secret: `<which one, no value>`
- Wrong Base44 project: `<yes/no>`
