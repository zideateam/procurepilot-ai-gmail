# Phase 17: Render and cPanel Deployment Plan

> **Status: planning only (7 December 2026).** This document does not deploy
> anything, create Google credentials, connect Gmail, call OpenAI, or change a
> cPanel account. Each live action needs the owner's separate approval.

## 1. What runs where

| Location | Owns | Must never own |
| --- | --- | --- |
| Laravel on cPanel | Login, organizations, MySQL business records, human approval, Gmail OAuth/token encryption, label-scoped Gmail sync, attachment parsing, direct OpenAI extraction, queues and scheduler | A browser-visible service key; automatic approval or purchase orders |
| FastAPI on Render | The packaged TF-IDF classifier and packaged MiniLM/FAISS policy index; authenticated classification and policy retrieval | Gmail, Google OAuth tokens, OpenAI API calls, MySQL/business-record writes, a scheduler, attachments, or a persistent mailbox copy |

The only application-to-application path is **Laravel -> Render over HTTPS**.
Laravel sends the minimum already-extracted structured fields, organization ID,
permission names, and a request ID. It authenticates using the server-only
`AI_SERVICE_API_KEY`. Render returns a category, confidence/review flag and
authorized source-cited policy results. It cannot issue an approval.

Laravel separately calls **Google Gmail over HTTPS** and **OpenAI over HTTPS**.
Neither call is made by Render. Gmail message content and attachments remain in
Laravel's private storage and database, subject to the retention decision below.

## 2. Render service plan (ML and RAG only)

Create a Render **private web service** only after approval. It runs **only
model classification and policy RAG**. Build from the `ai-service` directory and
use the repository's Dockerfile, which preloads the MiniLM dependency during
image build. Render must provide its assigned `PORT` to the process; before an
actual deployment, amend the start command or Docker entrypoint to bind Uvicorn
to `$PORT` rather than assuming local port 8001.

The release image must contain these immutable, versioned assets together:

* `ai-service/artifacts/` — classifier pipeline and its manifest;
* `ai-service/policy_artifacts/` — policy index, metadata and manifest; and
* `ai-service/package_manifest.json` — package hash manifest.

At startup, the service verifies the package hashes. A mismatch must leave
`/ready` not ready and block Laravel analysis. Do not download, train, replace,
or update models/FAISS indexes on the running Render disk. Render disk is
ephemeral: any update must be built, hash-verified, reviewed and released as a
new immutable image. Pin the source commit/image digest in the release record.

### Render environment examples

Add these values in Render's encrypted environment settings, not in Git, logs
or browser JavaScript:

```dotenv
# Example placeholders only — do not paste a real key into this document.
AI_SERVICE_API_KEY=<long-random-shared-server-secret>
CLASSIFIER_CONFIDENCE_THRESHOLD=0.55
POLICY_SIMILARITY_THRESHOLD=0.30
```

`AI_SERVICE_API_KEY` must be the same secret as Laravel's value, delivered by
each platform's secret manager. It is sent only by Laravel in an HTTPS request.
Render must **not** receive `GOOGLE_CLIENT_SECRET`, `OPENAI_API_KEY`, any
`DB_*` value, `APP_KEY`, refresh token, or attachment-storage credential.

### Render release and smoke checks

After explicit approval, use this order:

1. Build the image and record the Git commit, image digest and package-verifier
   result.
2. Check `GET https://<render-service>/health` returns `{"status":"ok"}`.
3. Check `GET https://<render-service>/ready` returns ready only after both
   model packages load. Do not expose asset paths or internal errors.
4. From the cPanel host, send one **synthetic, sanitized** authenticated request
   to `/v1/classify` and `/v1/policy-search`; verify a response and that logs
   contain no request body, token or secret.
5. Enable Laravel's real Render driver only after the synthetic smoke test,
   failure/retry behaviour, and rollback path are accepted.

The current Phase 16 CI run is not a release approval: GitHub reported 2 of 5
checks complete, with Python failing `model_package_asset_hash_mismatch`.
Resolve and re-run the full CI gate before deploying an image.

## 3. cPanel/Laravel prerequisites

The local XAMPP PHP version is not proof that the hosting account can run this
application. The following cPanel checks are **not yet verified** and must be
completed by the hosting owner or a cPanel administrator before deployment.

| Requirement | Why it is needed | How to check on cPanel/SSH |
| --- | --- | --- |
| PHP 8.2 or newer | Laravel 12 compatibility | `php -v` |
| `curl`, `mbstring`, `openssl`, `zip`, `fileinfo`, `pdo_mysql` | HTTPS APIs, safe text handling, encryption, archive checks, file detection and MySQL | `php -m` and confirm each extension |
| Composer and SSH, or approved deployment alternative | Install locked PHP dependencies safely | `composer --version`; ask host whether SSH/Composer is allowed |
| MySQL/MariaDB database and least-privileged database user | Durable Laravel records, jobs, cache and sessions | cPanel MySQL Databases screen; test with a non-production account first |
| Cron at least every minute | Laravel scheduler evaluates the five-minute rule | cPanel Cron Jobs screen; confirm no restrictive minimum interval |
| Persistent worker or safe cron worker alternative | Database queue must actually process Gmail/extraction jobs | Ask host whether Supervisor/Daemon or a documented queue-worker cron is permitted |
| Outbound HTTPS | Gmail, OpenAI and Render calls | Host support confirmation plus later synthetic HTTPS smoke check |

