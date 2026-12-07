# Phase 17: Operations and Recovery Runbook

> **Status: planned controls only (7 December 2026).** No production service,
> Gmail account, OpenAI key, Render deployment, cPanel cron or backup has been
> enabled or tested by writing this document.

## 1. Normal operating model

Laravel/cPanel is the system of record. It owns tenancy, durable Gmail sync
state, private parsed content, OpenAI extraction, approval workflow and audit
events. Render FastAPI is a stateless ML/RAG dependency: it receives a bounded,
sanitized request over authenticated HTTPS and returns advisory category and
source-cited policy results. No response can approve a requisition or issue a
purchase order.

| Check | Expected result | Safe action if unhealthy |
| --- | --- | --- |
| Laravel web health | Login and authorized pages respond over HTTPS | Put site into maintenance only with approval; preserve database and logs |
| Scheduler | `schedule:run` is invoked each minute; it queues Gmail sync every five minutes | Investigate host cron and locks; do not run overlapping syncs manually |
| Queue | Database jobs progress and failed jobs are visible | Restore an approved worker/cron design; inspect one failed job before retrying |
| Gmail connection | Connected token and required label ID remain valid | Mark/review reconnect required; never widen label filtering |
| Render `/health` | HTTP service responds | Hold analysis for retry/review; do not send raw emails or attachments |
| Render `/ready` | Classifier and policy index load and package verification succeeds | Keep Laravel analysis in review/retry state; roll back to a prior immutable image if approved |
| MySQL/storage | Authorized writes and private storage work | Stop processing and restore from verified backup; never improvise destructive repair |

Only inspect synthetic data in routine testing. Logs must use the project safe
logger and must never include OAuth tokens, OpenAI keys, service keys, raw email
text, attachment contents or passwords.

## 2. Alert and recovery procedures

| Event | Immediate safe response | Recovery and evidence |
| --- | --- | --- |
| Gmail token revoked/expired | Stop that connection; show reconnect UX; do not repeatedly authenticate | Owner reconnects after approval; verify the same organization and required label ID; retain audit event without token values |
| `ProcurePilot/Incoming` label missing | Fail that sync run without searching unlabelled mail | Owner creates/selects the intended label, then runs an approved dry-run/synthetic verification |
| Gmail 429/temporary 5xx | Keep durable state, bounded retry and lease protection | Review retry count and next run; do not parallelize or remove `withoutOverlapping()` |
| Gmail permanent/authorization error | Mark failure/reconnect-required; no automatic bypass | Record safe error code and ask the owner to correct access explicitly |
| Unsafe or unsupported attachment | Quarantine/review the message; do not execute, macro-enable or hand off to Render | Preserve metadata and reason only; update parser support through a later reviewed phase |
| OpenAI timeout/5xx | Keep extraction in retryable/review state; do not fabricate fields | Respect `OPENAI_TIMEOUT_SECONDS=25` and `OPENAI_RETRY_TIMES=2`; retry only via approved queue policy |
| Render timeout/5xx/not ready | Keep analysis advisory state pending/review; never block human safety checks into approval | Laravel uses `AI_SERVICE_TIMEOUT_SECONDS=15` and `AI_SERVICE_RETRY_TIMES=2`; restore a known-good immutable Render release only after approval |
| Render package hash mismatch | Treat model/index as unavailable | Do not alter files on ephemeral disk; rebuild from reviewed source and release a new verified image, or roll back to a known-good digest |
| Worker or cPanel cron stopped | No silent claim of five-minute processing | Check cPanel cron output and host process policy; restore documented worker mechanism; reconcile durable job/sync records idempotently |
| MySQL unavailable/corrupt | Stop writes/jobs that require database state | Notify owner, take no destructive action, restore to an agreed point from encrypted backup, then verify tenant boundaries and job state |
| Disk/storage capacity or permission failure | Stop attachment intake before files are partially handled | Free capacity through approved retention process or restore permissions for the service user only; do not make private storage public |
| Secret exposure suspected | Disable affected integration where possible; do not paste evidence in tickets/logs | Rotate Render service key, OpenAI key, Google secret/token as applicable; assess `APP_KEY` impact before rotation; force Gmail reconnection where needed |

