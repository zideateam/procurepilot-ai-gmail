# ProcurePilot AI 3.0

An academic, PHP-first procurement-assistance project. Laravel/PHP will own
Gmail intake, OpenAI extraction, MySQL business validation and human approval.
The Python FastAPI service will be limited to the original category classifier
and policy RAG. The project is implemented one reviewed phase at a time. Gmail
and OpenAI are never connected merely by running this repository.

## Problem statement

Procurement requests commonly arrive as unstructured email and attachments.
Teams must manually identify the request, copy supplier and line-item details,
apply quotation and approval rules, and preserve evidence for review. That
creates delay, duplicate work, inconsistent records, and a risk that an
untrusted email instruction is mistaken for an authorized business action.

ProcurePilot turns only explicitly labelled Gmail messages into a **review-only**
procurement workspace. Laravel owns Gmail OAuth, safe parsing, OpenAI
extraction, MySQL records, deterministic checks, and human approval. FastAPI
only classifies sanitized structured fields and retrieves cited fictional policy
passages. The system never automatically approves a requisition or issues a
purchase order.

## Requirements

- PHP 8.2 or newer, with `curl`, `fileinfo`, `mbstring`, `openssl`, `zip` and a
  database driver enabled. The target cPanel host must be checked before later
  work begins.
- Composer 2.
- Node.js 20 or newer and npm for Laravel's Blade/Vite assets.
- Python 3.12 and pip.

Laravel 12 is used because its supported PHP baseline is 8.2+. Laravel 11 was
not used because the current Composer advisory policy blocked its available
releases. The exact PHP dependency set is in `php-app/composer.lock`; Python's
direct dependencies are pinned in `ai-service/requirements.txt`.

For Phase 05 document parsing, PHP also needs `dom`, `SimpleXML`, `xml`,
`xmlreader`, `xmlwriter`, `gd`, and `zip`. The local XAMPP PHP 8.3.37 command
line environment has been checked with these extensions enabled; the future
cPanel environment still needs its own verification.

## Development quick start

These commands are for a local development machine only. They do not connect to
Gmail, call OpenAI, or deploy anything.

```bash
# Laravel
cd php-app
cp .env.example .env
composer install
npm install
npm run build
php artisan key:generate

# Configure a local database in .env before continuing.
php artisan migrate
php artisan db:seed --class='Database\Seeders\ProcurePilotDemoSeeder'

# Terminal 1: Laravel web application
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2: Laravel background jobs, including ML/RAG analysis jobs
php artisan queue:work database --queue=default,analysis --tries=3 --timeout=45 --sleep=1

# Laravel tests, when dependencies and local PHP permissions permit
php artisan test

# FastAPI (from the repository root)
cd ai-service
python -m venv .venv
.venv/Scripts/python.exe -m pip install -r requirements.txt
.venv/Scripts/python.exe -m pytest
.venv/Scripts/python.exe -m ruff check .
.venv/Scripts/python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8001
```

With the FastAPI server running, open `http://127.0.0.1:8001/health` or
`http://127.0.0.1:8001/ready`. When the packaged classifier and policy index
are present, `/ready` returns `status: ready`; otherwise it safely returns 503.

Open `http://127.0.0.1:8000/` for the public Laravel page. The development
server uses its own `.env`; do not copy UAT or live credentials into Git.

## API documentation

The complete, submission-ready endpoint list with synthetic request and
response examples is in [`docs/22_api_reference.md`](docs/22_api_reference.md).
It documents FastAPI ML/RAG endpoints, Laravel internal JSON endpoints, and
Laravel browser/form endpoints separately. It also explains authentication,
CSRF, tenant boundaries, and fields that must never leave Laravel.

## Current foundations

- Laravel has a Blade authentication scaffold from Laravel Breeze.
- FastAPI provides `GET /health` and `GET /ready` with pytest coverage.
- `.env.example` files contain placeholders only; secrets and generated
  dependencies are ignored by Git.
- Laravel has tenant-scoped procurement records for Gmail processing,
  requisitions, approvals, budgets, and append-only application audit events.
- Synthetic Northwind and Contoso tenants provide local-only requester,
  approver, category, and budget test data.
- Gmail OAuth settings use restricted `gmail.readonly` only when a mailbox owner
  separately authorizes a future connection. Tokens are encrypted server-side.
- OAuth state, refresh failure, reconnect, revocation, privacy warning, tenant
  isolation, idempotency, and approval controls are covered by mocked tests.
- Phase 04 adds Laravel-only, label-specific Gmail synchronization. It resolves
  the `ProcurePilot/Incoming` label ID, uses that exact ID for Gmail list
  requests, paginates within a bounded per-run cap, and stores idempotent
  message and ingestion-job records.
