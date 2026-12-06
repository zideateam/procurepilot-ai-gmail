# Functional Requirements Specification

## Scope and acceptance convention

The requirements below describe the planned MVP. An acceptance test passes only
when the stated observable result occurs using synthetic fixtures or approved
test accounts. They are not evidence that the feature is implemented today.

| ID | Requirement | Pass/fail acceptance test |
| --- | --- | --- |
| FR-01 | The system shall support one explicitly OAuth-authorized personal Gmail account. | **Pass:** an authorized test account can be recorded server-side. **Fail:** a second or unauthorized account is accepted. |
| FR-02 | The system shall resolve and store the ID for `ProcurePilot/Incoming` and ingest only messages with that label. | **Pass:** a labelled synthetic Gmail message is selected and an otherwise identical unlabelled message is not imported. **Fail:** unlabelled mail is imported. |
| FR-03 | Laravel shall provide scheduled five-minute sync and an authenticated manual Sync Now action using the same idempotent path. | **Pass:** mock scheduler and mock Sync Now queue the same safe sync workflow. **Fail:** either path bypasses the workflow or duplicates data. |
| FR-04 | The first import shall use a configurable history window, maximum count, preview and confirmation. | **Pass:** mock old messages are shown before import and are not imported without confirmation. **Fail:** old mail is silently backfilled. |
| FR-05 | The system shall store durable ingestion state, immutable Gmail message ID, thread ID, retry state and source traceability. | **Pass:** retrying the same mock message creates no second ingestion record or draft. **Fail:** duplicate records or missing evidence references occur. |
| FR-06 | PHP shall safely parse sanitized email body content and supported PDF, XLSX, TXT and DOCX attachments. Legacy XLS is allowed only after verification. | **Pass:** safe fixtures yield bounded text and source references for each of the four formats. **Fail:** unsupported/encrypted files are treated as trusted or executable content. |
| FR-07 | Attachment handling shall validate type, size and bounded structure and must not execute macros, formulas, scripts or embedded content. | **Pass:** malformed PDF/XLSX and macro-like fixtures are rejected or quarantined with a safe status. **Fail:** content executes or is silently accepted. |
| FR-08 | Laravel/PHP shall call the OpenAI extraction service first for procurement intent and schema-validated extraction. | **Pass:** a fake OpenAI adapter records intent/extraction before Render is called. **Fail:** Render is called first or an invalid extraction is accepted. |
| FR-09 | A labelled non-procurement message shall be ignored or routed to review, never made into a purchase draft. | **Pass:** an unrelated labelled fixture produces IGNORED/REVIEW and no draft. **Fail:** it creates a requisition. |
| FR-10 | Laravel shall send Render only required sanitized structured fields over authenticated HTTPS. | **Pass:** a contract test confirms no raw body, attachment, sender address, OAuth token or OpenAI key leaves Laravel. **Fail:** any prohibited field is sent. |
| FR-11 | Render FastAPI shall run only category classification and policy retrieval; it shall not access Gmail, OpenAI extraction, OAuth tokens, business writes or scheduling. | **Pass:** API boundary tests expose only ML/RAG endpoints and deny prohibited dependencies. **Fail:** a prohibited responsibility exists in Render. |
| FR-12 | The category classifier shall be an original TF-IDF word/bi-gram + Logistic Regression model with held-out evaluation; MiniLM is identified as pretrained. | **Pass:** training data split, model manifest and honest measured evaluation are present. **Fail:** metrics are invented or pretrained MiniLM is represented as trained by the project. |
| FR-13 | Policy retrieval shall return source-cited, authorization-scoped policy passages or abstain. | **Pass:** allowed synthetic policy query returns citations; an unauthorized scope returns no protected passage. **Fail:** uncited or cross-company policy content is returned. |
| FR-14 | Laravel/MySQL shall perform arithmetic, duplicate, supplier, budget, authorization and tenant checks deterministically. | **Pass:** insufficient-budget and cross-company fixtures are blocked or flagged. **Fail:** a model result bypasses a business rule. |
| FR-15 | Conflicting totals between body and attachment shall create a traceable human-review task. | **Pass:** BDT 300,000 body versus BDT 340,000 quotation is visibly flagged with both sources. **Fail:** one value is silently selected. |
| FR-16 | Only authorized roles may view evidence, edit drafts or make final approvals. | **Pass:** requester/reviewer cannot perform finance approval and another company cannot access the record. **Fail:** role or tenant boundary is bypassed. |
| FR-17 | The system shall never automatically approve a requisition or issue a purchase order. | **Pass:** every qualifying draft remains pending until an authorized human decision. **Fail:** AI or a background job changes it to approved. |
| FR-18 | Logs shall be structured and redact tokens, keys, raw mailbox content, attachments and private records. | **Pass:** sanitized test logs contain request/stage/status but no secret or raw fixture content. **Fail:** prohibited data appears in logs. |
| FR-19 | OAuth failures, rate limits, network errors and service outages shall use bounded retry and clear reconnect/review state. | **Pass:** an expired mock token results in `NEEDS_RECONNECT`, and a mock outage reaches a bounded retry/review state. **Fail:** retries are unbounded or permission is bypassed. |
| FR-20 | The project shall provide synthetic fixtures, tests, Docker/CI/JMeter documentation and deployment runbooks before claiming assignment completion. | **Pass:** required artifacts and actual commands/results are documented. **Fail:** unsupported claims replace evidence. |

## Mandatory negative scenarios

| Scenario | Expected result |
| --- | --- |
| Unlabelled personal email | Never imported or sent to OpenAI/Render. |
| Expired or revoked OAuth | Sync stops safely, reports `NEEDS_RECONNECT`, and does not bypass authorization. |
| Duplicate Gmail message/retry | One durable ingestion record and no duplicate draft. |
| Unrelated labelled email | Ignored or human-review state; no requisition. |
| Conflicting totals | Human review with both source references; no silent choice or automatic approval. |
| Malformed PDF/XLSX | Rejected/quarantined with a safe error; no parser execution outside limits. |
| Insufficient budget | Draft is blocked or flagged for finance review. |
| Cross-company access | Denied with no evidence or policy leakage. |
| Prompt injection in email/policy | Treated as data; it cannot alter workflow, call tools, approve, or write records. |

## Non-functional expectations

Security, privacy, reproducibility and honest evidence are essential. Implementation
must be CPU-compatible where practical, use bounded resources and retries, and
keep secrets out of source control, browsers and logs. Actual performance,
Gmail approval status, parser compatibility and deployment feasibility remain
unverified prerequisites until tested in later phases.
