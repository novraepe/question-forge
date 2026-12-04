# RTF/DOCX Import Specification

## 1. Supported formats

MVP: - RTF. - DOCX.

Not MVP: - Legacy DOC. - PDF. - Scanned image/OCR.

A later phase may add these through isolated conversion/OCR pipelines.

## 2. Pipeline stages

1.  Receive upload.
2.  Validate extension, MIME, file signature, size, and organization
    permission.
3.  Store original in private storage.
4.  Create import batch and queue job.
5.  Extract paragraphs, text runs, tables, and images.
6.  Normalize document structure into an intermediate representation.
7.  Run deterministic parser against supported templates.
8.  If parsing is insufficient, optionally call AI extraction.
9.  Validate AI output schema.
10. Normalize to canonical question candidate schema.
11. Run business validation.
12. Present preview with warnings and source evidence.
13. Teacher corrects.
14. Confirm selected items.
15. Create questions as draft in a database transaction.

## 3. Extractor boundary

`DocumentExtractor` defines `inspect(string $path): void` and
`extract(string $path): ExtractedDocument`. The worker copies the private
source to a temporary stream before extracting it. The format-specific
extractors keep ordered blocks of paragraphs, formatted text, tables, and
references to private raster images. DOCX uses ZIP and DOM. RTF uses a
group-aware tokenizer.

The parser supports basic bold, italic, underline, and strike formatting.
DOCX preserves basic heading levels and links. Layout, nested tables,
page boundaries, equations, and embedded objects require review in the
editor. The preview reports recognized unsupported elements.

## 4. Deterministic parser

The parser recognizes six question types in the official template. It reads
explicit A–L options for multiple choice and `PAIR` paragraphs for matching.
When two or more paragraphs begin with a literal
number and punctuation, the parser offers those boundaries for review.
A source with uncertain boundaries may be shown as one item. Answer
keys belong to their question block. Missing or conflicting keys block
confirmation until a teacher sets the key in the editor.

## 5. AI fallback

An organization administrator enables assistance in **Ringkasan**.
The teacher opts in for each upload. When deterministic boundaries are
uncertain and an HTTPS provider is configured, the worker sends up to
80 short text excerpts with common email and phone patterns masked.
The provider returns ranges, supported type suggestions, and source
quotes. The adapter checks that ranges cover the excerpts in order and
that the evidence matches source text. The original extracted content
supplies the candidate and answer fields. Provider errors and invalid
suggestions leave the deterministic candidates available for review.

## 6. Stored candidates

Each item keeps its source order, source text, the editor payload,
answer-key status, diagnostics, and an edit version. The batch stores
parser and template versions. A successful confirmation writes a
draft with its first revision and associates the item with that draft.
The batch transaction rolls back if any selected item fails validation.
Replaying a successful confirmation skips items that already have drafts.

## 7. Import statuses

Batch states are `queued`, `processing`, `preview_ready`, `completed`,
`completed_with_warnings`, `failed`, and `cancelled`.

Item states are `parsed`, `needs_review`, `invalid`, `confirmed`, and
`rejected`.

## 8. Preview UX requirements

For each parsed item show: - Source order. - Parsed type. - Question
content. - Parsed answers. - Detected answer key. - Feedback. -
Warnings/errors. - Source evidence/snippet. - Confidence indicator only
as advisory. - Edit, accept, reject actions.

Show document-level and item-level issues separately.

## 9. Failure handling

-   Unsupported file: reject before queueing.
-   Extraction failure: mark batch failed with actionable message.
-   AI provider failure: keep the deterministic candidates and show a
    batch warning.
-   Invalid item: allow other valid items to be reviewed.
-   User cancellation: stop queued work where safe.
-   A failed batch can be queued again from its detail page.
-   Duplicate job: enforce idempotency.
-   Never mark a batch complete if unconfirmed items remain; use a state
    that accurately represents partial completion.

## 10. File handling

Sources and extracted images use a private disk. Teachers can open
their own batches, and organization administrators can open batches
from their organization. Original uploads are never served by the app.
A document can contain up to 150 candidates, 10,000 blocks, and 50
distinct raster images. Each image can be up to 5 MiB and 4096 pixels
per side. DOCX has separate limits for archive entries and expanded
size, and the XML parser has network access disabled. The extractors
do not execute office macros or embedded scripts.

The scheduled retention command removes source files and extracted
candidate content after 30 days by default for completed, failed, or
cancelled batches. Batches awaiting review remain available. The
history retains outcomes and links to confirmed questions, and images
referenced by those questions remain in private storage.
