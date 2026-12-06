# ProcurePilot AI 3.0

An academic, PHP-first procurement-assistance project. Laravel/PHP will own
Gmail intake, OpenAI extraction, MySQL business validation and human approval.
The Python FastAPI service will be limited to the original category classifier
and policy RAG. The project is implemented one reviewed phase at a time. Gmail
and OpenAI are never connected merely by running this repository.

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

## Local setup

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
php artisan test

# FastAPI (from the repository root)
cd ai-service
python -m venv .venv
.venv/Scripts/activate
pip install -r requirements.txt
pytest
ruff check .
uvicorn app.main:app --host 127.0.0.1 --port 8001
```

With the FastAPI server running, open `http://127.0.0.1:8001/health` or
`http://127.0.0.1:8001/ready`. The readiness response intentionally says that
models are not loaded because model work belongs to a later phase.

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

## Gmail privacy boundary

The `ProcurePilot/Incoming` Gmail label is an application-level filter. It does
not reduce the technical access granted by Google's restricted
`gmail.readonly` scope. The settings page shows this warning before connection.
No Gmail message body, attachment, OAuth credential, or OpenAI key is sent to
FastAPI. Real OAuth, mailbox access, and Gmail sync require separate owner
approval.

## Local UAT

The development source is `C:\Users\SUER\Documents\Procure_Pilot_AI`. An
approved, separate XAMPP UAT copy may run from
`C:\xampp\htdocs\Procure_Pilot_AI_UAT` with its own local MariaDB database and
`.env` file. Do not copy UAT credentials back to development or Git. See
[`docs/04_gmail_oauth_and_privacy.md`](docs/04_gmail_oauth_and_privacy.md) and
[`docs/06_data_dictionary_and_schema.md`](docs/06_data_dictionary_and_schema.md)
for the current security and data design.

See [AGENTS.md](AGENTS.md) for the locked security and architecture rules and
[`docs/`](docs/) for the Phase 00 requirements and architecture.
