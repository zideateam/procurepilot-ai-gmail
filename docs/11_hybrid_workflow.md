# Phase 11 hybrid workflow (local mock boundary)

```mermaid
flowchart LR
  A[PHP safe parsed evidence] --> B[PHP OpenAI extraction]
  B -->|READY_FOR_CHECKS only| C[Sanitized structured fields]
  C --> D[One authenticated Render analyze request]
  D --> E[Laravel draft or human review]
```

The Laravel service calls analysis only after a `READY_FOR_CHECKS` extraction. It creates an internal request ID and sends only organization, department, supplier, currency, total, and item descriptions/quantities/prices. It never sends raw Gmail text, attachments, sender addresses, OAuth tokens, or OpenAI credentials.

The current binding is a synthetic `FakeAiAnalysisClient`, used only for local workflow development. No HTTP call, Gmail read, OpenAI request, business write by FastAPI, or approval occurs. A real authenticated HTTP client and FastAPI combined endpoint are required before non-mock integration can be claimed.

Render failure becomes `RENDER_RETRYABLE`; non-ready extraction becomes `NEEDS_REVIEW`; mock success becomes `DRAFT_OR_REVIEW` and creates a Laravel audit event. No path approves a requisition.
