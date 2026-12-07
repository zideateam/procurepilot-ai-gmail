# Phase 13 local Docker Compose setup

This is an offline, synthetic demonstration. It does not connect Gmail or
OpenAI. Laravel uses its fake analysis/extraction adapters by default; FastAPI
contains only the existing ML/RAG service.

## Prerequisites

- Docker Desktop with Compose v2.
- At least 8 GB RAM available for Docker; 16 GB is more comfortable when the
  MiniLM model is loaded.

## Start

```powershell
docker compose build
docker compose up -d
docker compose exec laravel-web php artisan key:generate
docker compose exec laravel-web php artisan migrate --force
docker compose exec laravel-web php artisan db:seed --class=SyntheticDemoSeeder --force
```

Open `http://localhost:8000` for Laravel and `http://localhost:8001/ready` for
the ML/RAG readiness check. The service hostname used inside Compose is
`http://ai-service:8001`; browsers must never call that service directly. The
FastAPI image preloads the pinned MiniLM snapshot during the build, so it is
available to the non-root runtime user without a runtime download.

## Synthetic demo and checks

```powershell
docker compose ps
docker compose logs --tail=100 laravel-web laravel-worker ai-service
docker compose exec laravel-web php artisan test --filter=ProcurementWorkflowTest
docker compose exec ai-service pytest -q
```

Use only synthetic seed accounts/data. Do not fill `GOOGLE_CLIENT_SECRET` or
`OPENAI_API_KEY`. `AI_ANALYSIS_DRIVER=fake` keeps the Laravel workflow offline;
the FastAPI container can be checked independently at `/health` and `/ready`.

## Stop and reset

```powershell
docker compose down
docker compose down -v
```

The second command removes the named local MySQL volume. Never run it against a
production Compose project.

## Troubleshooting

- If MySQL is not healthy, inspect `docker compose logs mysql` and wait for its
  first start to finish.
- If FastAPI is not ready, inspect `docker compose logs ai-service`; the local
  model/index artifacts must exist in the build context.
- If Laravel reports a missing app key, run the key-generation command above.
- No Gmail or OpenAI error can be solved by entering live credentials into this
  Compose demo; those integrations are intentionally disabled here.
