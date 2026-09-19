# SolutionsIMPACT Certificate

Pure PHP certificate issuing, printing, API, and public verification system for legacy shared hosting.

## Runtime

- PHP 8.1 or newer.
- PDO MySQL for production shared hosting.
- PDO SQLite for local UAT only.
- Apache-compatible hosting with `.htaccess`, or equivalent server rules that block `app/`, `database/`, and `storage/`.
- No framework, Composer, Node.js, SSH, worker, or build step.

## Local UAT

```bash
LOCAL_ADMIN_PASSWORD='choose-a-12-character-password' php bin/install-local.php
php -S 127.0.0.1:8098 -t .
```

Open:

- Public verification: `http://127.0.0.1:8098/`
- Admin: `http://127.0.0.1:8098/admin/`
- Health: `http://127.0.0.1:8098/api/health.php`

## Shared-host Deployment

Use the no-SSH DirectAdmin runbook in [`deployment/README.md`](deployment/README.md).
It provides an ignored credential intake file, production config generator,
clean upload-package builder, FTPS uploader, MySQL/phpMyAdmin instructions, and
post-deploy verification.

## Configuration Safety

`config.php` and `config.local.php` are gitignored. The deployment package excludes local config, local databases, `.env`, credentials, and private-key files. Production `config.php` is packaged as `0600`; the FTPS uploader requires remote `0600` or `0640` support before uploading it. Plain FTP is blocked. Never upload database exports, logs, or plaintext API keys into a public directory. API keys are shown once and stored as password hashes.

Initial setup uses a normal GET request to display the form. The setup key is entered into that form and sent by POST only; never place it in a URL or query string.

## Certificate Number Safety

All Admin and API issuing uses `App\CertificateService`. Number allocation locks the global sequence inside a PDO transaction and relies on database unique constraints for `cert_no` and `sequence_value`. Never implement a separate `MAX(cert_no) + 1` path.

API issuance and its idempotency response commit in the same transaction. Project printing uses session-bound selection tokens and a configurable batch limit under **Settings > Print Defaults**; certificate ID lists are never placed in print URLs.

## API

Full integration contract: [`docs/API.md`](docs/API.md).

Every write request requires:

```text
Authorization: Bearer <api-key>
Idempotency-Key: <unique-request-id>
Content-Type: application/json
```

Endpoints:

- `GET /api/health.php`
- `GET /api/certificates/verify.php?cert_no=CERT000913`
- `POST /api/certificates/reserve.php`
- `POST /api/certificates/issue.php`
- `POST /api/certificates/batch-issue.php`

Issue payload:

```json
{
  "project_id": 1,
  "full_name": "Learner Full Name",
  "email": "learner@example.com",
  "external_id": "LMS-1001",
  "metadata": {}
}
```

## Database Driver Scope

The delivered production target is MySQL/MariaDB and must be verified on the actual host before sign-off. Local UAT uses SQLite. PDO keeps connection configuration isolated, but Microsoft SQL Server requires a separate `pdo_sqlsrv` schema and SQL compatibility pass before deployment; changing only the DSN is not sufficient.
