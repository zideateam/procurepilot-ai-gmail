# AI Usage Disclosure

## Purpose

This document distinguishes AI assistance used to **build** ProcurePilot from
AI capabilities used **by the running application**. It is an honest disclosure
for the academic/portfolio demonstration, not evidence that an AI output was
automatically accepted or deployed.

## AI used to build the project

| Assistant | How it was used | Review and evidence |
| --- | --- | --- |
| Codex | Repository exploration, code and documentation drafting, test-command assistance, security-boundary review, and this evidence pack. | Changes are visible in Git history/diffs and were checked with the documented offline commands. The repository alone cannot prove a human line-by-line review; the owner should review each proposed commit before release. |
| ChatGPT | No separate ChatGPT usage record is available in this repository. | If a separate ChatGPT conversation materially contributed code, text, data or design, the owner must add its purpose and reviewed files before submitting. |

AI-generated suggestions were treated as drafts. They must not be accepted as
proof of a successful deployment, Gmail action, OpenAI request, or performance
measurement. Credentials, mailbox content and private procurement records must
never be shared with an assistant or placed in prompts/logs.

## AI used by the running system

| Role | Technology | Owner and limitations |
| --- | --- | --- |
| Intent screening and structured extraction | Configured OpenAI API, called directly by Laravel/PHP over HTTPS | Server-side only, schema-validated and advisory. It is not called in the offline synthetic tests unless explicitly configured/approved. It cannot approve, issue a PO, execute tools or bypass PHP checks. |
| Category suggestion | Project-trained scikit-learn TF-IDF word/bi-gram + Logistic Regression model | The committed result is based on 48 synthetic rows and a 12-row held-out set. It is an original project model, but not evidence of real-world accuracy. |
| Policy retrieval | Pretrained `paraphrase-multilingual-MiniLM-L12-v2` plus FAISS | MiniLM is pretrained by its publisher, not trained by this project. The seven policy documents are fictional; results are advisory, authorization-scoped and may abstain. |

Laravel remains the authority for Gmail OAuth, parsing, tenant/role checks,
database writes, deterministic business rules and final human approval. Render
FastAPI must never access Gmail, OpenAI, OAuth tokens or the business database.

## Review checklist before submission or release

- [ ] Review `git diff` and the relevant tests before accepting each AI-assisted change.
- [ ] Check that no token, password, raw email, attachment or personal record is in Git, screenshots or logs.
- [ ] Use only synthetic fixtures in demonstrations unless separate written live-data approval exists.
- [ ] State the measured model/RAG results and their synthetic-data limitations exactly as documented.
- [ ] Do not claim deployment, Gmail OAuth, paid OpenAI use, or a screenshot result unless it was actually run and recorded.
