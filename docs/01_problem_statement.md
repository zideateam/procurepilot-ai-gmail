# ProcurePilot AI 3.0: Problem Statement

## The problem

Procurement requests often arrive as emails with incomplete details, quotations
in attachments, and conflicting amounts. Staff must manually read the request,
copy information, identify a category, find the relevant purchasing policy,
check budget and supplier data, and send it for approval. This is slow and
makes it difficult to show where a draft value came from.

ProcurePilot AI 3.0 is an academic and portfolio demonstration that prepares a
reviewable procurement draft from a deliberately labelled email. It assists
people; it does not approve spending or issue purchase orders.

## People who use the system

| Actor | Responsibility |
| --- | --- |
| Mailbox owner | Connects one personal Gmail account, understands the restricted Gmail permission, and selects the approved label. |
| Employee/requester | Provides a procurement request and supporting quotation through email. |
| Procurement reviewer | Checks extracted fields, source evidence, category, policy citations and conflicts; corrects the draft when needed. |
| Finance approver | Makes the final authorized approve/reject decision after business checks. |
| Administrator | Configures permitted organizations, roles, policy documents, retention and operational settings. |

## Intended flow

Only messages carrying the Gmail label `ProcurePilot/Incoming` are candidates
for ingestion. Laravel on cPanel resolves and uses the label ID, runs scheduled
sync every five minutes, and also provides a manual **Sync Now** action. It
parses the email body and safe, supported attachments: PDF, XLSX, TXT and DOCX;
legacy XLS is supported only after a safe parser is implemented and verified.

Laravel/PHP sends a minimized evidence bundle directly to OpenAI for the first
semantic step: procurement intent screening and schema-validated extraction.
If the result is not a qualifying procurement request, it does not become a
requisition and is not sent to Render. For a qualifying request, PHP sends only
sanitized structured fields to the Render FastAPI service. That service runs the
project's trained TF-IDF + Logistic Regression category classifier and its
pretrained MiniLM + FAISS policy retrieval. Laravel then reconciles evidence,
performs deterministic MySQL business checks, and creates a draft or a human
review task. A finance approver makes the final decision.

When an email body and a quotation disagree, the system must preserve both
source references, flag the conflict, and require review. It must never silently
choose a value.

## Privacy and security principle

The Gmail label is an application-level intake filter, not necessarily an OAuth
scope boundary. Reading message bodies and attachments commonly requires the
restricted `gmail.readonly` scope, which may technically permit more access than
the labelled messages the application processes. The consent and documentation
must explain this honestly. No personal mailbox content, OAuth token, raw
attachment, or OpenAI key is sent to Render. Email and policy text are untrusted
data, not instructions.

## Not in the MVP

- Gmail sending, deletion, or automatic label editing.
- Scanning unlabelled mail, spam, or trash.
- Scanned-PDF OCR.
- Automatic purchase-order creation or unattended approval.
- Multi-account SaaS onboarding or generic public Gmail access.
- Real-time Pub/Sub infrastructure and large-scale model fine-tuning.
- Price-anomaly Isolation Forest.
- A claim that Gmail OAuth approval, model training, deployment, or API calls
  have already occurred.

## Phase 00 status

This document is a design plan only. Gmail has not been connected, no paid API
has been called, and no application feature or deployment has been implemented.
