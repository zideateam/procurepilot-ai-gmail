# ProcurePilot API Reference

This is the submission-facing API reference for the routes implemented in this
repository. All examples use fictional data. Never put Gmail refresh tokens,
OpenAI keys, Render service keys, real mailbox content, or private attachments
in a request example, browser URL, log, or source repository.

## Boundary and authentication summary

| Surface | Authentication | Intended caller | Response type |
| --- | --- | --- | --- |
| FastAPI ML/RAG | `X-ProcurePilot-Service-Key` server-only header | Laravel/PHP only | JSON |
| Laravel internal procurement tools | Laravel session, CSRF token, tenant and role checks | Same-origin authenticated Laravel UI | JSON |
| Laravel browser/form routes | Laravel session and CSRF protection where state changes | Browser user | HTML or redirect |
| Gmail and OpenAI | Server-side integrations, not public ProcurePilot APIs | Laravel/PHP only | Not exposed to browser |

FastAPI receives only sanitized structured fields. It never receives raw Gmail
body text, attachments, Gmail identifiers, OAuth tokens, OpenAI keys, or
Laravel database credentials.

## FastAPI ML/RAG service

Base URL in local UAT: `http://127.0.0.1:8001`. Render uses its HTTPS service
URL. `/health` and `/ready` are public health checks; all `/v1/*` routes require
the server-only service-key header.

### `GET /health`

Request:

```http
GET /health HTTP/1.1
```

Successful response (`200`):

```json
{"status":"ok"}
```

### `GET /ready`

Request:

```http
GET /ready HTTP/1.1
```

Successful response (`200`):

```json
{"status":"ready","models":"classifier_and_policy_index_loaded"}
```

Unavailable-model response (`503`):

```json
{"detail":"models_unavailable"}
```

### `POST /v1/classify`

Required header:

```http
X-ProcurePilot-Service-Key: $AI_SERVICE_API_KEY
Content-Type: application/json
```

Request:

```json
{"text":"purchase managed network switches for the fictional office"}
```

Successful response (`200`, values vary by model artifact):

```json
{
  "request_id":"11111111-1111-4111-8111-111111111111",
  "category":"IT Equipment",
  "model_version":"phase07-synthetic-v1",
  "probabilities":{"IT Equipment":0.22,"Facilities":0.18},
  "confidence":0.22,
  "needs_review":true,
  "confidence_limitation":"Synthetic-only model metrics are limited; human review remains required for low confidence."
}
```

Invalid-service-key response (`401`):

```json
{"detail":"service_auth_invalid"}
```

### `POST /v1/policy-search`

Required header: `X-ProcurePilot-Service-Key` as above.

Request:

```json
{
  "request_id":"22222222-2222-4222-8222-222222222222",
  "organization_id":1,
  "permissions":["policy.read"],
  "question":"How many quotations are required for a fictional BDT 197000 furniture request?"
}
```

Successful response (`200`):

```json
{
  "request_id":"22222222-2222-4222-8222-222222222222",
  "index_version":"policy-rag-v1",
  "citations":[{
    "source_id":"POL-QUOTES",
    "policy_version":"1.0",
    "effective_date":"2026-01-01",
    "section_id":"POL-QUOTES-2",
    "section_title":"Competitive quotation count",
    "excerpt":"For a planned purchase from BDT 50,000 through BDT 300,000, collect at least two comparable written quotations.",
    "score":0.43
  }],
  "abstained":false,
  "reason":null
}
```

### `POST /v1/analyze-procurement`

Required header: `X-ProcurePilot-Service-Key` as above. Laravel calls this only
after successful extraction and sends no raw mailbox content.

Request:

```json
{
  "request_id":"33333333-3333-4333-8333-333333333333",
  "organization_id":1,
  "permissions":["policy.read"],
  "department":"Administration",
  "supplier":"Demo Office Interiors Ltd.",
  "currency":"BDT",
  "total":197000,
  "items":[
    {"description":"Meeting table, 12-seat capacity","quantity":1,"unit_price":95000},
    {"description":"Ergonomic meeting chair","quantity":12,"unit_price":8500}
  ]
}
```

Successful response (`200`, category and scores vary by artifact):

