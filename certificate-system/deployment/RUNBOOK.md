# Certificate System: Production Deployment Runbook

Companion to `README.md` (which has the field-by-field detail). This file is the ordered, tick-as-you-go sequence with gates and rollback. Nothing here is executed automatically; every step that touches the host is run by a human.

## 0. Pre-flight (local, no host access)
Run from `certificate-system/`:
```bash
for f in $(find . -name '*.php' -not -path './deployment/dist/*'); do php -l "$f" >/dev/null || echo "LINT FAIL $f"; done
for t in tests/api-idempotency tests/auth-login tests/certificate-runtime tests/print-selection \
         tests/project-scope-authorization tests/security-permissions tests/template-versioning; do php $t.php || echo "FAIL $t"; done
```
Gate: no lint failures, all seven tests print "passed". The two `*-mysql.php` tests and `idempotency-worker.php` need a MySQL server or run as helpers; run the MySQL ones against a scratch database before first go-live.

## 1. Host prerequisites (DirectAdmin, human)
PHP 8.1+, `pdo_mysql mbstring fileinfo json session`, HTTPS certificate valid, one MySQL DB + dedicated user, backup of the DB before any later re-deploy.

## 2. Database
Import `database/schema.mysql.sql` via phpMyAdmin. Gate: 10 tables, sequence `CERT` = 913.

## 3. Credentials and package (local)
Fill only `deployment/credentials.local.ini` (gitignored). Then:
```bash
php deployment/prepare-config.php
php deployment/validate-production-config.php     # gate: must pass
bash deployment/build-upload-package.sh --initial
```
Inspect `deployment/dist/certificate-system/`: no `database.sqlite`, no demo uploads, no `credentials*.ini`, `config.php` mode 0600/0640.

## 4. Upload (human decision, FTPS)
`php deployment/upload-ftp.php` (explicit FTPS only). Needs the go decision from James and the FTP credentials. If `SITE CHMOD` unsupported, upload via DirectAdmin File Manager and set `config.php` to 0600/0640 by hand. Interrupted upload: just rerun.

## 5. First-run setup
Open `/setup.php`, enter the setup key by POST form, create the first Super Admin (12+ char password). Log out and confirm `/admin/dashboard.php` redirects when anonymous. Delete remote `setup.php`. Rotate the setup key locally, rebuild WITHOUT `--initial`, re-upload.

## 6. Verify
```bash
php deployment/verify-deployment.php
```
Then browser UAT from `README.md` section 5 (draft project, template upload, issue, public verify, print, idempotent API call, phpMyAdmin backup). Sign-off requires both.

## 7. Rollback
- Files: re-upload the previous `deployment/dist` package (keep one copy per release; the uploader never deletes remote files, so a bad new file must be overwritten or removed by hand).
- Data: restore the phpMyAdmin export taken before the release. Certificate numbers are sequential and public; do not restore an older DB after certificates were issued externally without reconciling numbers.
- Emergency stop: disable API clients in Admin > API clients, or rename `api/` via File Manager.

## 8. Decisions needed from James
Production domain/subdomain; who owns FTP and MySQL credentials; whether legacy certificates (import) go live at launch; go/no-go for step 4.
