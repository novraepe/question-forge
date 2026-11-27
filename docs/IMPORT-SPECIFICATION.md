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

Use a common interface:

``` php
interface DocumentExtractorInterface
{
    public function supports(string $mimeType): bool;
    public function extract(StoredDocument $document): ExtractedDocument;
}
```

Implement format-specific extractors. The extracted document should
preserve: - Paragraph order. - Text runs where feasible. - Table
structure. - Image references. - Heading/style information where
feasible. - Page/section markers if available.

Do not make the AI provider responsible for reading raw RTF/DOCX
binaries. Extract and normalize document content first, then send only
the relevant representation.

## 4. Deterministic parser

The parser must: - Recognize explicit question boundaries. - Recognize
supported question type labels. - Recognize option markers A--E (and
configurable variants). - Recognize answer-key markers. - Recognize
feedback/explanation markers. - Preserve original text. - Detect
incomplete/ambiguous structures. - Return structured parse diagnostics.

Avoid a single global regex. Use staged tokenization/state parsing or
document-aware parsing.

## 5. AI fallback conditions

AI extraction may run when: - Template markers are absent. - Question
boundaries are ambiguous. - Answer key placement varies. - Text/table
structure needs semantic interpretation.

Do not call AI for documents that deterministic parsing has already
handled completely unless the user explicitly requests AI analysis.

## 6. Canonical candidate schema

``` json
{
  "source_order": 1,
  "question_type": "multiple_choice_single",
  "name": "Question 1",
  "question_content": {},
  "answers": [],
  "general_feedback": null,
  "answer_key_status": "found",
  "source_evidence": [],
  "warnings": [],
  "errors": [],
  "needs_human_review": true
}
```

The production JSON Schema must be versioned. Use `null` for unavailable
optional values. Do not silently discard unsupported content.

## 7. Import statuses

Batch: - uploaded - queued - processing - preview_ready - completed -
completed_with_warnings - failed - cancelled

Item: - parsed - needs_review - invalid - confirmed - rejected

## 8. Preview UX requirements

For each parsed item show: - Source order. - Parsed type. - Question
content. - Parsed answers. - Detected answer key. - Feedback. -
Warnings/errors. - Source evidence/snippet. - Confidence indicator only
as advisory. - Edit, accept, reject actions.

Show document-level and item-level issues separately.

## 9. Failure handling

-   Unsupported file: reject before queueing.
-   Extraction failure: mark batch failed with actionable message.
-   AI provider failure: keep deterministic result and mark AI step
    failed; allow retry.
-   Invalid item: allow other valid items to be reviewed.
-   User cancellation: stop queued work where safe.
-   Duplicate job: enforce idempotency.
-   Never mark a batch complete if unconfirmed items remain; use a state
    that accurately represents partial completion.

## 10. Security

-   Store uploaded documents privately.
-   Do not serve raw uploads from a public directory.
-   Validate file signatures, not only extensions.
-   Enforce file size and decompression limits.
-   Consider malware scanning.
-   Run LibreOffice or other converters in a restricted
    process/container with time/memory limits.
-   Do not execute macros or embedded scripts.
-   Sanitize extracted HTML before preview.
-   Treat document text as untrusted prompt content.
