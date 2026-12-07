# Phase 18 Final Assignment Evidence Matrix

> **Audit date: 7 December 2026.** This matrix maps each assignment criterion
> to a repository path, a reproducible command where applicable, and either
> actual evidence or an explicit limitation. It does not authorize any external
> action.

| Assignment criterion | Repository evidence | Reproduction / inspection command | Honest evidence status |
| --- | --- | --- | --- |
| Real-life problem and requirements | `docs/01_problem_statement.md`, `docs/02_frs.md` | `Get-Content docs\01_problem_statement.md; Get-Content docs\02_frs.md` | Documented. Functional acceptance remains synthetic unless separately recorded. |
| PHP-first architecture and trust boundaries | `docs/03_architecture.md`, `AGENTS.md` | `Get-Content docs\03_architecture.md` | Documented; no live cross-server deployment claimed. |
| Gmail OAuth, label privacy and five-minute sync | `docs/04_gmail_oauth_and_privacy.md`, `docs/05_gmail_sync_design.md`, `php-app/routes/console.php`, `php-app/tests/Feature/GmailOAuthTest.php`, `GmailSyncServiceTest.php` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=Gmail` | Implementation/tests exist; today’s full Laravel run is blocked by PHP readability of `vendor/autoload.php`. No personal Gmail account was connected. |
| Safe email/document parsing | `docs/07_safe_parser_capabilities.md`, `php-app/tests/Feature/SafeEmailIngestionServiceTest.php` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=SafeEmailIngestionServiceTest` | Synthetic parser coverage exists; command is presently blocked by the local PHP readability issue. |
| Direct PHP OpenAI extraction | `docs/08_openai_extraction_boundary.md`, `php-app/app/Services/Extraction/` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=ProcurementExtractionServiceTest` | Fake/offline boundary exists; no paid OpenAI call was made in this audit. |
| Original classifier and evaluation | `ai-service/ml/`, `ai-service/artifacts/evaluation.json`, `docs/08_classifier_evaluation.md` | `cd ai-service; .\.venv\Scripts\python.exe -m ml.evaluate --artifacts artifacts` | Real local synthetic evaluation documented: held-out accuracy 0.5833, macro F1 0.5333 on 12 rows. Not real-world accuracy. |
| Pretrained MiniLM + FAISS policy RAG | `ai-service/rag/`, `ai-service/policy_artifacts/evaluation.json`, `docs/09_rag_evaluation.md` | `cd ai-service; .\.venv\Scripts\python.exe -m rag.evaluate_policy_retrieval --artifacts policy_artifacts --questions data\policy_questions.json --output policy_artifacts\evaluation.json` | Real local fictional-corpus evaluation documented: Recall@3 1.0000, MRR@3 0.9750, citation correctness@3 1.0000. Not real-policy quality. |
| Laravel-to-Render security boundary | `docs/09_classifier_api_boundary.md`, `docs/10_api_contracts.md`, `php-app/tests/Feature/ProcurementWorkflowTest.php` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=ProcurementWorkflowTest` | Contract/test source exists; no Render request was made in this audit, and the Laravel command is blocked locally. |
| Business rules and human approval | `docs/11_hybrid_workflow.md`, `php-app/tests/Feature/ProcurementBusinessServiceTest.php`, `ProcurementReviewUiTest.php` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=ProcurementBusinessServiceTest` | Source and synthetic tests exist; no automatic approval or PO issuance is claimed. Current Laravel test blocker applies. |
| Security, privacy and safe logs | `docs/11_security_threat_model.md`, `php-app/app/Support/SafeStructuredLogger.php`, `SafeStructuredLoggerTest.php` | `cd php-app; C:\xampp\php\php.exe artisan test --filter=SafeStructuredLoggerTest` | Historical focused test is documented; current full Laravel execution is blocked. No sanitized production log sample is submitted. |
| Docker Compose | `docker-compose.yml`, `docs/15_docker_local_setup.md`, both Dockerfiles | `docker compose config` | Configuration was previously recorded as passing. Docker image build/container run is not evidenced in this audit because the Docker Linux engine was not running. |
| JMeter/load evidence | `tests/load/procurepilot_gmail.jmx`, `docs/14_jmeter_load_report.md` | `jmeter -n -t tests\load\procurepilot_gmail.jmx -Jhost=localhost -Jport=8000 -l tests\load\results.jtl -e -o tests\load\report` | One synthetic 2-sample local smoke run is recorded: 0 errors, average 749 ms. Multi-user percentiles and resource measurements are not measured. |
| CPU/RAM/GPU and costs | `docs/12_cpu_gpu_ram_requirements.md`, `docs/19_costs_and_limitations.md` | `Get-Content docs\12_cpu_gpu_ram_requirements.md; Get-Content docs\19_costs_and_limitations.md` | Planning estimates only; no provider prices or hardware measurements invented. |
| CI, model package and Git evidence | `.github/workflows/ci.yml`, `docs/20_github_ci_and_model_packaging.md`, `ai-service/scripts/verify_model_package.py` | `cd ai-service; .\.venv\Scripts\python.exe -m scripts.verify_model_package` | Current local verifier passed in this audit. Earlier observed GitHub Actions Python failure (`model_package_asset_hash_mismatch`) remains a deployment blocker until a green remote run is recorded. |
| Render/cPanel deployment and recovery | `docs/16_render_cpanel_deployment.md`, `docs/17_operations_and_recovery.md` | `Get-Content docs\16_render_cpanel_deployment.md; Get-Content docs\17_operations_and_recovery.md` | Planning only. cPanel prerequisites/costs and explicit owner approval are still required. |
| AI disclosure and teacher demonstration | `AI_USAGE.md`, `docs/18_demo_and_viva.md` | `Get-Content AI_USAGE.md; Get-Content docs\18_demo_and_viva.md` | Complete presentation script and disclosure; screenshots/live demonstration evidence are not yet tracked. |

## Audit commands actually run on 7 December 2026

```powershell
# From repository root
.\ai-service\.venv\Scripts\python.exe -m ruff check .
Set-Location ai-service
.\.venv\Scripts\python.exe -m scripts.verify_model_package
.\.venv\Scripts\python.exe -m pytest -q

Set-Location ..\php-app
C:\xampp\php\php.exe .\vendor\bin\pint --test
C:\xampp\php\php.exe artisan test
```

Actual outcome: Ruff passed; model package verification reported
`MODEL_PACKAGE_VERIFIED 4 assets`; Python pytest reported **18 passed** with
57 dependency deprecation warnings; Laravel Pint passed. Laravel PHPUnit did
not start because PHP reported `vendor/autoload.php` was not readable even
though the file exists. This is an environment blocker, not a passing test.

## Evidence not available

No tracked screenshot/recording directory was found. No live Gmail OAuth,
personal-mail read, paid OpenAI request, Render deployment, cPanel deployment,
production backup/restore, full Docker build, or multi-user JMeter study is
claimed. Prepare only synthetic screenshots after running the stated command
and label each with date, command, fixture and outcome.