- Manual **Sync Now** and the scheduled five-minute command both queue the
  same lease-protected job. The first historical run is a 30-day dry-run
  preview until a human explicitly confirms it.

## Development record: Phase 00 to Phase 05

This table is the simple history of the project so far. **Implemented** means
the source code or document exists. It does not mean that a real Gmail account,
paid API, production server, trained model, or deployment has been used.

| Phase | Beginner-friendly summary | Current evidence and status |
| --- | --- | --- |
| Phase 00 — Planning | Defined the problem, functional requirements, PHP-first architecture, demo plan, costs, limitations, and security boundaries. | Documentation completed in [`docs/`](docs/). This was planning only; no application feature was claimed at that point. |
| Phase 01 — Foundation | Created the Laravel application, the FastAPI health/readiness service, local configuration examples, and basic test setup. | Laravel/FastAPI foundation implemented. FastAPI health/readiness uses local tests only. |
| Phase 02 — Data foundation | Added tenant-aware organizations, roles, Gmail connection records, message/attachment metadata, budgets, requisitions, approvals, and audit records. | Database models, migration, seed data, schema document, and synthetic domain tests were added. |
| Phase 03 — Gmail OAuth safety | Added a Gmail settings page and OAuth flow design with encrypted refresh-token storage, reconnect and disconnect paths, privacy warning, and mocked OAuth tests. | Mocked only. No Google consent screen, token, mailbox, or real OAuth callback has been used. |
| Phase 04 — Label-only sync | Added the five-minute Laravel command, manual **Sync Now**, exact `ProcurePilot/Incoming` label filtering, pagination, first-sync preview, idempotency, and database lease protection. | PHP syntax, Composer validation, command, route, migration, and UAT scheduler checks passed. Mock-test source exists. No real Gmail synchronization was run. |
| Phase 05 — Safe evidence parser | Added PHP-only MIME/body parsing and safe PDF, XLSX/XLS, TXT, and DOCX extraction into a normalized EvidenceBundle with source references. | Development implementation is present locally. Direct synthetic probes passed for MIME/TXT/XLSX/DOCX/PDF. The Laravel PHPUnit runner and formatter remain blocked by the known local Windows PHP bootstrap/write-readability issue. |

### What is deliberately not started yet

Later phases remain out of scope until separately requested and reviewed:

- OpenAI procurement-intent and structured extraction calls.
- Render FastAPI classifier and policy-RAG implementation.
- Original ML training, held-out evaluation, model metrics, and policy index.
- Business-rule automation after extraction, approval screens, load testing,
  CI/CD, production deployment, and live monitoring.
- Any real Gmail mailbox read, OAuth authorization, paid API request, or
  production server change.

## Phase 05 parser safety

Phase 05 handles nested MIME messages, plain-text/HTML alternatives, and safe
attachments. It produces an `EvidenceBundle` with Gmail ID, MIME part,
filename, hash, PDF page, Excel sheet, and Excel cell references.

- Supported: text-based PDF, XLSX, compatible legacy XLS, TXT, and DOCX.
- Rejected: empty attachments, file-signature mismatches, macro-enabled Office
  files, encrypted PDFs, malformed containers, ZIP-bomb-like files, and
  scanned/no-text PDFs.
- Safety limits: email/attachment sizes, MIME parts, PDF pages, ZIP entries,
  uncompressed size, compression ratio, spreadsheet sheets, rows, and columns.
- Formulas, macros, scripts, links, and prompt-like text are never executed.
  Prompt-injection wording remains untrusted evidence only.

See [`docs/07_safe_parser_capabilities.md`](docs/07_safe_parser_capabilities.md)
for library versions, exact limits, exclusions, and target-cPanel checks.

## Gmail privacy boundary

The `ProcurePilot/Incoming` Gmail label is an application-level filter. It does
not reduce the technical access granted by Google's restricted
`gmail.readonly` scope. The settings page shows this warning before connection.
No Gmail message body, attachment, OAuth credential, or OpenAI key is sent to
FastAPI. Real OAuth, mailbox access, and Gmail sync require separate owner
approval.

## Gmail sync operations (Phase 04)

This phase adds the following safe Laravel commands. They must first be run
against a synthetic/test connection, not a personal mailbox, unless the mailbox
owner has separately approved real access.

```bash
cd php-app
php artisan gmail:sync-procurement --dry-run
php artisan gmail:sync-procurement --confirm-historical
php artisan schedule:list
```

The production cPanel scheduler should invoke Laravel every minute; Laravel
will run the Gmail command every five minutes without overlapping:

