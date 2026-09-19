# Certificate API Contract

Base URL: the production certificate HTTPS URL. All responses are JSON.

## Authentication

Admin creates an API Client with explicit scopes, allowed Project IDs, rate limit, and one issue mode. The plaintext key is shown once.

```http
Authorization: Bearer sic_...
Content-Type: application/json
```

Write endpoints also require an idempotency key containing 8-190 ASCII letters, numbers, `.`, `_`, `:`, or `-`.

```http
Idempotency-Key: lms-order-2026-000123
```

Reusing the same key and request replays the stored response. Reusing it with different data returns `409 idempotency_conflict`. Concurrent duplicates serialize behind the first transaction and then replay its response. Issuance, sequence allocation, and the stored response commit atomically; a terminated request rolls all of them back.

## Issue Modes

| Client mode | New status | Public verify | Project print | Admin action |
| --- | --- | --- | --- | --- |
| `reserve_only` | `reserved` | No | No | Select learner and Issue to approve |
| `issue_pending_review` | `pending_review` | No | No | Select learner and Issue to approve |
| `issue_immediate` | `issued` | Yes | Yes | None |

Approval changes the existing reserved/pending certificate to `issued`; it does not allocate another number.

## Endpoints

### Health

`GET /api/health.php`

No authentication. Returns `200` when PHP and the database connection are available.

### Verify

`GET /api/certificates/verify.php?cert_no=CERT000913`

Required scope: `verify`. Returns only `issued` or `issued_imported` certificates. Pending, reserved, voided, and unknown numbers return `404`.

### Reserve

`POST /api/certificates/reserve.php`

Required scope: `reserve`. Always creates a `reserved` certificate.

### Issue One

`POST /api/certificates/issue.php`

Required scope: `issue`. Status follows the API Client issue mode.

```json
{
  "project_id": 1,
  "full_name": "Learner Full Name",
  "email": "learner@example.com",
  "external_id": "LMS-1001",
  "metadata": {
    "order_id": "ORDER-1001"
  }
}
```

### Issue Batch

`POST /api/certificates/batch-issue.php`

Required scope: `batch_issue`. Default maximum: 200 learners and 2 MB per request. The full batch is transactional; one invalid learner rolls back every learner and certificate in that request.

```json
{
  "project_id": 1,
  "learners": [
    {
      "full_name": "First Learner",
      "email": "first@example.com",
      "external_id": "LMS-1001",
      "metadata": {}
    },
    {
      "full_name": "Second Learner",
      "external_id": "LMS-1002",
      "metadata": {}
    }
  ]
}
```

## Success Response

Write endpoints return `201`.

```json
{
  "ok": true,
  "mode": "issue_pending_review",
  "certificate": {
    "id": 123,
    "cert_no": "CERT001035",
    "participant_id": 456,
    "existing": false,
    "approved": false
  }
}
```

Batch responses use `certificates` as an array. The Project must be `active` and have a default template before any number is allocated.

## Errors

| HTTP | Error | Meaning |
| --- | --- | --- |
| `400` | `missing_idempotency_key` / `invalid_idempotency_key` | Write request key missing or malformed |
| `401` | `missing_api_key` / `invalid_api_key` | Bearer key missing or invalid |
| `403` | `scope_denied` / `project_denied` | Client lacks scope or Project access |
| `404` | `not_found` | No publicly valid certificate |
| `409` | `idempotency_conflict` / `idempotency_in_progress` | Key reuse conflict, or a legacy unfinished claim |
| `413` | `payload_too_large` | Request exceeds configured body limit |
| `422` | `validation_failed` | Payload, Project state, or template requirement failed |
| `429` | `rate_limit_exceeded` | Client exceeded its per-minute limit |
| `500` | `server_error` | Internal failure; no raw database error is returned |

## Client Retry Rule

Retry network errors and `409 idempotency_in_progress` using the same idempotency key and unchanged JSON. A retry after a terminated request safely starts again because its uncommitted certificate number was rolled back. Do not retry a changed request with an old key. Store the returned `cert_no` in the caller's own record.
