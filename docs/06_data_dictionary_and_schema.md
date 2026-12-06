# Phase 02 Data Dictionary and Schema

## Scope

This schema is Laravel/MySQL-owned. It prepares durable, tenant-scoped records
for later Gmail and AI phases; it does not connect to Gmail or invoke OpenAI.
All seed values are synthetic.

## Tenant and authorization records

| Table | Purpose | Important controls |
| --- | --- | --- |
| `organizations` | A company/tenant boundary. | `slug` is unique. |
| `users` | Laravel users, each associated with one organization. | `organization_id` is a foreign key. |
| `roles`, `role_user` | Role assignments such as requester, reviewer and finance approver. | A user may have several roles; approval checks require the right role. |
| `audit_events` | Append-only security/business event history. | Application model rejects update/delete operations. |

## Gmail ingestion records

| Table | Purpose | Important controls |
| --- | --- | --- |
| `gmail_connections` | One approved Gmail account connection per tenant. | `(organization_id, gmail_account_email)` is unique; refresh token uses Laravel encrypted cast; cursor and sync lease are durable. |
| `gmail_sync_runs` | One attempted sync and its cursor/lease/result counts. | Tied to one connection. |
| `gmail_messages` | Immutable Gmail message identity and processing state. | `(gmail_connection_id, gmail_message_id)` is unique, preventing duplicate import. |
| `gmail_message_parts` | MIME-part provenance after future parsing. | `(gmail_message_id, mime_part_id)` is unique. |
| `attachment_metadata` | Safe attachment metadata and eventual parse status. | SHA-256 is unique per Gmail message. No executable attachment content is stored here. |
| `ingestion_jobs` | Durable, idempotent processing job record. | One job per Gmail message and unique idempotency key. |
| `processing_errors` | Sanitized failures only. | Contains a stage/error code, never a token or raw mailbox payload. |

Allowed Gmail-message status changes are enforced by the `GmailMessage` model:

```text
NEW → FETCHED | IGNORED | FAILED_RETRYABLE | FAILED_FINAL
FETCHED → PARSED | FAILED_RETRYABLE | FAILED_FINAL
PARSED → IGNORED | EXTRACTION_REVIEW | READY_FOR_CHECKS | FAILED_*
EXTRACTION_REVIEW → READY_FOR_CHECKS | FAILED_FINAL
READY_FOR_CHECKS → DRAFT_CREATED | FAILED_*
FAILED_RETRYABLE → FETCHED | FAILED_FINAL
```

`IGNORED`, `DRAFT_CREATED`, and `FAILED_FINAL` are terminal states.

## Extraction and procurement records

| Table | Purpose | Important controls |
| --- | --- | --- |
| `extraction_results` | Future structured extraction output. | Field provenance and conflicts are JSON columns; human review defaults to required. |
| `suppliers`, `categories`, `budgets` | Tenant-specific master and budget data. | Each has `organization_id`; budget is unique per scoped period/category/department. |
| `requisitions`, `line_items` | Human-reviewable purchase draft and lines. | A Gmail message may produce no more than one requisition. |
| `approval_steps` | Ordered, human approval decisions. | Required role and tenant checks are enforced by `ApprovalDecisionService`. |

## Synthetic seed data

`ProcurePilotDemoSeeder` creates two independent tenants: Northwind Demo and
Contoso Demo. Each receives a synthetic requester, finance approver, IT category
and Sales budget. The passwords are deliberately synthetic and are for local
seed testing only.

## Verification commands

Run these from `php-app` with a configured PHP/MySQL environment:

```bash
php artisan migrate:fresh --seed
php artisan test --filter=ProcurementDomainTest
```

`migrate:fresh` deletes the selected database's tables. Use it only against a
local disposable development or UAT database, never a live system.
