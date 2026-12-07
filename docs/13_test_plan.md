# Phase 14 synthetic test plan

All tests use synthetic fixtures, fake Gmail/OpenAI adapters, isolated test
databases, or local FastAPI artifacts. No personal mailbox or paid OpenAI API
is permitted.

| Area | Required synthetic cases |
| --- | --- |
| Gmail | label-only selection, duplicate retry, expired token/reconnect, stale Sync Now |
| Parsing | malformed PDF/XLSX, macro document, encrypted PDF, formulas, prompt injection |
| Extraction/workflow | unrelated email, invalid LLM response, conflict, FastAPI timeout/invalid response/retry exhaustion |
| Authorization | requester cannot approve, finance approver can decide, cross-tenant denial |
| Logging | no tokens, raw email, attachment bytes, or sender address in event context |
| FastAPI | invalid/missing service key, raw-email field rejection, policy authorization boundary |

Run focused checks with `php artisan test --filter=...`, `pytest -q`, and
`ruff check .`. Record actual pass/fail output; do not claim any unrun test.
