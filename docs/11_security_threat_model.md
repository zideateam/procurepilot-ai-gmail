# Security and privacy threat model

## Boundaries

Laravel owns Gmail OAuth, parsing, OpenAI extraction, business records, and
approval. FastAPI receives only sanitized structured fields and returns advisory
ML/RAG results. It never receives OAuth tokens, raw email, attachments, OpenAI
keys, or MySQL access.

## Principal threats and controls

| Threat | Control | Verification |
| --- | --- | --- |
| Restricted Gmail scope/privacy | Explicit UI warning; application processes only stored label ID. | Gmail OAuth/sync tests. |
| Prompt injection | Email/policy content is evidence only; no content can invoke tools or approve. | Synthetic parser/extraction tests. |
| Unsafe attachments | MIME, size, signature, macro, encryption, and formula protections. | SafeEmailIngestionService tests. |
| Token/key leakage | Server environment only; `SafeStructuredLogger` drops secret/raw fields. | Unit test. |
| Cross tenant access | Organization-scoped queries and role checks. | Procurement/domain/UI tests. |
| CSRF/XSS | Laravel web CSRF middleware; Blade escaped output; approval forms use `@csrf`. | Framework middleware/manual review. |
| Duplicate/retry | Unique Gmail/idempotency keys plus bounded queue retries. | Sync/workflow tests. |
| Render outage | Retryable workflow state then human review. | ProcurementWorkflowTest. |

## Retention and response

Keep attachments/evidence in private Laravel storage only, redact logs, and
document retention/backup rules before production. Rotate/revoke OAuth and
service credentials after suspected exposure. No live Gmail data was used in
Phase 14.