The cPanel web document root must point to `php-app/public`, never the project
root. Keep `.env`, `storage/`, private attachments and vendor configuration
outside the publicly served directory. Enable HTTPS before registering the
production OAuth redirect. Do not use blanket `777` permissions; grant the web
user write access only to `storage/` and `bootstrap/cache/`.

### Laravel environment examples

These are the exact variable names currently used by this repository. They are
examples only; use real values only in cPanel's secret configuration or a
non-public `.env` file.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.invalid
APP_KEY=<Laravel-generated-base64-key>

DB_CONNECTION=mysql
DB_HOST=<mysql-host>
DB_PORT=3306
DB_DATABASE=<procurepilot_database>
DB_USERNAME=<least-privileged-user>
DB_PASSWORD=<secret>
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=90
FILESYSTEM_DISK=local

GOOGLE_CLIENT_ID=<google-oauth-client-id>
GOOGLE_CLIENT_SECRET=<google-oauth-client-secret>
GOOGLE_REDIRECT_URI=https://app.example.invalid/gmail/callback
GOOGLE_OAUTH_STATE_TTL=600

OPENAI_API_KEY=<server-only-openai-key>
OPENAI_BASE_URL=https://api.openai.com/v1
OPENAI_MODEL=gpt-4.1-mini-2025-04-14
OPENAI_TIMEOUT_SECONDS=25
OPENAI_RETRY_TIMES=2
OPENAI_MAX_OUTPUT_TOKENS=1800
OPENAI_MAX_INPUT_CHARACTERS=30000

AI_ANALYSIS_DRIVER=http
AI_SERVICE_BASE_URL=https://<render-service>.onrender.com
AI_SERVICE_API_KEY=<same-server-only-secret-as-render>
AI_SERVICE_TIMEOUT_SECONDS=15
AI_SERVICE_RETRY_TIMES=2
```

Never set `OPENAI_FAKE=true` in a real production extraction path. Never commit
this file with real values. Generate `APP_KEY` only in the target environment;
rotating it invalidates encrypted values such as Gmail refresh tokens, so plan a
controlled token-reconnect procedure first.

## 4. Google OAuth, Gmail privacy and token handling

The registered production redirect must exactly match the deployed HTTPS URL,
for example:

```text
https://app.example.invalid/gmail/callback
```

Configure the Google consent screen/test users before any connection. The app
uses the restricted `gmail.readonly` scope. Although ProcurePilot filters to the
resolved `ProcurePilot/Incoming` label ID, that label is an **application rule,
not an OAuth permission boundary**: the granted scope can technically read more
of the mailbox. Do not connect a personal account until the owner understands
and accepts this limitation. A public production use may require Google's
restricted-scope verification and related privacy/security evidence; this plan
does not claim that verification is complete.

Laravel encrypts refresh tokens at rest using `APP_KEY`; Render never receives
them. Disconnect/revocation must mark the connection disconnected, clear stored
token material, stop future jobs, and show a reconnect action. If a key or token
is suspected exposed, revoke the Google token/client secret as appropriate,
rotate Laravel/Render secrets, review audit events and require reconnection.

## 5. Scheduler, queues and safe processing

Laravel already schedules `gmail:sync-procurement` every five minutes with
`withoutOverlapping()`. The host cron should invoke Laravel's scheduler every
minute (replace placeholders; do not install this before approval):

```text
* * * * * /usr/local/bin/php /home/<account>/procurepilot/php-app/artisan schedule:run --no-interaction >> /home/<account>/logs/procurepilot-schedule.log 2>&1
```

The scheduled command only queues eligible connection work. A queue worker must
also be available, for example `php artisan queue:work database --tries=3
--timeout=45 --sleep=1`; do not assume this remains alive on shared hosting.
Some cPanel plans kill long-running processes or permit only coarse cron jobs.
If the host cannot provide a persistent worker or a safe documented alternative,
five-minute end-to-end processing is blocked and must not be represented as
operational.

Use the existing bounded HTTP settings (Render: 15 seconds, 2 retries; OpenAI:
25 seconds, 2 retries) as starting limits. Monitor failed jobs and durable sync
states; retry only retryable failures and preserve idempotency. Do not bypass a
missing-label, revoked-token, parser safety, tenant, or human-approval failure.

## 6. Storage, backup, cost and approval checklist

Store attachments only in Laravel private storage, outside `public/`, with
tenant authorization checks. Define a written retention period before production;
none is approved by this plan. Encrypt backups, restrict access, test restores,
and include MySQL, private attachment metadata/files, Laravel configuration
procedure and the immutable Render release reference. Never put production data
in synthetic demos or CI.

Budget approval must cover at least: cPanel/SSL/backup capacity, Render service
capacity, OpenAI token usage, Google verification/compliance work, monitoring,
and secure storage/egress. Provider prices change, so obtain current quotations
directly from the providers before committing expenditure.

Before a real deployment or OAuth action, the owner must explicitly approve all
of the following:

- [ ] cPanel prerequisites and document root confirmed by the host
- [ ] CI is green, including model package verification
- [ ] Render service, image digest, secret handling and synthetic smoke tests accepted
- [ ] Google consent screen, test users, exact HTTPS redirect and privacy risk accepted
- [ ] OpenAI billing/key use explicitly approved
- [ ] MySQL backup and rollback plan tested
- [ ] Queue/cron feasibility demonstrated on the selected cPanel plan
- [ ] Retention, access control and incident contacts approved
