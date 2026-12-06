# PHP-First Architecture

## Ownership rule

Laravel/PHP on cPanel owns Gmail OAuth, label filtering, scheduled/manual sync,
safe MIME and document parsing, direct OpenAI intent/extraction, workflow state,
MySQL business records, authorization and human approval. Render FastAPI owns
only the trained category classifier and MiniLM + FAISS policy RAG. It never
reads Gmail, calls the extraction LLM, retains OAuth credentials, writes business
records, or schedules polling.

## End-to-end workflow

```mermaid
flowchart TD
  G[Personal Gmail\nOnly ProcurePilot/Incoming label] -->|OAuth + label ID| L[Laravel on cPanel]
  L --> S[Scheduled 5-minute sync\nor Sync Now]
  S --> P[PHP MIME and safe attachment parsing]
  P --> O[PHP direct OpenAI\nintent + schema extraction]
  O --> D{Qualifying procurement?}
  D -->|No/uncertain| Q[Ignored or human review]
  D -->|Yes| R[Sanitized structured JSON]
  R --> F[Render FastAPI\nclassifier + policy RAG]
  F --> B[Laravel deterministic business validation]
  B --> M[(Laravel/MySQL)]
  B --> H[Human review and authorized approval]
```

## PHP-to-Gmail boundary

```mermaid
sequenceDiagram
  participant Owner as Mailbox owner
  participant Gmail as Gmail API
  participant PHP as Laravel/PHP on cPanel
  Owner->>PHP: Initiates OAuth and configures approved label
  PHP->>Gmail: OAuth authorization-code flow
  Gmail-->>PHP: Token response; store refresh token encrypted
  PHP->>Gmail: List messages filtered by stored label ID
  Gmail-->>PHP: Labelled message metadata and permitted content
  PHP->>PHP: Idempotent ingestion, bounded retry and source traceability
```

Gmail credentials and raw mailbox content remain on the PHP side. The restricted
`gmail.readonly` scope may have wider technical reach than the label filter, so
the privacy disclosure must say so. No Gmail connection is made in Phase 00.

## PHP-to-OpenAI boundary

```mermaid
sequenceDiagram
  participant PHP as Laravel/PHP
  participant Parse as Parsed evidence bundle
  participant OpenAI as OpenAI API
  PHP->>Parse: Sanitize, minimize and retain source mapping
  PHP->>OpenAI: Minimum extraction input over HTTPS
  OpenAI-->>PHP: Structured intent/extraction response
  PHP->>PHP: Validate JSON schema, arithmetic and provenance
  Note over PHP: No model output may approve, write records, or invoke arbitrary tools
```

The OpenAI key is server-side only. PHP must minimize personal data, omit
unnecessary headers and quoted threads, and never trust instructions embedded in
email or attached text. This is a planned boundary, not proof of an API call.

## PHP-to-Render boundary

```mermaid
sequenceDiagram
  participant PHP as Laravel/PHP
  participant Render as Render FastAPI
  PHP->>PHP: Complete LLM-first intent/extraction gate
  PHP->>Render: Authenticated HTTPS, sanitized fields + request ID
  par ML
    Render->>Render: TF-IDF + Logistic Regression classification
  and RAG
    Render->>Render: MiniLM + FAISS policy retrieval
  end
  Render-->>PHP: Category, model version, cited policy passages or abstention
  PHP->>PHP: Validate response and reconcile evidence
```

Render receives no OAuth token, OpenAI key, raw email body, full attachment,
private sender address, or Gmail history. Laravel remains the only authority for
business writes and approval.

## Trust boundaries and business validation

```mermaid
flowchart LR
  subgraph U[Untrusted inputs]
    E[Email body and attachments]
    PD[Policy documents]
    LLM[LLM output]
  end
  subgraph PHP[Trusted application boundary: Laravel/PHP]
    SP[Safe parser and limits]
    SV[Schema/provenance validation]
    BR[Arithmetic, supplier, budget, duplicate, tenant and role checks]
    DB[(MySQL records and audit)]
  end
  subgraph AI[Limited AI boundary: Render]
    CL[Trained classifier]
    RAG[Pretrained MiniLM + FAISS]
  end
  E --> SP --> SV
  PD --> RAG
  SV -->|sanitized fields only| CL
  SV -->|scoped policy question only| RAG
  CL --> BR
  RAG --> BR
  LLM --> SV
  BR --> DB
  BR --> HA[Authorized human approval]
```

Input text cannot change authority. PHP validates model outputs, uses durable
states and idempotency, and requires a human final decision. Cross-document
amount conflicts become review tasks. No automatic approval or purchase-order
issuance exists in the MVP.

## Explicit exclusions

The MVP excludes mailbox-wide scanning, Gmail send/delete, OCR for scanned PDFs,
unattended approval, automatic PO issuance, multi-tenant public onboarding,
complex real-time infrastructure, and large-scale LLM fine-tuning.