```text
* * * * * /path/to/php /path/to/procurepilot/php-app/artisan schedule:run >> /dev/null 2>&1
```

The application label is a safety rule, not an OAuth scope boundary. Google's
restricted `gmail.readonly` permission can technically access more than the
label, so users must understand this privacy limitation before connecting.
Gmail 429/5xx responses are recorded without raw mailbox details, and expired
or revoked credentials are placed in `NEEDS_RECONNECT` state.

The Phase 04 code has PHP syntax and Composer validation results. Its PHPUnit
and Pint runs are currently blocked by the known local Windows PHP
bootstrap/write-readability problem; no real Gmail synchronization has been
claimed. See [`docs/05_gmail_sync_design.md`](docs/05_gmail_sync_design.md) for
the full design and troubleshooting notes.

## Local UAT

The development source is `C:\Users\SUER\Documents\Procure_Pilot_AI`. An
approved, separate XAMPP UAT copy may run from
`C:\xampp\htdocs\Procure_Pilot_AI_UAT` with its own local MariaDB database and
`.env` file. Do not copy UAT credentials back to development or Git. See
[`docs/04_gmail_oauth_and_privacy.md`](docs/04_gmail_oauth_and_privacy.md) and
[`docs/06_data_dictionary_and_schema.md`](docs/06_data_dictionary_and_schema.md)
for the current security and data design.
UAT synchronization copies approved development source while preserving the
UAT `.env`, database, and runtime storage. It is not a production deployment.

See [AGENTS.md](AGENTS.md) for the locked security and architecture rules and
[`docs/`](docs/) for the Phase 00 requirements and architecture.

## Phase 06: LLM-first intent and structured extraction

Phase 06 adds a Laravel-only boundary for OpenAI procurement intent and
structured extraction. It receives a bounded, normalized EvidenceBundle from
the safe parser and classifies it first as `PROCUREMENT_REQUEST`,
`NON_PROCUREMENT`, or `NEEDS_REVIEW`.

- `NON_PROCUREMENT` is stored as ignored and cannot become a requisition.
- Ambiguous, missing, invalid, conflicting, or arithmetic-mismatched results
  require human review.
- PHP checks source references and recalculates quantity × unit price totals.
- The work runs in a durable Laravel queue job with a 45-second timeout, a
  maximum of three attempts, and bounded retry backoff.
- Only temporary network, 429, and 5xx failures are retryable. Permanent API
  rejection, missing configuration, and invalid JSON become reviewable states.

The OpenAI key is server-side only in `OPENAI_API_KEY`. Laravel sends only
bounded normalized evidence text and source references needed for review; it
does not send Gmail OAuth tokens, API keys, sender address, mailbox history, or
attachment binaries. Render/FastAPI has no OpenAI extraction code or access.
Email and attachment content, including prompt-like instructions, remains
untrusted data and cannot call tools, approve spending, or alter PHP rules.

Phase 06 includes an offline fake adapter for synthetic tests and a live Laravel
HTTP adapter with a pinned configurable model. The fake-only runtime checks for
payload validation, invalid JSON, and a missing API key passed. No real OpenAI
API key, paid request, Gmail message, UAT synchronization, or deployment was
used. The local Laravel PHPUnit and Pint checks remain blocked by the known
Windows PHP bootstrap/write-readability issue.

See [`docs/08_openai_extraction_boundary.md`](docs/08_openai_extraction_boundary.md)
for the complete minimal-data, queue, schema-validation, and privacy guidance.

## Phase 07: Original procurement-category classifier

Phase 07 adds an original, local CPU-compatible category classifier using:

```text
Pipeline(TfidfVectorizer(ngram_range=(1, 2)), LogisticRegression)
```

It classifies sanitized procurement descriptions into six categories: IT
Equipment, Office Supplies, Maintenance, Facilities, Travel, and Services.
The data split is group-aware, so a `split_group` cannot appear in both the
training and held-out evaluation sets.

The current committed dataset contains 48 **synthetic demonstration** records
only. The following are real outputs from the local training run, but they are
not real-world procurement accuracy and must not be used as a business-quality
claim:

| Measurement | Result |
| --- | ---: |
| Held-out accuracy | 0.5833 |
| Macro precision | 0.5000 |
| Macro recall | 0.5833 |
| Macro F1 | 0.5333 |
| Grouped training cross-validation macro F1 | 0.5556 |

The saved model is
[`ai-service/artifacts/procurement_category_model.joblib`](ai-service/artifacts/procurement_category_model.joblib).
Its current SHA-256 is
`52185dacf43230e713cb3248500857592134ac1888a1003137de2ced57bae24a`.
The artifact manifest, label mapping, dataset fingerprint, evaluation report,
and confusion matrix are saved beside it.

