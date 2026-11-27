# Application Workflows

## 1. Manual question authoring

``` mermaid
flowchart TD
  A[Login] --> B[Select Organization]
  B --> C[Select Subject and Category]
  C --> D[Create Question]
  D --> E[Choose Question Type]
  E --> F[Write Question Content]
  F --> G[Configure Answers]
  G --> H[Configure Marks and Feedback]
  H --> I[Run Validation]
  I --> J{Valid?}
  J -->|No| F
  J -->|Yes| K[Preview]
  K --> L[Save Draft]
  L --> M[Submit for Review or Approve]
```

Rules: - Autosave may be added, but must not silently mark a question
approved. - Server-side validation is authoritative. - Preview should
use the same rendering/sanitization path as the question display. - A
question must not be exported if it fails export preflight validation.

## 2. Document import

``` mermaid
flowchart TD
  A[Upload RTF/DOCX] --> B[Validate File]
  B --> C[Store Original Privately]
  C --> D[Create Import Batch]
  D --> E[Queue Extraction]
  E --> F[Extract Text, Tables, Images]
  F --> G[Deterministic Parser]
  G --> H{Sufficient Structure?}
  H -->|Yes| J[Normalize]
  H -->|No| I[AI Extraction]
  I --> J
  J --> K[Schema and Business Validation]
  K --> L[Import Preview]
  L --> M[Teacher Corrects]
  M --> N[Confirm Selected Items]
  N --> O[Create Questions as Draft]
```

Rules: - A failed item must not block valid items unless the batch-level
operation explicitly requires all-or-nothing behavior. - Confirmation
should be transactional per selected set. - Reprocessing must not create
duplicates; use idempotency keys or import item state. - Keep source
order for traceability. - Missing answer key is a warning/error state,
never an invitation for AI to guess.

## 3. AI generation

Inputs: - Subject and grade. - Topic. - Learning objectives. - Type. -
Bloom level. - Difficulty. - Quantity. - Language. - Optional reference
material. - Additional constraints.

The teacher opens **Asisten AI** to generate questions or starts from a
question detail page to get targeted suggestions. The request consumes
quota and queues work. The assistant page polls for a result. Generated
or suggested content opens in the question editor for corrections and
explicit saving as a new draft. Analysis findings stay on the job page.

## 4. Review workflow

``` mermaid
stateDiagram-v2
  [*] --> draft
  draft --> submitted
  submitted --> in_review
  in_review --> approved
  in_review --> revision_requested
  revision_requested --> draft
  approved --> draft: controlled edit creates new revision
  approved --> archived
```

Every transition records actor, old state, new state, timestamp, and
optional comment. Enforce transitions in a domain service, not only in
UI.

Review is required by default. Organization administrators may enable
direct approval for drafts. Only the assigned reviewer can comment or
decide an active review. An administrator may reassign it. Editing an
approved question or restoring a prior revision saves a new draft version.
Restoring from the archive also returns the question to draft. Restoring a
revision clears subject, category, or tag assignments that no longer exist.
Teachers who receive a share can read and duplicate the current question.

## 5. Moodle XML export

1.  User selects questions/category/filter.
2.  Backend verifies organization scope and export permission.
3.  Export job is created.
4.  Preflight validation checks type, content, answers, marks, and
    media.
5.  Exporter maps canonical questions to Moodle XML.
6.  Media is packaged using Moodle XML embedded-file conventions.
7.  XML is parsed/validated.
8.  Artifact is stored privately.
9.  User downloads it.
10. User imports it to Moodle staging/production and verifies output.

## 6. Error and retry behavior

-   Validation errors are not automatically retried.
-   Transient provider/network errors may be retried with bounded
    exponential backoff.
-   Do not retry non-idempotent operations without idempotency
    protection.
-   Expose actionable error messages without stack traces or secrets.
-   Provide correlation IDs for support/debugging.
