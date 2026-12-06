# Safe email and attachment parsing (Phase 05)

## PHP-only boundary

Laravel/PHP parses MIME bodies and attachments. Render FastAPI receives nothing
from this parser in Phase 05, and no LLM is called. Email text, quoted text,
attachment text, and prompt-like instructions are untrusted evidence only;
they cannot approve, send, write records, call tools, or change parser limits.

## Supported input and evidence

`SafeEmailIngestionService` accepts a raw MIME message and produces a
PHP-validated `EvidenceBundle` version `1.0`. It handles nested MIME and
plain-text/HTML alternatives, retaining bounded plain text and HTML-derived
text separately. Evidence sources always include the Gmail message ID and MIME
part. Attachments additionally include filename and SHA-256; PDF evidence adds
page number, and spreadsheet evidence adds sheet and cell coordinate.

`GmailAttachmentDownloader` is the PHP-only bridge for a future worker: it
asks the existing PHP Gmail adapter for one known Gmail attachment ID, decodes
it with a 10 MB limit, and returns the Gmail ID, MIME part, attachment ID and
hash. It does not list messages, bypass label filtering, or contact Gmail by
itself. Phase 05 did not invoke it against a real account.

| Type | PHP library | Safe behavior |
| --- | --- | --- |
| MIME / `.eml` | `zbateson/mail-mime-parser` | Reads nested parts and alternatives; no IMAP or Gmail access. |
| PDF | `smalot/pdfparser` | Text-only extraction. Encrypted, malformed, scanned/no-text PDFs are rejected. OCR is excluded. |
| XLSX / XLS | `phpoffice/phpspreadsheet` | Read-data-only mode; macros rejected; formulas are never calculated or emitted. |
| TXT | PHP `mbstring` | Detects a small approved encoding list and normalizes to UTF-8. |
| DOCX | `phpoffice/phpword` | Reads document text after ZIP/container safety checks. Macro-enabled DOCM is rejected. |

Legacy XLS is parsed only through PhpSpreadsheet's verified `Xls` reader. It
has no macro execution path in this application, but it remains lower fidelity
than modern XLSX and should be validated against the target cPanel PHP build
before production use.

## Hard limits and exclusions

- Raw email: 5 MB; each attachment: 10 MB; all attachments: 20 MB.
- Maximum 60 MIME parts, 100 KB normalized text per item, 40 PDF pages,
  10 spreadsheet sheets, 1,000 rows and 50 columns per sheet.
- Office ZIP containers: at most 200 entries, 30 MB uncompressed, and a
  maximum 50:1 entry compression ratio. Required package files are checked.
- Filename extension and magic signature must agree. Empty attachments,
  macro-enabled Office files, encrypted PDFs, malformed containers, ZIP bombs,
  and scanned/no-text PDFs are rejected with a safe code.

The parser does not execute macros, formulas, JavaScript, shell commands,
embedded content, or links. It does not do OCR, password recovery, image
analysis, malware scanning, or automatic business decisions. Temporary parser
files are deleted after each extraction attempt.

## Compatibility verified locally

The development XAMPP PHP 8.3.37 CLI has `zip`, `xml`, `dom`, `SimpleXML`,
`xmlreader`, `xmlwriter`, `mbstring`, `fileinfo`, and `gd` enabled. Composer
locked: Mail MIME Parser 3.0.10, PDFParser 2.14.0, PhpSpreadsheet 5.12.0, and
PHPWord 1.4.0. cPanel compatibility is still a deployment prerequisite: its
PHP version and these extensions must be checked before enabling parser jobs.