```powershell
cd ai-service
.\.venv\Scripts\python.exe -m ml.train --data data\procurement_categories_synthetic.csv --artifacts artifacts
.\.venv\Scripts\python.exe -m ml.evaluate --artifacts artifacts
.\.venv\Scripts\python.exe -m ml.infer --model artifacts\procurement_category_model.joblib --text "purchase network switches for the office"
```

Notable limitations: Facilities scored 0.0 F1 on the tiny held-out synthetic
set, and IT Equipment/Office Supplies were sometimes confused. The classifier
is advisory only; it cannot access Gmail, call OpenAI, write business records,
approve a requisition, or replace PHP checks and human approval.

See [`docs/08_classifier_evaluation.md`](docs/08_classifier_evaluation.md) and
[`ai-service/ml/DATASET_SCHEMA.md`](ai-service/ml/DATASET_SCHEMA.md) for the
full actual evaluation, grouping controls, reproduction steps, and future
anonymized-data guidance.

## Phase 08: Protected classifier API

Phase 08 makes the saved Phase 07 classifier available through a local FastAPI
API. The service loads the existing joblib artifact once when it starts and
checks its SHA-256 value against `manifest.json` before it can serve requests.
It does not retrain the model for each request.

- `POST /v1/classify` requires the server-side
  `X-ProcurePilot-Service-Key` header and accepts only one sanitized text field
  of 1 to 4,000 characters.
- The response contains an internal request ID, category, model version,
  probability scores, confidence, a limitation notice, and `needs_review`.
- Empty content is rejected. Text with no known model vocabulary safely
  abstains. Low-confidence predictions remain marked for human review.
- The FastAPI service does not access Gmail, OAuth credentials, OpenAI,
  Laravel/MySQL records, approval decisions, or scheduled jobs.
- `POST /v1/analyze-procurement` is implemented as a strictly typed,
  structured-fields-only Laravel-to-FastAPI boundary. It rejects raw
  email/OAuth-style fields and returns classification plus source-cited policy
  guidance. It remains advisory and requires human review.

One actual local FastAPI test used the saved artifact with the synthetic text
`purchase network switches and cables for the office`. It returned
`IT Equipment` with confidence `0.22052521724826735` and
`needs_review: true`. This is a reproducible demonstration only, not a claim
of real-world model quality.

```powershell
cd ai-service
.\.venv\Scripts\python.exe -m pytest -q
.\.venv\Scripts\python.exe -m ruff check .
.\.venv\Scripts\python.exe -m compileall -q app
```

The Phase 08 local result was **9 tests passed** and Ruff reported **All checks
passed**. Dependency deprecation warnings from Starlette/joblib/NumPy were
reported but did not fail the checks. No UAT sync, deployment, GitHub push,
Gmail access, OAuth authorization, or paid OpenAI call was performed.

See [`docs/09_classifier_api_boundary.md`](docs/09_classifier_api_boundary.md)
for the API boundary, authentication requirement, and security details.

## Phase 09: Fictional policy RAG

Phase 09 adds local, source-cited policy retrieval to the FastAPI service. It
uses the pretrained `paraphrase-multilingual-MiniLM-L12-v2` encoder and a FAISS
similarity index. MiniLM is a pretrained model supplied by its publisher; it
was not trained or fine-tuned by this project.

The policy library contains seven **fictional demonstration policies** only:
purchase approvals, quotation counts, budget control, requisitions, emergency
procurement, IT purchases, and conflicts of interest. Every policy includes a
source ID, version, effective date, tenant scope, and required permission.

- `POST /v1/policy-search` requires the service key and accepts only a bounded
  question, organization ID, permissions, and request ID from Laravel.
- Results contain exact policy source/section IDs, version, effective date,
  excerpt, and similarity score. The API abstains when no authorized match is
  found.
- The API checks tenant and permission scope before returning a citation. It
  cannot read Gmail, access OAuth or OpenAI credentials, write Laravel/MySQL
  records, run a scheduler, or approve a purchase.
- Policy content is untrusted data. A deliberately malicious text sample is
  retrieved as text only and cannot change workflow or authorize an action.

The locally built index contains 15 chunks from the seven fictional policies.
Its evaluation used 20 reviewed fictional questions and produced these actual
results:

| Measurement | Result |
| --- | ---: |
| Recall@3 | 1.0000 |
| MRR@3 | 0.9750 |
| Citation correctness@3 | 1.0000 |

These values apply only to this small, aligned fictional policy corpus. They
are not a claim of performance for real organizational policies.