```json
{
  "request_id":"33333333-3333-4333-8333-333333333333",
  "status":"analysis_completed",
  "classification":{"category":"Facilities","confidence":0.19,"model_version":"phase07-synthetic-v1","needs_review":true},
  "policy_citations":[{"source_id":"POL-APPROVAL","policy_version":"1.0","effective_date":"2026-01-01","section_id":"POL-APPROVAL-2","section_title":"Approval thresholds","excerpt":"Requests from BDT 50,000 through BDT 300,000 require department-head approval.","score":0.46}],
  "policy_abstained":false
}
```

Validation response (`422`, abbreviated):

```json
{"detail":[{"loc":["body","currency"],"msg":"String should match pattern '^[A-Z]{3}$'"}]}
```

## Laravel internal procurement JSON API

All routes below require an authenticated Laravel session, a valid same-origin
CSRF token for state-changing requests, and tenant/role authorization. Values
must refer to records in the current organization; callers cannot select a
different tenant.

### `GET /internal/procurement/suppliers?query=Demo`

Request: `GET /internal/procurement/suppliers?query=Demo`

Successful response (`200`):

```json
[{"id":1,"name":"Demo Supplier Ltd.","is_active":true}]
```

### `GET /internal/procurement/budget`

Request:

```text
GET /internal/procurement/budget?category_id=1&department=Sales&fiscal_period=2026
```

Successful response (`200`):

```json
{"allocated_cents":50000000,"committed_cents":0,"available_cents":50000000}
```

### `GET /internal/procurement/duplicates`

Request:

```text
GET /internal/procurement/duplicates?department=Sales&total_cents=10000000&currency=BDT
```

Successful response (`200`):

```json
[]
```

### `GET /internal/procurement/price-variance`

Request:

```text
GET /internal/procurement/price-variance?description=Network%20switch&unit_cents=5000000
```

Successful response (`200`):

```json
{"average_unit_cents":null,"variance_percent":null,"sample_count":0}
```

### `POST /internal/procurement/requisitions`

Request:

```json
{
  "organization_id":1,
  "idempotency_key":"44444444-4444-4444-8444-444444444444",
  "department":"Sales",
  "supplier_id":1,
  "category_id":1,
  "currency":"BDT",
  "estimated_total":"100000.00",
  "items":[{"description":"Fictional network switch","quantity":"2.00","unit_amount":"50000.00","line_total":"100000.00","source_provenance":{"source":"synthetic"}}]
}
```

Successful response (`201`, abbreviated):

```json
{"id":1,"reference":"REQ-DEMO12345","status":"DRAFT","estimated_total":"100000.00","currency":"BDT"}
```

### `PUT /internal/procurement/requisitions/{requisition}`

Request example: `PUT /internal/procurement/requisitions/1` with the same
synthetic draft body as the create request, using the existing requisition’s
tenant and idempotency key.

Successful response (`200`, abbreviated):

```json
{"id":1,"status":"DRAFT","estimated_total":"100000.00","currency":"BDT"}
```

### `POST /internal/procurement/requisitions/{requisition}/submit`

Request:

```json
{"fiscal_period":"2026","quotation_references":["QT-DEMO-001","QT-DEMO-002"]}
```

Successful response (`200`, abbreviated):

```json
{"id":1,"status":"SUBMITTED","human_review_required":true}
```

### `GET /internal/procurement/requisitions/{requisition}/approval-status`

Request: `GET /internal/procurement/requisitions/1/approval-status`

Successful response (`200`):

```json
{"status":"SUBMITTED","approval_steps":[{"step_order":1,"required_role":"finance_approver","status":"PENDING"}]}
```

Common Laravel JSON errors include `403` for tenant/role denial, `404` for a
missing tenant-owned record or budget, `422` for validation, arithmetic,
quotation, or budget rules, and `503` when a database transaction cannot be
completed. AI output cannot bypass these checks.

## Laravel browser and form endpoints

The following routes are browser pages or form actions, not public service
APIs. `GET` examples have no request body and return rendered HTML (`200`) or a
redirect. `POST`, `PATCH`, `PUT`, and `DELETE` form actions require a Laravel
session and CSRF token; successful actions return a `302` redirect with a safe
status message.

### Public pages

| Endpoint | Request example | Successful response example |
| --- | --- | --- |
| `GET /` | `GET /` | `200` HTML public welcome page. |
| `GET /project-workflow` | `GET /project-workflow` | `200` interactive workflow HTML; `404` if the packaged document is missing. |

### Guest authentication pages and actions