## 3. Security, privacy and retention controls

* Gmail processing is limited by application logic to the resolved
  `ProcurePilot/Incoming` label ID. This does **not** reduce the technical reach
  of the restricted `gmail.readonly` OAuth scope. Obtain informed owner consent
  and complete any required Google verification before public production use.
* Laravel stores Gmail refresh tokens encrypted at rest. `APP_KEY`, Google
  credentials, OpenAI key, database password and `AI_SERVICE_API_KEY` are
  server-only secrets. They must not be committed, shown in a browser, placed in
  client JavaScript or emitted to logs.
* Render never stores OAuth tokens, reads Gmail, calls OpenAI, writes business
  records or schedules work. Send only sanitized structured request fields and
  authorization context; never raw message/attachment bodies.
* Private attachments belong under Laravel-controlled non-public storage with
  organization authorization checks. A production retention duration, deletion
  process and legal/privacy owner are still **unresolved**; do not silently
  delete records until those are approved.
* Backups must be encrypted, access-controlled and periodically restore-tested.
  Include MySQL and private attachment data/metadata according to the approved
  retention policy. Do not copy mailbox content into Render backups.

## 4. Backup, rollback and disaster recovery

Before a production migration or release, record the release identifier,
database migration list, Render image digest/package manifest, configuration
change, backup location, restore owner and go/no-go decision.

1. Take and verify an encrypted MySQL backup before schema changes.
2. Preserve private-storage metadata/files according to the approved retention
   policy and test restoration in a non-production environment.
3. For a Laravel rollback, first confirm migrations are backward compatible.
   Do not run destructive down-migrations against live data without an approved,
   tested restoration plan.
4. For a Render rollback, redeploy the previous verified immutable image digest.
   Never repair a live image or rely on Render local disk to retain an index.
5. After recovery, verify HTTPS, authorized login, queue/scheduler state,
   `/health`, `/ready`, synthetic authenticated Render request, tenant isolation
   and audit events. Do not connect Gmail merely to prove recovery.

Recovery objectives, backup frequency, retention duration and incident contact
times are not yet approved. They must be set by the owner/host before live use;
this document deliberately does not invent them.

## 5. Pre-production smoke test and handoff

Run only after the owner explicitly approves the relevant environment and any
billable API/OAuth use:

1. Confirm cPanel PHP/extensions, Composer/SSH restrictions, document root,
   HTTPS, MySQL user, cron frequency and queue-worker feasibility.
2. Confirm a green CI run, including model package verification. The previously
   observed Phase 16 CI state was not green (`model_package_asset_hash_mismatch`
   was reported), so it is a current deployment blocker.
3. Deploy only the Render ML/RAG image; check `/health` and `/ready`.
4. From Laravel/cPanel, use an authenticated synthetic request to verify the
   Laravel-to-Render HTTPS boundary and safe logs.
5. Deploy Laravel without Gmail connection; check database migrations, private
   storage, scheduler invocation and queue processing using synthetic records.
6. Obtain a separate explicit approval before registering/using Google OAuth,
   connecting the one personal Gmail account, or invoking paid OpenAI calls.

## 6. Known limits and owner decisions still needed

* Shared cPanel may not allow a persistent queue worker or a reliable one-minute
  cron. If so, five-minute end-to-end Gmail processing is not available until a
  host-supported design is approved.
* Render's ephemeral disk cannot safely hold model/index changes. The packaged
  artifacts are release assets, not a writable training or update store.
* Restricted-scope Gmail verification, consent-screen publication and privacy
  obligations can delay a public rollout.
* The classifier/evaluation and policy corpus use the project’s documented
  synthetic constraints; advisory results still require human review.
* Current provider costs, quotas and hosting limits have not been quoted in this
  repository. Obtain current provider pricing and written host limits before
  authorizing spend or deployment.

The owner may now inspect the two Phase 17 runbooks, obtain provider/host
answers, and explicitly approve a limited next live action. No later project
phase is started by this documentation.