```powershell
cd ai-service
.\.venv\Scripts\python.exe -m rag.build_policy_index --policies data\policies --artifacts policy_artifacts
.\.venv\Scripts\python.exe -m rag.evaluate_policy_retrieval --artifacts policy_artifacts --questions data\policy_questions.json --output policy_artifacts\evaluation.json
.\.venv\Scripts\python.exe -m pytest -q
```

Phase 09 finished with **14 tests passed** and Ruff reporting **All checks
passed**. No UAT synchronization, deployment, GitHub push, Gmail access, OAuth
authorization, OpenAI call, business-record write, or approval action occurred.

See [`docs/09_rag_evaluation.md`](docs/09_rag_evaluation.md) for the complete
RAG design, exact evaluation, commands, and limitations.

## Phase 10: Secure Laravel procurement business tools

Phase 10 adds Laravel-owned procurement business tools. These are the only
components that calculate totals, check budgets, create requisition drafts,
record audit events, and create human approval steps. The FastAPI classifier
and RAG service cannot write Laravel/MySQL data or approve anything.

- Tenant-scoped services provide supplier lookup, available budget, possible
  duplicate requisitions, historical price variance, draft creation/update,
  submission, and read-only approval status.
- Draft creation uses a unique idempotency key. Repeating the same key returns
  the same draft instead of creating a duplicate requisition.
- Laravel calculates every quantity × unit amount line total and validates the
  overall total. Supplied browser, LLM, classifier, or RAG totals cannot replace
  the deterministic calculation.
- Supplier and category references must belong to the authenticated user's
  organization. Wrong tenant and wrong role access is denied.
- Submission checks the locally versioned quotation rule and available budget.
  Insufficient budget changes the requisition to `BLOCKED`; a successful
  submission creates only a `PENDING` finance approval step.
- No endpoint automatically approves a requisition or issues a purchase order.

Eight protected internal Laravel routes were registered for these business
tools. The complete route contracts, JSON examples, and error codes are in
[`docs/10_api_contracts.md`](docs/10_api_contracts.md).

```powershell
cd php-app
C:\xampp\php\php.exe artisan route:list --path=internal/procurement
C:\xampp\php\php.exe artisan test --filter=ProcurementBusinessServiceTest
C:\xampp\php\php.exe .\vendor\bin\pint --test
```

All changed Phase 10 PHP files passed syntax checks, and the route check found
eight protected routes. The local PHPUnit runner remains blocked because it
cannot open `vendor/autoload.php`; Pint is blocked because this PHP process did
not load a `php.ini` with `mbstring` enabled. No UAT sync, deployment, GitHub
push, Gmail access, OpenAI call, or real database migration was performed.

## Phase 11: Hybrid Laravel-to-ML/RAG workflow

Phase 11 adds the PHP-owned handoff after extraction. Only an extraction with
`READY_FOR_CHECKS` can queue a Laravel `AnalyzeProcurementJob`. The job sends
only a UUID request ID, organization ID, policy permission, department,
supplier, currency, total, and structured line items to the authenticated
FastAPI `/v1/analyze-procurement` endpoint.

FastAPI runs the saved classifier and policy retrieval concurrently and returns
an advisory category plus source-cited policy matches. It still cannot access
Gmail, OpenAI, OAuth tokens, raw email, attachments, Laravel/MySQL, queues,
approvals, or purchase orders. Laravel records durable workflow states, applies
bounded queue retry for temporary analysis failures, and always leaves the
result in human review.

The Laravel default is an offline fake analysis client. A later approved UAT
environment can opt into the HTTP client with server-only
`AI_SERVICE_BASE_URL` and `AI_SERVICE_API_KEY` settings. No secret belongs in
Git or browser code.

### Development setup and actual verification

Composer was initially unavailable in PowerShell. The official Composer Windows
installer was installed, but its default launcher selected a separate PHP
runtime without the `fileinfo` and `gd` extensions required by this project.
Dependencies were restored successfully by running Composer with
`C:\xampp\php\php.exe` and `C:\xampp\php\php.ini`. A user-only helper at
`C:\Users\SUER\AppData\Local\ProcurePilot\bin\composer.bat` was also created
to run Composer with the XAMPP PHP runtime.

The local FastAPI suite passed **16 tests** and Ruff passed. The focused Laravel
workflow suite passed **6 tests / 20 assertions**; PHP syntax and targeted Pint
checks also pass. A local PowerShell smoke test called the real FastAPI endpoint
with a synthetic network-switch request and received `analysis_completed`,
`IT Equipment`, and three policy citations.

