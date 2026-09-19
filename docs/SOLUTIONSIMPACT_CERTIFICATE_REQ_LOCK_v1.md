# SolutionsIMPACT Certificate - Requirement Lock v1

Status: requirement baseline ready for implementation review  
Date: 2026-08-03  
Stack target: Pure PHP + PDO + HTML5 + FTP deploy on legacy shared hosting

## 1. Product Shape

The system name is `SolutionsIMPACT Certificate`.

The public site is a minimal certificate search and verification experience. It is not a marketing landing page.

Admin work lives under `/admin` and is not promoted from the public home.

## 2. Locked Decisions

1. Certificate numbers use the global company sequence format `CERT000913`, `CERT000914`, `CERT000915`.
2. Certificate numbers run across every project. They do not reset per project.
3. Public verification shows the learner full name.
4. Public home is dark premium: navy, gold, clean, minimal.
5. Admin UI is white, clean, minimal, modern, responsive, and uses IBM Plex Sans Thai with a maximum weight of Semi-Bold (`600`). Bold (`700`) and Extra-Bold (`800`) are not used.
6. Templates are uploaded as PNG, JPG, or JPEG.
7. Template orientation belongs to the template: A4 landscape or A4 portrait.
8. Project is created before batch issuing certificates.
9. Project has a default template, but individual certificates may override template if permitted.
10. Print output uses HTML print as the primary path, not server-side PDF generation.

## 3. Certificate Types

Configurable certificate types:

1. e-learning
2. workshop
3. skill qualification
4. certified / rank / ยศสูงสุด

Certificate types must be configurable in admin settings. They must not be hardcoded.

## 4. Admin Menus

1. Projects
2. Templates
3. Certificates
4. API Clients
5. Audit Logs
6. Settings

Settings includes:

1. Users & Permissions
2. Numbering
3. Certificate Types
4. Certificate Statuses
5. Project Statuses
6. Template Field Types
7. Public Verify Fields
8. Print Defaults
9. API Modes & Scopes
10. Import Mapping
11. Branding
12. Notifications

Settings UX is one compact, single-column page. Configuration values are visible and editable on that page; category cards and an additional section-navigation bar must not add an extra navigation step. Use flat sections and dividers instead of card boxes around every group.

## 4.1 Hosting and Runtime Constraints

1. Pure PHP only. No Laravel, Symfony, or other framework.
2. Must run after FTP upload on legacy shared hosting.
3. No SSH, Composer, Node.js, build command, daemon, worker, or cron dependency for core issuing and verification.
4. Database access uses PDO and prepared statements only.
5. Database connection comes from a local config or environment values added later by the administrator. Credentials are never committed.
6. PDO DSN and driver are configurable. MySQL/MariaDB is the default shared-hosting target. Microsoft SQL Server is supported only when the host provides `pdo_sqlsrv`; database-specific SQL must remain isolated from business logic.
7. Application config must support development and production values without editing feature code.
8. Public document root must not expose config, SQL backups, API secrets, or application logs.

## 5. Users & Permissions

Permission model is locked as:

`Role Template + Per-user Override + Project Access`

Permission layers:

1. Menu access: which menus a user can see.
2. Action permissions: view, create, edit, issue, void, print, import, export, manage API.
3. Project access: all projects, assigned projects, or own projects.

## 6. Project Flow

Print is always scoped to one project:

`Project Detail -> Select participants or all -> Project Print Preview -> Browser Print`

There is no cross-project print selection or global print-preview screen.

1. Create Project.
2. Select certificate type.
3. Select default template.
4. Set project fields: project name, course name, instructor, issue date.
5. Add or import participants.
6. Preview batch.
7. Issue certificate numbers.
8. Print HTML batch.
9. Public search becomes active.

Project ID format example: `PRJ-2026-0001`.

## 7. Template Designer

Template Designer must support:

1. Template gallery with visual card previews.
2. Upload PNG/JPG/JPEG background.
3. Select A4 landscape or A4 portrait.
4. Drag fields onto the certificate.
5. Store positions in millimeters, not arbitrary screen pixels.
6. Save template versions.

Field examples:

1. learner name
2. course name
3. instructor name
4. issue date
5. certificate number
6. QR code
7. project name
8. custom text

Print accuracy rule:

Use A4 millimeter layout:

```css
@page {
  size: A4 landscape;
  margin: 0;
}

.sheet {
  width: 297mm;
  height: 210mm;
  position: relative;
  page-break-after: always;
}
```

