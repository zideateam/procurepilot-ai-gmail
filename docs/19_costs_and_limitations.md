# Costs, Limitations and Unresolved Prerequisites

## Cost categories to measure later

No prices, invoices or usage measurements are available in Phase 00. The project
must record actual usage and limits later rather than invent fixed costs.

| Category | What must be checked |
| --- | --- |
| cPanel/PHP hosting | PHP version, extensions, Composer/SSH availability, cron frequency, queue-worker support, MySQL capacity and outbound TLS. |
| Render | CPU/RAM needs for classifier and RAG, service uptime, secret handling and ephemeral-disk limitations for model/index updates. |
| Gmail/Google | OAuth consent configuration, test-user rules, restricted-scope verification/security-assessment implications and API quota. |
| OpenAI | Server-side extraction token usage, API limits, privacy/retention settings and cost based on actual measured requests. |
| Storage and backup | Encrypted private evidence storage, retention/deletion, database backups and bandwidth. |
| Operations | Monitoring, logs, incident recovery and maintenance time. |

## Key limitations

- A Gmail label limits what the application processes but does not necessarily
  limit what the requested restricted OAuth scope can technically read.
- Gmail public-use approval and security review are not assumed.
- PDFs are only supported when text extraction is practical; scanned-PDF OCR is
  outside the MVP.
- Legacy XLS is unavailable unless a compatible safe parser is proven in the
  target PHP/cPanel environment.
- LLM extraction and ML/RAG are advisory. They can be wrong, incomplete or
  affected by ambiguous inputs, so PHP validation and human approval remain
  mandatory.
- The classifier needs original labelled data and held-out evaluation before any
  quality claim. MiniLM is pretrained, not trained by this project.
- Policy RAG may abstain or retrieve incomplete context; cited evidence still
  needs reviewer judgement.
- cPanel restrictions may prevent a durable five-minute queue/worker design;
  feasibility must be tested before it is promised.
- Render's ephemeral filesystem cannot be assumed to preserve changed model or
  FAISS assets; versioned deployment artifacts are required.
- The system does not handle multi-account SaaS onboarding, automatic POs,
  automatic approval, Gmail sending/deleting, mailbox-wide scanning or OCR.

## Security boundaries and residual risks

| Boundary | Required control | Remaining risk/prerequisite |
| --- | --- | --- |
| Gmail to Laravel | OAuth state/PKCE as applicable, encrypted refresh tokens, label-ID filtering, idempotency, bounded retries. | Restricted scope and real consent/verification requirements must be reviewed. |
| Parsing | MIME/type checks, resource limits, safe libraries and no macro/formula/script execution. | Parser compatibility and malware scanning integration need later validation. |
| Laravel to OpenAI | Server-only key, minimized/redacted evidence, strict schema validation. | Actual retention/privacy configuration and paid API behavior must be confirmed before use. |
| Laravel to Render | Authenticated HTTPS and sanitized structured fields only. | Token rotation, rate limits and network resilience require implementation/testing. |
| Render ML/RAG | Scoped policy metadata and source citations. | Retrieval quality, authorization filtering and model artifacts require evaluation. |
| Laravel/MySQL | Tenant/role checks, arithmetic and immutable approval audit. | Database migrations, backups and access controls are not implemented yet. |

## Phase 00 unresolved prerequisites

1. Confirm cPanel's PHP version, required extensions (`curl`, `json`,
   `mbstring`, `openssl`, `zip`, fileinfo and database driver), Composer,
   cron/worker capability and PDF/Excel support.
2. Choose the exact approved OAuth redirect URI, consent configuration and
   Gmail testing/verification path before requesting access.
3. Define retention, deletion, encryption, backup and privacy notices.
4. Obtain or create lawful synthetic training data and policies, then measure
   held-out classifier and RAG quality.
5. Decide authenticated service-token rotation and tenancy rules for Laravel to
   Render.
6. Measure CPU, memory, storage, performance and real costs only after later
   implementation and approved testing.

## Current evidence status

Only Phase 00 documentation has been produced. No Gmail authorization, mailbox
read, API request, model training, evaluation, deployment, load test or live
server change has taken place.
