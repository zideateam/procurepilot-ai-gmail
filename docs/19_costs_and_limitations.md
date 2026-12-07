# Phase 18 Costs, Limitations and Unresolved Prerequisites

## Cost categories — obtain current quotations before approval

No provider price, invoice, token-use total, or hosting charge is recorded in
this repository. Use current provider/host information before spending money.

| Category | Decision or measurement needed |
| --- | --- |
| cPanel/PHP hosting | Confirm PHP/extensions, Composer/SSH, one-minute cron, durable queue worker, MySQL capacity, outgoing HTTPS, backups and document-root support. |
| Render | Select an instance only after measuring CPU/RAM for model/index loading; budget uptime, bandwidth and logs. Render is ML/RAG only. |
| Google/Gmail | Confirm OAuth consent configuration, test-user rules, restricted-scope verification/security-review implications and quota. |
| OpenAI | Estimate server-side extraction tokens from approved synthetic/staging measurements, then approve billing/privacy settings separately. |
| Storage/backups | Budget encrypted private attachments/evidence, MySQL backups, restore testing and retention/deletion work. |
| Operations | Allocate monitoring, alerting, incident response, model-release and secret-rotation effort. |

## Measured evidence versus planning estimates

| Area | Current evidence | Limitation |
| --- | --- | --- |
| Classifier | Synthetic held-out accuracy 0.5833 and macro F1 0.5333 on 12 rows | Too small and synthetic for business-quality claims. |
| Policy RAG | Fictional-corpus Recall@3 1.0000, MRR@3 0.9750, citation correctness@3 1.0000 | Deliberately aligned fictional corpus, not a private-policy evaluation. |
| JMeter | 2 synthetic local samples, 0 errors, average 749 ms | Not a multi-user or percentile/resource study. |
| Hardware | CPU/RAM/GPU/disk planning estimates in `docs/12_cpu_gpu_ram_requirements.md` | No measured CPU, RAM, GPU, disk or Render memory result. |
| CI/deployment | Local Python validation passed in Phase 18 | Earlier observed GitHub Actions Python package-hash failure is unresolved; no green remote CI/deployment evidence. |

## Non-negotiable limitations and safety controls

- The `ProcurePilot/Incoming` label is an application filter, not an OAuth
  scope boundary. The restricted `gmail.readonly` permission can technically
  access more mailbox content than the label. Obtain informed consent and any
  required Google verification before public use.
- No personal Gmail, paid OpenAI request, Render deployment, cPanel deployment
  or production backup/restore is evidenced in this project audit.
- Render has ephemeral disk. Classifier and FAISS artifacts must be packaged,
  hash-verified, immutable release assets; never mutable service-disk state.
- Shared cPanel restrictions can prevent a persistent worker or reliable
  five-minute end-to-end sync. Do not claim the schedule works until confirmed
  on the chosen host.
- PDFs are supported only where safe text extraction is practical; scanned-PDF
  OCR is out of scope. Legacy XLS support is limited to the verified parser and
  target-host compatibility still needs confirmation.
- LLM, classifier and RAG results are advisory. PHP validates schemas,
  arithmetic, source traceability, tenant/role rules and business policy; an
  authorized human makes the final approval. No automatic PO exists.

## Outstanding release gates

1. Repair/re-run GitHub CI until the model package verifier is green remotely.
2. Resolve the local PHP `vendor/autoload.php` readability problem and rerun
   Laravel PHPUnit.
3. Confirm cPanel prerequisites and queue/cron limitations with the host.
4. Approve retention, backups, restore objectives, incident contacts and costs.
5. Obtain separate written approval before OAuth, Gmail access, OpenAI billing,
   Render deployment, cPanel deployment, or real data use.
