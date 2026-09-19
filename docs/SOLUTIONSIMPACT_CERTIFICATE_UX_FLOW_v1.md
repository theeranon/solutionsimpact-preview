# SolutionsIMPACT Certificate - UX Flow v1

Status: draft for review  
Date: 2026-08-03

## One-Screen Map

```mermaid
flowchart LR
  PUBLIC["Public<br/>/"] --> VERIFY["Search CERT No.<br/>Verified Result"]
  ADMIN["Admin<br/>/admin"] --> DASH["Dashboard"]
  SYSTEM["External System<br/>API Key"] --> API["Reserve / Issue / Pending"]

  DASH --> PROJECTS["Projects"]
  DASH --> TEMPLATES["Templates"]
  DASH --> CERTS["Certificates"]
  DASH --> CLIENTS["API Clients"]
  DASH --> LOGS["Audit Logs"]
  DASH --> SETTINGS["Settings"]

  PROJECTS --> ISSUE["Issue Batch"]
  ISSUE --> PRINT["Project-only Print Preview"]
  TEMPLATES --> GALLERY["Template Card Gallery"]
  GALLERY --> DESIGN["Drag Fields"]
  SETTINGS --> PERMS["Users & Permissions"]
  API --> ISSUE
  ISSUE --> VERIFY
```

Settings is one flat, single-column configuration page. All sections are visible in the normal page flow; there is no category-card landing page and no additional section menu above the settings.

## Public Screens

### Public Home

```txt
/
┌────────────────────────────────────────────┐
│                                            │
│        SolutionsIMPACT Certificate         │
│                                            │
│        Verify official certificate         │
│                                            │
│   [ CERT000913                         ]   │
│                 [ Verify ]                 │
│                                            │
└────────────────────────────────────────────┘
```

### Verified Result

```txt
/verify.php?cert=CERT000913
┌────────────────────────────────────────────┐
│ VALID                                      │
│                                            │
│ CERT000913                                 │
│ Learner Full Name                          │
│ AI FOR YOUTH (DSR)                         │
│ Foundation Level (4 Hours)                 │
│                                            │
│ Issued: 30 July 2026                       │
│ Type: e-learning                           │
│ Project: PRJ-2026-0001                     │
│ Instructor: Dr. Example                    │
│ Issuer: SolutionsIMPACT                    │
└────────────────────────────────────────────┘
```

## Admin Screens

### Login

```txt
/admin
┌────────────────────────────┐
│ SolutionsIMPACT Certificate│
│ Admin                      │
│                            │
│ Email                      │
│ Password                   │
│ [ Login ]                  │
└────────────────────────────┘
```

### Dashboard

```txt
/admin/dashboard.php
┌────────────────────────────────────────────────────┐
│ Projects | Templates | Certs | API | Logs | Settings│
├────────────────────────────────────────────────────┤
│ Last Cert: CERT000950                              │
│ Today Issued: 38                                   │
│ Pending API: 4                                     │
│ Projects Active: 7                                 │
└────────────────────────────────────────────────────┘
```

### Project Issue Flow

```mermaid
flowchart TD
  A["Create Project"] --> B["Choose Cert Type"]
  B --> C["Choose Default Template"]
  C --> D["Set Course / Instructor / Date"]
  D --> E["Import Participants"]
  E --> F["Select Participants / All"]
  F --> G["Issue Cert Numbers"]
  G --> H["Project-only Print Preview"]
  H --> J["Print HTML Pack"]
  J --> I["Public Verify Active"]
```

### Template Designer Flow

```mermaid
flowchart TD
  A["Template List<br/>Card thumbnails"] --> B["Open Template"]
  B --> C["Upload PNG/JPG"]
  C --> D["A4 Landscape / Portrait"]
  D --> E["Place Fields in mm"]
  E --> F["Test Print"]
  F --> G["Save Template Version"]
```

Template list must be visual cards, not a plain table, because admins need to see the certificate background before choosing it.

## Project Bulk Actions

Project participant list must support:

1. Select all.
2. Select individual learners.
3. Issue selected.
4. Print selected.
5. Override selected template.

Print preview must exist before opening the final print pack.

### Users & Permissions Flow

```mermaid
flowchart TD
  A["Add User"] --> B["Choose Role Template"]
  B --> C["Set Menu Access"]
  C --> D["Set Action Permissions"]
  D --> E["Assign Projects"]
  E --> F["Save Per-user Override"]
```

## Mobile Rule

Public and Admin must be responsive on phones.

Template designer can support mobile viewing and small edits. Accurate drag placement and batch print are desktop-first.
