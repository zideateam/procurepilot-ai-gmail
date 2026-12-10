# Phase 08 classifier API boundary

## Allowed responsibility

FastAPI loads the original Phase 07 joblib model once at process startup. It
verifies the SHA-256 hash against `manifest.json` before serving requests. It
does not train per request, read Gmail, access OAuth tokens, call OpenAI, write
Laravel/MySQL business records, schedule polling, or approve anything.

## Authentication and request limits

`POST /v1/classify` requires the server-to-server
`X-ProcurePilot-Service-Key` header. The expected value exists only in
`AI_SERVICE_API_KEY`. If it is missing, classification is unavailable instead
of anonymously accessible. The input accepts one sanitized text field of 1 to
4,000 characters. FastAPI generates an internal request ID and logs only the
request ID, predicted category, and review flag—not the text or credentials.

The response contains category, model version, probabilities, confidence, a
confidence limitation statement, and `needs_review`. Empty content is rejected;
unknown vocabulary abstains with no category; low confidence requires review.
Missing, invalid, or hash-mismatched model artifacts produce a safe unavailable
state visible through `/ready` and a 503 classification response.

## Implemented Laravel-to-Render analysis contract

`POST /v1/analyze-procurement` accepts only structured extracted fields such
as department, supplier, currency, total, and line items. Extra fields,
including `raw_email`, attachments, Gmail identifiers, OAuth data, or OpenAI
data, are rejected by Pydantic. The endpoint runs the classifier and
authorization-scoped policy retrieval concurrently, then returns an advisory
classification and source-cited policy guidance. It does not write Laravel or
business records, approve a requisition, or issue a purchase order.

See [`22_api_reference.md`](22_api_reference.md) for the current request and
response examples.

## Actual Phase 08 demonstration

The actual saved Phase 07 artifact was loaded through FastAPI tests. The text
`purchase network switches and cables for the office` returned `IT Equipment`
with measured probability `0.22052521724826735` on 2026-12-07. This is one
reproducible model prediction, not a business-quality claim. The model remains
synthetic-only; see
[`08_classifier_evaluation.md`](08_classifier_evaluation.md).