| Endpoint | Request example | Successful response example |
| --- | --- | --- |
| `GET /register` | `GET /register` | `200` registration form. Production deployment may intentionally disable this route. |
| `POST /register` | `name=Demo User&email=demo@example.test&password=example-password&password_confirmation=example-password` | `302 /dashboard` after account creation. |
| `GET /login` | `GET /login` | `200` login form. |
| `POST /login` | `email=northwind-demo.requester@example.test&password=synthetic-password` | `302 /dashboard` for valid credentials. |
| `GET /forgot-password` | `GET /forgot-password` | `200` password-reset-request form. |
| `POST /forgot-password` | `email=demo@example.test` | `302` back with a status message; email delivery depends on configured mail transport. |
| `GET /reset-password/{token}` | `GET /reset-password/synthetic-token?email=demo@example.test` | `200` password-reset form. |
| `POST /reset-password` | `token=synthetic-token&email=demo@example.test&password=example-password&password_confirmation=example-password` | `302 /login` after a valid reset. |

### Authenticated procurement and Gmail pages/actions

| Endpoint | Request example | Successful response example |
| --- | --- | --- |
| `GET /dashboard` | `GET /dashboard` | `200` tenant-scoped workspace HTML. |
| `GET /procurement/inbox` | `GET /procurement/inbox` | `200` imported-message list HTML. |
| `GET /procurement/messages/{message}` | `GET /procurement/messages/1` | `200` authorized tenant review page. |
| `POST /procurement/messages/{message}/create-draft` | `confirmed=1` | `302 /procurement/requisitions/{id}`; creates one human-confirmed draft only. |
| `GET /procurement/requisitions` | `GET /procurement/requisitions` | `200` tenant-scoped requisition list. |
| `GET /procurement/requisitions/{requisition}` | `GET /procurement/requisitions/1` | `200` authorized requisition page. |
| `POST /procurement/requisitions/{requisition}/submit` | `fiscal_period=2026&quotation_references[]=QT-DEMO-001&quotation_references[]=QT-DEMO-002` | `302` to requisition page; creates a pending human approval step, never a PO. |
| `GET /procurement/approvals` | `GET /procurement/approvals` | `200` finance-approver/admin inbox; `403` otherwise. |
| `POST /procurement/approvals/{step}` | `decision=APPROVED&note=Fictional+demo+approval` | `302 /procurement/approvals`; records a human decision only. |
| `GET /settings/gmail` | `GET /settings/gmail` | `200` Gmail privacy/settings page. |
| `GET /gmail/connect` | `GET /gmail/connect` | `302` to Google OAuth authorization; no mailbox data is sent by the browser. |
| `GET /gmail/callback` | `GET /gmail/callback?state=synthetic-state&code=synthetic-code` | `302 /settings/gmail` after valid server-side OAuth completion. |
| `POST /gmail/disconnect` | CSRF-protected empty form post | `302 /settings/gmail`; encrypted connection record is disconnected. |
| `POST /gmail/sync-now` | CSRF-protected empty form post | `302 /settings/gmail`; queues label-scoped sync, throttled to six requests/minute. |
| `GET /profile` | `GET /profile` | `200` profile-edit form. |
| `PATCH /profile` | `name=Demo+User&email=demo@example.test` | `302 /profile` after validated profile update. |
| `DELETE /profile` | `password=example-password` | `302 /`; deletes the authenticated application account. |

### Authenticated account-security endpoints

| Endpoint | Request example | Successful response example |
| --- | --- | --- |
| `GET /verify-email` | `GET /verify-email` | `200` email-verification notice. |
| `GET /verify-email/{id}/{hash}` | Signed URL issued by Laravel | `302 /dashboard` after valid signature verification. |
| `POST /email/verification-notification` | CSRF-protected empty form post | `302` back after queuing notification; throttled. |
| `GET /confirm-password` | `GET /confirm-password` | `200` password-confirmation form. |
| `POST /confirm-password` | `password=example-password` | `302` to the intended protected page. |
| `PUT /password` | `current_password=example-password&password=new-example-password&password_confirmation=new-example-password` | `302` back after password update. |
| `POST /logout` | CSRF-protected empty form post | `302 /`; session invalidated. |

## Safety notes for assessors

- Every Gmail message is restricted by an application label rule; `gmail.readonly`
  can technically read more mailbox content than the label, so only an informed
  authorized owner may connect an account.
- OpenAI extraction occurs in Laravel before FastAPI and must be server-side.
- FastAPI classification and RAG are advisory; confidence, citations, budget,
  quotation, role, tenant, and approval checks remain Laravel responsibilities.
- No endpoint automatically approves a requisition or issues a purchase order.
