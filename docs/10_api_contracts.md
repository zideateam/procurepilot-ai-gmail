# Phase 10 Laravel procurement business API contracts

> The complete current API reference, including FastAPI, Laravel browser/form,
> and Laravel JSON endpoints with examples, is
> [`22_api_reference.md`](22_api_reference.md). This Phase 10 document remains
> the original business-tools design record.

These authenticated same-origin Laravel routes use the Laravel session and CSRF
protection. They never call Render from the browser. Every tool checks the
authenticated user's organization and role; request data cannot select another
tenant.

| Method and path | Purpose |
| --- | --- |
| `GET /internal/procurement/suppliers?query=Acme` | Active supplier lookup |
| `GET /internal/procurement/budget?...` | Available-budget lookup |
| `GET /internal/procurement/duplicates?...` | Possible duplicate lookup |
| `GET /internal/procurement/price-variance?...` | Historical item-price variance |
| `POST /internal/procurement/requisitions` | Replay-safe draft creation |
| `POST /internal/procurement/requisitions/{id}/submit` | Deterministic budget and quotation validation |
| `GET /internal/procurement/requisitions/{id}/approval-status` | Read-only approval state |

## Draft example

```json
{"organization_id":1,"idempotency_key":"00000000-0000-0000-0000-000000000201","department":"Sales","category_id":1,"currency":"BDT","estimated_total":"100000.00","items":[{"description":"Network switch","quantity":"2.00","unit_amount":"50000.00","line_total":"100000.00","source_provenance":{"source":"synthetic"}}]}
```

Laravel calculates every line and requisition total itself. The client, LLM,
classifier, and RAG service cannot override those totals. A repeated
idempotency key returns the existing tenant-owned draft rather than creating a
second record.

| HTTP | Error code | Meaning |
| --- | --- | --- |
| 403 | Authorization exception | Wrong role or tenant. |
| 404 | `budget_not_found` | No matching tenant budget exists. |
| 422 | `deterministic_total_mismatch` | Supplied total differs from calculated lines. |
| 422 | `insufficient_quotations` | Versioned policy minimum was not met. |
| 422 | `insufficient_budget` | Budget is lower than the deterministic total; status becomes `BLOCKED`. |
| 503 | `business_tools_unavailable` | Database transaction could not complete. |

Submitting creates a pending finance approval step and an immutable audit event.
It never approves a requisition or issues a purchase order. The local quotation
rule is versioned as `POL-QUOTES:1.0`: two quotations from BDT 50,000 through
BDT 300,000, and three above BDT 300,000.
