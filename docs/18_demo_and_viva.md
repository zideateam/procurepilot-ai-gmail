# Demo Plan and Viva Guide

## Demonstration boundary

Phase 00 creates this plan only. The eventual demonstration must use synthetic
`.eml` fixtures, fictional quotations and demo accounts unless the mailbox owner
separately authorizes a configured live Gmail demonstration. Do not claim that
Gmail, OpenAI, Render, models or deployment have been exercised yet.

## Six safe demo scenarios

| Scenario | Synthetic input | Expected demonstration outcome |
| --- | --- | --- |
| Email body only | Labelled message requesting four laptops, estimated BDT 300,000. | Reviewable draft with source reference, category suggestion, policy citations and human approval pending. |
| Excel quotation | Labelled request with an XLSX quotation. | Itemized lines and checked totals with sheet/cell evidence. |
| PDF quotation | Labelled request with an extractable PDF quotation. | Supplier/items and PDF page evidence; no OCR claim. |
| Conflicting totals | Body says BDT 300,000; PDF says BDT 340,000. | Conflict flag and review task; neither value is silently selected. |
| Unrelated labelled email | A labelled social or administrative message. | LLM intent gate results in ignored/review state, never a purchase draft. |
| Wrong-role approval | Reviewer attempts approval; finance approver then reviews. | Reviewer is denied; authorized finance role can make the final recorded decision. |

## Additional negative-test checklist

- Unlabelled personal email is not imported.
- Expired OAuth reaches a reconnect state.
- Replaying a Gmail message does not create a second draft.
- Malformed PDF/XLSX is safely rejected or quarantined.
- Insufficient budget is blocked or sent to review.
- A user from another company cannot view the record or policy evidence.
- Prompt-injection text cannot cause approval, tool use, external calls or writes.

## Suggested 5–7 minute viva sequence

1. Explain the business problem and the five actor roles (45 seconds).
2. Show the PHP-first diagram and explain that Laravel owns Gmail, OpenAI,
   business records and approvals; Render handles only ML/RAG (60 seconds).
3. Run the body-only and Excel scenarios with synthetic evidence (90 seconds).
4. Show the conflict and unrelated-email safety outcomes (75 seconds).
5. Demonstrate role separation and state that human approval is final (60 seconds).
6. Explain privacy: label-only application filtering, restricted Gmail scope,
   data minimization and no raw mailbox content sent to Render (45 seconds).
7. State honest limitations, actual test evidence and any blockers (45 seconds).

## Presenter evidence checklist

Before any future demo, prepare screenshots or recordings of real test results,
fixture names, exact commands, logs with redaction, model version/evaluation
evidence, and approval audit records. Clearly label anything not run as
`NOT MEASURED` or `NOT IMPLEMENTED`.
