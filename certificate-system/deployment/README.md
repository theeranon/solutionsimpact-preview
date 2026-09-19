# DirectAdmin FTP + MySQL Deployment

Production target: PHP 8.1+, MySQL/MariaDB, Apache-compatible `.htaccess`, explicit FTPS or DirectAdmin File Manager over HTTPS, no SSH.
Run every local command from the `certificate-system/` directory.
Local deployment tools require PHP CLI with the `ftp` extension and `rsync`; the hosting server does not need SSH.

## 1. Credential Intake

Only edit `deployment/credentials.local.ini`. It is gitignored and excluded from the upload package.
The tracked `deployment/credentials.example.ini` must always remain placeholder-only.

| Value | Where to enter it | Where it goes |
| --- | --- | --- |
| DirectAdmin panel login | DirectAdmin login page only | Never stored by this project |
| FTPS host, port, user, password | `deployment/credentials.local.ini` | Read locally by `upload-ftp.php`; never uploaded |
| FTP app directory | `deployment.remote_path` | Used only as the remote upload destination |
| MySQL host, database, user, password | `deployment/credentials.local.ini` | Generated into gitignored `config.php`, then uploaded to the app root |
| Production HTTPS URL | `deployment.production_url` | Generated into `config.php` for links and secure cookies |
| Setup key | `application.setup_key` | Generated into `config.php`; entered in the setup form and sent by POST only |
| First Admin password | Browser setup form only | Stored as a password hash in MySQL |

Generate a setup key locally:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Do not paste real passwords or keys into chat, documentation, commits, screenshots, or support tickets.

## 2. DirectAdmin and MySQL

1. Create the certificate domain/subdomain and enable a valid HTTPS certificate.
2. Select PHP 8.1 or newer. Enable `pdo_mysql`, `mbstring`, `fileinfo`, `json`, and `session`.
3. In **Account Manager > MySQL Management**, create one database and one dedicated user. Grant that user all privileges on this database. DirectAdmin may prefix both names; record the exact displayed values.
4. Open phpMyAdmin, select that database, and import `database/schema.mysql.sql`. A successful import creates 10 tables and initializes the global `CERT` sequence at `913`.
5. Keep the database empty of live API traffic until the Admin account, public verification, permissions, and sequence checks pass.

If phpMyAdmin import is unavailable, the initial `setup.php` form can run the same MySQL schema. Manual phpMyAdmin import is preferred because errors are easier to inspect.

## 3. Build and FTPS Upload

Fill `deployment/credentials.local.ini`, then run:

```bash
php deployment/prepare-config.php
php deployment/validate-production-config.php
bash deployment/build-upload-package.sh --initial
php deployment/upload-ftp.php
```

FTPS upload checklist:

- [ ] `production_url` is the final HTTPS URL, including a subdirectory when applicable.
- [ ] `ftp.host` contains a hostname only, without `ftp://` or `ftps://`.
- [ ] `remote_path` is the certificate app document root. Example: `/domains/cert.example.com/public_html`.
- [ ] `tls=true`; plaintext FTP is rejected. The uploader uses explicit FTPS in passive mode.
- [ ] Use `remote_path=/` only for a dedicated FTP account rooted at this app, and explicitly set `allow_ftp_root=true`.
- [ ] Package output is `deployment/dist/certificate-system/`; it contains `.htaccess` and production `config.php`, but no local SQLite database, demo uploads, local config, `.env`, deployment credentials, private keys, or local installer.
- [ ] Local package `config.php` is mode `0600`. Package creation fails if it is not `0600` or `0640`.
- [ ] Before uploading app files, the FTPS helper uses a non-secret temporary file to verify remote `chmod 0600` or `0640`; it removes that probe immediately.
- [ ] The FTPS helper uploads `.htaccess` first and `config.php` last. It restricts remote `config.php` before writing secrets and reapplies the restrictive mode afterward.
- [ ] If FTPS or `SITE CHMOD` is unavailable, automated upload stops before changing application files. Upload through DirectAdmin File Manager over HTTPS and set `config.php` to `0600` or `0640` manually.
- [ ] If `/api/health.php` reports a server-side config permission error after mode `0600`, change only `config.php` to `0640` in DirectAdmin. Never relax it to `0644`.
- [ ] The uploader overwrites matching app files but never deletes existing remote application files.
- [ ] Remote directories/files are normally `755/644`. `storage/uploads/` must be writable by PHP; use `775` only when the hosting ownership model requires it. Never use `777`.

If an upload is interrupted, rerun `php deployment/upload-ftp.php`. No remote cleanup is required.

## 4. Initial Setup and Lockdown

1. Open `https://YOUR_DOMAIN/setup.php` normally. This GET request displays the setup form and contains no setup key.
2. Enter the setup key in the form's password field with the first Super Admin details, then submit. The setup key is sent by POST only; never place it in a URL or query string.
3. Create the first Super Admin with a unique password of at least 12 characters.
4. Confirm Admin login, then log out and open `/admin/dashboard.php` in a private browser window. It must redirect to `/admin/index.php`.
5. Delete remote `setup.php` using DirectAdmin File Manager or FTP after the first Admin exists.
6. Generate a new setup key, replace only `application.setup_key` locally, then rebuild without `--initial` so future uploads do not restore `setup.php`:

```bash
php deployment/prepare-config.php
bash deployment/build-upload-package.sh
php deployment/upload-ftp.php
```

The production `config.php` must remain at the application root because the bootstrap loads it there. Root `.htaccess` blocks HTTP access to `config.php`, `app/`, `database/`, and `storage/`.

## 5. Post-Deploy Verification

Run the automated public/security checks:

```bash
php deployment/verify-deployment.php
```

Required automated results:

- [ ] Plain HTTP redirects to the configured HTTPS URL, even when a client sends `X-Forwarded-Proto: https`.
- [ ] Public home returns HTTP `200` over HTTPS.
- [ ] `/api/health.php` returns `ok: true` and database driver `mysql`.
- [ ] Anonymous `/admin/dashboard.php` returns `302` to `/admin/index.php`.
- [ ] Admin session cookie includes `Secure`, `HttpOnly`, and `SameSite=Lax`.
- [ ] `setup.php` is removed, and `.htaccess`, production/local config files, `.env`, schemas, SQLite data, deployment credentials, `app/`, `database/`, `storage/`, and `deployment/` return `403` or `404` publicly.

Required browser UAT before production sign-off:

- [ ] Log in, log out, and confirm a private browser cannot open any Admin page directly.
- [ ] Create one draft project, upload one PNG/JPG template, position fields, and issue one test certificate.
- [ ] Verify the exact certificate number publicly; confirm full name, course, type, instructor, and issue date.
- [ ] Preview and print that project only on desktop and mobile without shifted template fields.
- [ ] Issue the same API request twice with one `Idempotency-Key`; both responses must return the same certificate number and consume one sequence value.
- [ ] Export a MySQL backup in phpMyAdmin before importing legacy certificates or enabling external API clients.

Production is complete only after the automated checks and browser UAT both pass. A successful FTP transfer alone is not production proof.
