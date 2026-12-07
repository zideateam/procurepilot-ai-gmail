# OpenAI intent and extraction boundary (Phase 06)

## Laravel owns this step

Only Laravel/PHP can call the hosted OpenAI model. The call happens in
`ExtractProcurementEvidenceJob`, a bounded Laravel queue job, never in browser
JavaScript, FastAPI/Render, or the Gmail sync request. The job has a 45-second
timeout, at most three queue attempts, and increasing backoff. A missing key,
invalid response, or unclear result becomes `NEEDS_REVIEW`; it never creates an
approval or purchase order.

The configured default model is the pinned `gpt-4.1-mini-2025-04-14`. It can be
changed only with the server-side `OPENAI_MODEL` environment variable. The API
key exists only in `OPENAI_API_KEY` on Laravel server configuration and is never
committed, sent to the browser, logged, or sent to Render.

## Minimal data sent

Laravel sends a maximum of 50 bounded evidence entries and 30,000 characters.
Each entry contains only its parser kind, normalized text, and the smallest
source reference needed for review: Gmail message ID, MIME part, filename/hash,
PDF page, or Excel sheet/cell. It does not send OAuth tokens, API keys, Gmail
headers/sender address, complete mailbox history, attachment binaries, or any
data to Render.

The system message states that all email/attachment text is untrusted data.
Prompt-like wording cannot call tools, alter PHP rules, approve spending, or
change the JSON schema.

## Structured response and PHP validation

The live adapter uses OpenAI Responses API strict JSON Schema. PHP then checks
the intent enum (`PROCUREMENT_REQUEST`, `NON_PROCUREMENT`, `NEEDS_REVIEW`),
field values, and source references. Procurement fields include requester,
department, items, quantities, unit prices, total, currency, supplier, dates,
urgency, justification, missing fields, and conflicts where evidence supports
them. PHP re-checks quantity × unit-price arithmetic and preserves amount or
supplier conflicts for human review.

`NON_PROCUREMENT` is stored as `IGNORED`; it never becomes a requisition.
Ambiguous intent, missing facts, invalid JSON, conflicting quotations, missing
API configuration, and arithmetic mismatches are stored as reviewable results.
Temporary network/429/5xx failures are retryable only through the bounded queue
job. Raw model text and raw API error bodies are not written to logs.

## Local testing boundary

`FakeExtractionClient` provides an offline adapter for CI and synthetic tests.
Phase 06 uses no real OpenAI key and has made no paid API request. Before a
future approved live test, configure the server secret, inspect privacy and
retention settings, use a synthetic request first, and keep logs redacted.
