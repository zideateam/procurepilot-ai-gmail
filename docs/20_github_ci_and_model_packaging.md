# GitHub CI, model packaging and credential safety

## What Phase 16 adds

`.github/workflows/ci.yml` runs on pull requests, pushes to `main`, and a
manual **Run workflow** request. It has no Gmail OAuth step and never calls
OpenAI, Render, a personal mailbox, or a production database. PHP tests use
the fake OpenAI/analysis configuration and Python tests use a synthetic service
key only.

| Job | What it proves | External credentials used |
| --- | --- | --- |
| Python ruff, assets and pytest | Style, offline asset hashes and FastAPI tests | None; synthetic test value only |
| PHP Pint and PHPUnit | Laravel formatting and tests, including mocked PHP-to-Render contract | None; fake/mocked configuration only |
| Compose configuration | `docker-compose.yml` parses | None |
| Docker build smoke tests | Both Dockerfiles build | None from this repository; dependency/model availability remains an external build prerequisite |
| Tracked secret safety check | Common OpenAI, Google and GitHub credential prefixes are absent from tracked files | None |

## Immutable synthetic model and RAG assets

The approved Phase 16 strategy is **versioned repository assets with an offline
SHA-256 verification step**, not a runtime download or mutable service disk.
`ai-service/artifacts/package_manifest.json` records four asset paths and
hashes, classifier version `phase07-synthetic-v1`, RAG index version
`phase09-fictional-policies-v1`, and the pinned MiniLM revision.

Run from the repository root:

```powershell
Set-Location ai-service
.\.venv\Scripts\python.exe -m scripts.verify_model_package
```

Expected successful output is `MODEL_PACKAGE_VERIFIED 4 assets`. A changed,
missing, or mismatched file fails safely before tests continue. The included
model and policies are **synthetic demonstration assets**, not evidence of
production accuracy or policy authority.

The Docker image preloads the pinned MiniLM revision during its build. Tag the
image by Git commit and record its registry digest when a separately approved
Render release is made. Render's ephemeral disk must not update the classifier
or FAISS index in place.

## Clean-clone verification

```powershell
git clone https://github.com/zideateam/procurepilot-ai-gmail.git
Set-Location procurepilot-ai-gmail\ai-service
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.lock
.\.venv\Scripts\python.exe -m ruff check .
.\.venv\Scripts\python.exe -m scripts.verify_model_package
.\.venv\Scripts\python.exe -m pytest -q

Set-Location ..\php-app
composer install
Copy-Item .env.example .env
php artisan test
vendor\bin\pint --test
```

For PHP test isolation, use the CI environment values in the workflow or a
local testing `.env`; do not copy real Gmail, OpenAI, Render, or database
credentials into a test file.

## Investigating a GitHub CI failure

1. On GitHub, open **Actions**, then the failed workflow and its red job.
2. Read the first failed command; later errors often result from it.
3. Reproduce only that command locally in the job's working directory.
4. If package verification fails, compare the changed file's SHA-256 value to
   `ai-service/artifacts/package_manifest.json`. Review both changes together;
   never weaken the verification.
5. If a Docker build cannot download dependencies or the pinned MiniLM model,
   treat it as an external availability issue. Do not add tokens to Docker,
   logs, GitHub Actions variables, or the repository.
6. If secret checking fails, revoke any real leaked credential, follow the
   approved removal process, and rotate the server-side secret. Do not print it
   in an issue or workflow log.

## Git commands (review first)

```powershell
git switch -c ci/phase-16
git add .github/workflows/ci.yml .gitignore ai-service docs/20_github_ci_and_model_packaging.md
git commit -m "ci: add reproducible checks and model asset verification"
git push --set-upstream procurepilot-ai-gmail ci/phase-16
# Create and review a pull request in GitHub, then merge after CI is green.
git switch main
git pull --ff-only procurepilot-ai-gmail main
git tag -a v0.16.0 -m "Phase 16 CI and model packaging"
git push procurepilot-ai-gmail v0.16.0
```

Only run the push/tag commands after explicit authorization. A GitHub PAT is
for a developer's Git operation only; it is never a Laravel-to-Render service
token. Render's GitHub connection, if later authorized, is configured on
Render separately.
