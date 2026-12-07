# Phase 11 hybrid workflow

## Purpose and security boundary

Phase 11 connects the PHP-owned extraction workflow to the limited ML/RAG
analysis boundary. It uses synthetic test data only. Laravel remains the owner
of Gmail, parsed evidence, OpenAI extraction, business data, and human
approval. FastAPI receives only sanitized extracted fields and returns an
advisory category and source-cited policy matches.

FastAPI does not receive raw email text, attachments, sender addresses, Gmail
OAuth tokens, OpenAI credentials, or database access. It cannot create,
approve, or update a requisition.

## Flow

```mermaid
flowchart LR
    A[PHP safe parsed evidence] --> B[PHP OpenAI extraction]
    B -->|READY_FOR_CHECKS| C[Laravel AnalyzeProcurementJob]
    B -->|Ignored, conflict, invalid, or uncertain| R[Laravel NEEDS_REVIEW or IGNORED]
    C --> D[Sanitized structured JSON]
    D -->|HTTPS + X-ProcurePilot-Service-Key| E[FastAPI analyze-procurement]
    E --> F[TF-IDF Logistic Regression]
    E --> G[MiniLM FAISS policy retrieval]
    F --> H[Advisory category and confidence]
    G --> I[Source-cited policy matches or abstention]
    H --> J[Laravel reconciliation]
    I --> J
    J --> K[DRAFT_OR_REVIEW]
    J --> L[RENDER_RETRYABLE then bounded retry]
    L --> M[NEEDS_REVIEW after final failure]
```

## Request lifecycle

```mermaid
sequenceDiagram
    participant PHP as Laravel queue job
    participant API as FastAPI ML/RAG
    PHP->>PHP: Confirm extraction is READY_FOR_CHECKS
    PHP->>PHP: Build minimum structured payload
    PHP->>API: POST /v1/analyze-procurement with service key
    par classifier
        API->>API: TF-IDF + Logistic Regression
    and policy RAG
        API->>API: MiniLM + FAISS, scoped permission
    end
    API-->>PHP: Category, model version, citations, review status
    PHP->>PHP: Store workflow state and immutable safe audit event
    Note over PHP: No automatic approval or purchase order
```

## Laravel workflow states

| State | Meaning | Next action |
| --- | --- | --- |
| `READY_FOR_CHECKS` | PHP extraction completed and passed its gate. | Queue analysis. |
| `ANALYSIS_QUEUED` | A Laravel queue worker is calling the analysis client. | Receive a safe response or failure. |
| `ANALYZED` | An analysis response was accepted. | Move immediately to review. |
| `DRAFT_OR_REVIEW` | Advisory AI result is available. | Laravel business checks and human review, never auto-approval. |
| `RENDER_RETRYABLE` | Timeout, connection failure, 429, or 5xx. | Queue retries a maximum of three attempts. |
| `NEEDS_REVIEW` | Extraction is not ready, payload is unsafe, the response is invalid, or retries are exhausted. | Human review. |

The database migration adds `ingestion_jobs.workflow_stage`. The queue job has
a 30-second timeout, three attempts, and 60/300-second backoff. Retried
analysis uses the durable ingestion idempotency UUID as its request ID. A
completed job is a no-op when replayed, so it does not add another audit event.

## Runtime configuration

Laravel defaults to `AI_ANALYSIS_DRIVER=fake`; this keeps development and tests
offline. A future approved UAT or production environment can set
`AI_ANALYSIS_DRIVER=http`, `AI_SERVICE_BASE_URL`, and `AI_SERVICE_API_KEY` as
server-only environment variables. The matching key belongs in the FastAPI
server environment. It must never be committed, logged, or exposed to browser
code.

## Negative cases covered in code

- Non-ready extraction does not call FastAPI and becomes `NEEDS_REVIEW`.
- A transient FastAPI failure becomes `RENDER_RETRYABLE`; final queue failure
  becomes `NEEDS_REVIEW`.
- An invalid FastAPI response becomes `NEEDS_REVIEW` without retrying.
- The FastAPI schema forbids raw Gmail-style fields.
- A replayed completed workflow does not create a second audit event.
- All returned AI outcomes remain advisory and human review remains required.

## Current verification limitation

FastAPI tests execute locally against the saved synthetic classifier and
fictional policy index. The focused Laravel workflow suite also executes with
synthetic HTTP responses; it does not contact Render. The wider Laravel suite
currently reports four failures in earlier Gmail sync and attachment-parser
tests, outside this Phase 11 change set. No UAT sync, Render request, Gmail
access, OpenAI call, deployment, or Git push is part of Phase 11 development
verification.