The wider Laravel suite currently reports four failures in Gmail sync and
attachment parsing tests, outside this Phase 11 change set. A final temporary
Laravel-to-local-FastAPI live smoke attempt did not complete because the Python
service had not yet finished starting when Laravel called it; it must be retried
with a readiness wait before it can be claimed as passed. No UAT
synchronization, Render request, Gmail access, OAuth authorization, paid OpenAI
call, deployment, or Git push was performed. See
[`docs/11_hybrid_workflow.md`](docs/11_hybrid_workflow.md).

## Phase 12: Laravel monitoring and human-review UI

Phase 12 adds Laravel Blade pages that read only the local Laravel database:
the monitoring dashboard, imported-message inbox, per-message processing and
safe-evidence view, requisition review page, Gmail settings, and a finance-only
approval inbox. The browser does not call Render, Gmail, or OpenAI directly.

The settings page explains the label-only application restriction and the
privacy limitation of Google's restricted `gmail.readonly` scope. Sync Now is
CSRF-protected and rate-limited. Tenant checks deny cross-organization records;
only `finance_approver` and `administrator` roles can record a final human
approval or rejection. Every decision is stored as a Laravel audit event, and
no page can issue a purchase order.

For safe local demonstration, a separate synthetic finance account was created
in the ignored local SQLite database:

```text
Email: local-finance-approver@example.test
Password: synthetic-password
Role: finance_approver
```

The local SQLite file was created and migrated after Laravel reported it was
missing. New local registrations now create an organization automatically; the
one previously registered local user was assigned to a local development
organization. The approval inbox Blade template was repaired and Laravel
successfully compiled the views with `artisan view:cache`.

Run the local application with XAMPP PHP:

```powershell
cd C:\Users\SUER\Documents\Procure_Pilot_AI\php-app
C:\xampp\php\php.exe -c C:\xampp\php\php.ini artisan serve
```

Then visit `/dashboard`, `/procurement/inbox`, `/settings/gmail`, and
`/procurement/approvals`. Do not connect Gmail without separate explicit
approval. The complete Phase 12 gate is still open: editable draft and conflict
resolution forms, dedicated category/policy/business-check presentation, and
executed feature tests remain required. No UAT sync, deployment, Git action,
Gmail connection, paid OpenAI call, or Render request was performed for Phase
12.

## Phase 13: Docker Compose local demonstration

Phase 13 adds a reproducible local Docker Compose design with Laravel web,
Laravel scheduler, Laravel queue worker, MySQL, Redis, and the ML/RAG-only
FastAPI service. The Python image preloads the pinned MiniLM snapshot during
its build, so the non-root runtime does not download a model on startup.

The Compose demo is intentionally offline: Laravel uses `OPENAI_FAKE=true` and
`AI_ANALYSIS_DRIVER=fake`; no Gmail OAuth, personal mailbox, OpenAI key, or
Render credential is included. Laravel can address FastAPI internally as
`http://ai-service:8001`, but browser pages continue to talk only to Laravel.
The MySQL database uses a named local Docker volume.

The Compose configuration, PHP syntax, Laravel Pint, Python compilation, Ruff,
and Git whitespace checks passed. Docker Desktop was installed but its Linux
engine was not running, so `docker compose build`, container startup, health
checks, worker/scheduler processing, and containerized tests were not run or
claimed as passed.

When Docker Desktop is running, use:

```powershell
cd C:\Users\SUER\Documents\Procure_Pilot_AI
docker compose build
docker compose up -d
docker compose exec laravel-web php artisan migrate --force
docker compose exec laravel-web php artisan db:seed --class=SyntheticDemoSeeder --force
docker compose ps
```

Then open `http://localhost:8000` for Laravel and
`http://localhost:8001/ready` for FastAPI readiness. See
[`docs/15_docker_local_setup.md`](docs/15_docker_local_setup.md) for complete
commands, synthetic-only testing, logs, troubleshooting, and safe shutdown.
Do not use `docker compose down -v` unless you intentionally want to delete the
local Compose MySQL volume. No UAT sync, Git action, Gmail access, OpenAI call,
Render deployment, or live-server action was performed for Phase 13.

## Phase 14: Security, privacy, logging, and synthetic testing

Phase 14 adds a Laravel `SafeStructuredLogger` boundary for workflow events.
It removes OAuth tokens, service/OpenAI keys, raw email body, attachment bytes,
and sender address fields before logging. Gmail message IDs are represented only
as SHA-256 hashes. This is separate from immutable business approval audit
events and does not grant any model approval authority.

The threat model is documented in
[`docs/11_security_threat_model.md`](docs/11_security_threat_model.md), and the
synthetic-only verification matrix is in
[`docs/13_test_plan.md`](docs/13_test_plan.md). They cover restricted Gmail
scope/privacy, prompt injection, malicious files, OAuth and secret protection,
tenant/role boundaries, CSRF/XSS, retries, and outages.

