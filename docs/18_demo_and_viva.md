# Phase 18 Demonstration and 5–7 Minute Viva Guide

## Demonstration safety boundary

Use synthetic `.eml` fixtures, fictional quotations, synthetic policy files and
demo accounts. Do not show personal Gmail, real supplier data, OAuth tokens,
OpenAI keys or browser developer tools containing secrets. A live Gmail demo is
optional and requires a separate explicit owner approval, configured Google
OAuth, accepted restricted-scope privacy risk, and a verified deployment.

## What can be demonstrated honestly today

| Item | Evidence | What to say |
| --- | --- | --- |
| Architecture | `docs/03_architecture.md` | Laravel/PHP owns Gmail, parsing, OpenAI extraction, MySQL and approval. Render is ML/RAG only. |
| Original classifier | `docs/08_classifier_evaluation.md` | It is TF-IDF + Logistic Regression trained on 48 synthetic rows; held-out macro F1 is 0.5333 on 12 synthetic rows, not production accuracy. |
| RAG | `docs/09_rag_evaluation.md` | MiniLM is pretrained; FAISS searches seven fictional policies and returns citations or abstains. |
| Python test evidence | `docs/21_final_evidence_matrix.md` | Ruff, package verification and 18 pytest tests passed locally on 7 December 2026. |
| JMeter smoke evidence | `docs/14_jmeter_load_report.md` | Two synthetic local samples had zero errors; this is not a load study. |
| Deployment plan | `docs/16_render_cpanel_deployment.md` | No deployment occurred; cPanel, costs, CI and OAuth approval remain prerequisites. |

The Laravel suite must not be presented as freshly passing in this audit: Pint
passed, but PHPUnit was blocked because PHP could not read `vendor/autoload.php`.

## Six synthetic scenarios

| Scenario | Input | Expected safe outcome |
| --- | --- | --- |
| Body-only request | Four laptops, estimated BDT 300,000 | Reviewable draft with source mapping; human approval still pending. |
| XLSX quotation | Synthetic labelled request with quotation | Item lines/totals and source evidence; formulas are not executed. |
| Extractable PDF | Synthetic supplier quote | Supplier/items with page evidence; no OCR claim. |
| Conflicting totals | Body BDT 300,000; PDF BDT 340,000 | Traceable conflict/review task; no silent selection. |
| Unrelated labelled email | Social/administrative fixture | Ignored or review state; never a procurement draft. |
| Wrong-role approval | Reviewer attempts final decision | Denied; only authorized finance role can record a human decision. |

## Suggested 5–7 minute script

1. **Problem (40 seconds):** Explain that procurement requests arrive in an
   inbox with inconsistent text/attachments and require traceability, not
   automatic purchasing.
2. **Architecture (60 seconds):** Show `docs/03_architecture.md`. State the
   PHP-first ownership boundary and three separate AI roles: direct PHP OpenAI
   extraction, original classifier, and pretrained MiniLM/FAISS retrieval.
3. **Evidence (70 seconds):** Show `docs/08_classifier_evaluation.md`,
   `docs/09_rag_evaluation.md`, and the Phase 18 evidence matrix. Explain the
   synthetic dataset/corpus limitations.
4. **Safe workflow (90 seconds):** Use synthetic fixtures to describe the
   body-only, XLSX and conflicting-total paths. Emphasize validation, durable
   state, citations, tenant rules and mandatory human approval.
5. **Security and privacy (50 seconds):** Explain label-only filtering,
   restricted `gmail.readonly` scope, data minimization and no raw email sent to
   Render. Show `docs/11_security_threat_model.md`.
6. **Testing and limits (50 seconds):** Show the Python test result and
   JMeter smoke report. State the blocked Laravel test and missing live/deploy
   evidence plainly.
7. **Handoff (30 seconds):** Show the Render/cPanel plan and request separate
   authorization before OAuth, paid API, Render or cPanel activity.

## Presenter checklist

- [ ] Show only synthetic data and redacted logs.
- [ ] State that no purchase order is issued automatically.
- [ ] Use exact measured metrics; never replace them with an estimate.
- [ ] Label all missing screenshots, live results, hardware metrics and
  deployments as `NOT AVAILABLE` or `NOT MEASURED`.
- [ ] Keep `AI_USAGE.md` visible when explaining AI assistance and runtime AI.