Landscape A4 is 297mm x 210mm.  
Portrait A4 is 210mm x 297mm.

## 8. Public Verification

Public home:

`/`

Public verify URL:

`/verify.php?cert=CERT000913`

Valid result shows:

1. status
2. certificate number
3. learner full name
4. course or qualification
5. issue date
6. certificate type
7. project
8. instructor
9. issuer

Invalid result:

`Certificate not found.`

Voided result:

Show that the certificate was voided and show replacement certificate if available.

## 9. API

API clients must be configurable with API keys, scopes, and issue modes.

Issue modes:

1. `reserve_only`
2. `issue_immediate`
3. `issue_pending_review`

Required controls:

1. API key hash, not plain text.
2. Scopes per API client.
3. Idempotency key to prevent duplicate issuing.
4. Request logs.
5. Rate limits.

Required endpoints:

1. `GET /api/health.php`
2. `POST /api/certificates/reserve.php`
3. `POST /api/certificates/issue.php`
4. `POST /api/certificates/batch-issue.php`
5. `GET /api/certificates/verify.php?cert_no=CERT000913`

## 10. Import Legacy Certificates

Existing Canva/manual certificates must be importable into the system.

Import flow:

1. Create legacy project or select project.
2. Upload CSV.
3. Map fields.
4. Validate duplicate certificate numbers.
5. Save as `issued_imported`.
6. Activate public search.

## 11. Status Rules

Certificate statuses:

1. draft
2. reserved
3. pending_review
4. issued
5. issued_imported
6. voided
7. expired

Issued records are not edited directly. Wrong certificates are voided and reissued.

Reserved numbers that are not used should expire but never be reused.

## 12. Audit Controls

Audit log must record:

1. actor
2. action
3. timestamp
4. certificate number
5. project ID
6. API client ID when applicable
7. before and after payload where useful

Required actions:

1. login
2. create project
3. update template
4. issue certificate
5. batch issue
6. print batch
7. void certificate
8. reissue certificate
9. import legacy
10. API request

## 13. Project Bulk Actions

Project participant lists must support:

1. Select all.
2. Select individual learners.
3. Issue selected.
4. Print selected.
5. Override selected template.
6. Void selected if permission allows.
7. Export selected if permission allows.

Print preview must exist before opening the final HTML print pack.

## 14. Production Technical Contract

### Configuration

1. Ship `config.example.php` with placeholders only.
2. Real credentials live in `config.php` or environment values added after FTP upload.
3. `config.php`, logs, imports, and template originals must be protected from direct public access.
4. Config includes PDO DSN, database user/password, base URL, session settings, upload limits, and issuer defaults.

### Database Safety

1. Certificate number allocation occurs inside a PDO transaction.
2. The global sequence row is locked while reserving numbers. Do not implement `latest number + 1` outside a transaction.
3. `cert_no` has a database unique constraint across all projects.
4. API idempotency keys have a unique constraint per API client.
5. Issuing a batch either commits the complete validated allocation or rolls back without partial duplicate numbers.
6. Driver-specific locking SQL is isolated in the database adapter; business services remain driver-neutral.

### Security

1. Admin authentication uses PHP sessions, `password_hash()`, and `password_verify()`.
2. State-changing admin forms require CSRF tokens.
3. Permissions are checked on the server for every menu, action, and project; hidden buttons are not authorization.
4. API keys are displayed once and stored as hashes.
5. Uploads validate MIME type, extension, dimensions, and file size; uploaded files cannot execute as PHP.
6. All database input uses prepared statements. Output is escaped by context.
7. Login, API, verification search, and issue endpoints have configurable rate limits.

### Shared-host Deployment

1. Deployment is a complete FTP-ready directory with no build step.
2. Database schema is delivered as versioned SQL files importable through phpMyAdmin or the host database console.
3. Runtime health page checks PHP version, required PDO driver, writable storage, session support, and database connectivity without exposing secrets.
4. Core issuing, API, public verification, and printing work without background workers.

## 15. Implementation Acceptance Gates

1. Two concurrent issue requests cannot receive the same certificate number.
2. Imported legacy numbers cannot collide with issued or reserved numbers.
3. Public verification correctly distinguishes issued, imported, voided, expired, and not found.
4. A user without project access cannot view, issue, print, or call project actions by direct URL.
5. API immediate, pending-review, and reserve-only clients follow their configured modes.
6. Project-only print preview cannot include certificates from another project.
7. A4 portrait and landscape templates preserve millimeter positions in browser print.
8. Admin and public screens pass desktop and mobile overflow checks.