Actual focused verification passed:

```text
PASS Tests\Unit\SafeStructuredLoggerTest
✓ it hashes message ids and removes secret or raw content

Tests: 1 passed (1 assertion)
```

The local Python ML/RAG suite also passed **16 tests** and Ruff passed; package
deprecation warnings did not fail the suite. Full Laravel synthetic integration
coverage and actual sanitized JSON log-file evidence remain incomplete, so the
full Phase 14 acceptance gate is not yet claimed. No Gmail connection, OpenAI
call, Render call, UAT sync, deployment, Git action, or live-server change was
performed for Phase 14.

## Phase 15: Safe local JMeter smoke test

Phase 15 adds a synthetic-only JMeter plan at
`tests/load/procurepilot_gmail.jmx`. It targets local Laravel pages only and
does not contain a Gmail, OpenAI, Render, UAT, or production endpoint. The
Sync Now sampler is disabled by default to prevent accidental mailbox testing.

A local CLI smoke run completed on 2026-12-07 with two samples and no errors:

```text
Throughput: 1.2 requests/second
Average: 749 ms
Minimum: 619 ms
Maximum: 880 ms
Errors: 0 (0.00%)
```

This is a basic local connectivity check, not a completed performance study.
The planned 1/10/25/50-user stages, p50/p95/p99 latency, CPU, RAM, disk, GPU,
and warmup measurements are still **NOT MEASURED**. See
[`docs/12_cpu_gpu_ram_requirements.md`](docs/12_cpu_gpu_ram_requirements.md)
and [`docs/14_jmeter_load_report.md`](docs/14_jmeter_load_report.md) for the
safe plan, exact command, and recorded limits. No Gmail, OpenAI, Render, UAT,
production, Git, or deployment action was part of this load test.

## Phase 16: GitHub CI, model packaging, and credential safety

Phase 16 adds [GitHub Actions CI](.github/workflows/ci.yml) for Python Ruff,
synthetic FastAPI tests, Laravel Pint/PHPUnit, Docker Compose configuration,
Docker build smoke tests, and a tracked-secret pattern check. The workflow uses
only fake Gmail/OpenAI/Render configuration values and an in-memory SQLite
database; it does not authorize Gmail, call a paid OpenAI model, or use a
personal mailbox.

The synthetic classifier and FAISS policy index are recorded in
[`ai-service/artifacts/package_manifest.json`](ai-service/artifacts/package_manifest.json).
Their SHA-256 hashes, model/index versions, and pinned MiniLM revision are
checked offline before Python tests. Run this locally from `ai-service`:

```powershell
.\.venv\Scripts\python.exe -m scripts.verify_model_package
```

Actual local Phase 16 verification completed successfully:

```text
Python Ruff: passed
Model package: MODEL_PACKAGE_VERIFIED 4 assets
FastAPI pytest: 18 passed
Laravel Pint: passed
Laravel PHPUnit: 72 passed (225 assertions)
Docker Compose configuration: passed
CI YAML and secret-pattern checks: passed
```

Local Docker image build smoke tests were **not run** because Docker Desktop's
Linux engine was stopped. A later observed GitHub Actions run was not green: its
Python job reported `model_package_asset_hash_mismatch`. See
[`docs/20_github_ci_and_model_packaging.md`](docs/20_github_ci_and_model_packaging.md)
for clean-clone commands, CI troubleshooting, model-package limits, and safe
branch/commit/PR/tag commands. No UAT sync, Git push, deployment, Gmail access,
or paid API call was performed for Phase 16.

## Phase 17: Render/cPanel deployment and recovery planning

Phase 17 adds deployment and operations runbooks without making any live
change. [The deployment plan](docs/16_render_cpanel_deployment.md) defines the
approved PHP-first boundary: Laravel on cPanel owns Gmail OAuth, label-scoped
sync, private parsing, OpenAI extraction, MySQL records, queues and human
approval. Render FastAPI receives only sanitized structured fields over
authenticated HTTPS and runs the packaged classifier and policy RAG; it never
reads Gmail, stores OAuth tokens, calls OpenAI, writes business records or
schedules work.

The plan lists cPanel prerequisites (PHP 8.2+, required extensions, Composer,
SSH/cron/worker limits, MySQL, HTTPS and `php-app/public` document root),
server-only environment-variable examples, immutable model/index packaging,
synthetic health/smoke checks, costs to approve, and a separate Google OAuth
consent and restricted-scope privacy warning. The label
`ProcurePilot/Incoming` is an application filter, not an OAuth scope boundary.

[The operations and recovery runbook](docs/17_operations_and_recovery.md)
covers failed queues, Gmail reconnects, missing labels, service outages, model
package mismatches, safe logging, encrypted backups, rollback and unresolved
retention/recovery decisions. It also warns that shared cPanel restrictions can
prevent reliable five-minute processing and that Render ephemeral disk must not
hold model or FAISS index updates.

No deployment, Gmail authorization, OpenAI call, Render request, cPanel change,
or production backup was performed for Phase 17. The current GitHub Actions CI
state is not deployment-ready: the observed Python check reported
`model_package_asset_hash_mismatch`; resolve and re-run CI before approving a
release.

## Phase 18: Final evidence audit and teacher demonstration

Phase 18 finalizes the honest assignment handoff. The complete criterion-to-path,
command and evidence/limitation mapping is in
[`docs/21_final_evidence_matrix.md`](docs/21_final_evidence_matrix.md), and the
5–7 minute synthetic-only teacher script is in
[`docs/18_demo_and_viva.md`](docs/18_demo_and_viva.md). The AI-building versus
runtime-AI disclosure is in [`AI_USAGE.md`](AI_USAGE.md).

Three runtime AI roles remain distinct: Laravel/PHP can make the direct,
server-side OpenAI extraction call after parsing; the project-trained TF-IDF +
Logistic Regression classifier provides an advisory category; and pretrained
MiniLM + FAISS returns cited fictional policy passages or abstains. Laravel
remains responsible for evidence, deterministic business rules, tenant/role
checks and human approval.

Actual Phase 18 offline verification on 2026-12-07: Ruff passed, model package
verification reported `MODEL_PACKAGE_VERIFIED 4 assets`, and Python pytest
reported **18 passed** (with 57 dependency deprecation warnings). Laravel Pint
passed. Laravel PHPUnit did **not** run because local PHP could not read
`php-app/vendor/autoload.php`; this is a blocker, not a passing result.

No screenshot/recording, personal Gmail action, paid OpenAI request, Render or
cPanel deployment, production backup/restore, full Docker image build, or
multi-user JMeter measurement is claimed. See
[`docs/19_costs_and_limitations.md`](docs/19_costs_and_limitations.md) for the
remaining approval gates and known limits.

## Post-phase workflow delivery: human-reviewed drafts and workspace UI

After the phase plan, the Laravel application received a human-controlled
review-to-draft workflow and a professional, server-rendered procurement
workspace. A completed `DRAFT_OR_REVIEW` email can be converted into exactly
one `DRAFT` requisition only after an authorized Requester, Procurement
Reviewer, or Administrator ticks an explicit confirmation control. The action
is tenant-scoped, idempotent, source-provenance-aware, and recorded in an
immutable audit event. It never submits, approves, or issues a purchase order.
Finance Approvers can decide pending approval steps, but cannot create an email
draft.

The workspace now provides responsive sidebar navigation for Dashboard,
Imported Inbox, Requisitions, Gmail Settings, Profile, and (for authorized
Finance Approvers/Administrators) the Approval Inbox. The email-review page
replaces raw analysis JSON with readable workflow badges, request facts,
line-item tables, model-confidence indicators, policy-citation cards,
attachment statuses, understandable processing alerts, and a collapsed
sanitized-evidence section. A tenant-scoped Requisitions list removes the need
to manually enter URLs.

An approved fictional UAT email exercised the full local path:

```text
Labelled Gmail import → PHP safe parsing → server-side OpenAI extraction
→ authenticated local FastAPI classifier/RAG → DRAFT_OR_REVIEW
```

The observed result was an `IT Equipment` advisory classification with cited
fictional approval and quotation policies, no processing errors, and no
automatic approval or purchase order. This successful example had no
attachment, so attachment-format UAT coverage remains a separate test.

The UAT workspace source and compiled frontend assets were synchronized while
preserving `.env`, MySQL data, private storage, dependencies, and the Gmail
connection. Laravel caches and compiled views were rebuilt. Gmail Settings and
Approval Inbox Blade syntax issues found during that UAT check were repaired and
recompiled successfully.

Actual verification for this delivery:

```text
Laravel Pint: passed
PHP syntax checks: passed
Laravel route registration: passed
Blade view compilation: passed
Vite/Tailwind production build: passed
UAT copied-file hashes and frontend manifest: matched
```

Focused Laravel browser tests were added for tenant-scoped Requisitions,
role-aware navigation, reviewed-draft idempotency, and readable analysis cards.
They could not execute in the development environment because local PHP still
cannot read `php-app/vendor/autoload.php`; they are not claimed as passed.

The related GitHub commit is:

```text
cbae242 feat(workspace): add reviewed draft workflow and navigation
```
