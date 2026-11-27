# Test Strategy

## 1. Testing goals

Prove that: - Question data is correctly stored and validated. -
Organization isolation is enforced. - Import produces reviewable
question candidates. - AI output is structurally valid and never
silently trusted. - Moodle XML can be imported into the target Moodle
instance. - Existing behavior does not regress.

## 2. Test layers

### Unit tests

-   Question type validators.
-   Answer fraction rules.
-   Category hierarchy rules.
-   Deterministic parser.
-   Normalizer.
-   AI schema validator.
-   Moodle XML mapping functions.
-   Media path mapping.

### Feature tests

-   Authentication.
-   Authorization.
-   Organization isolation.
-   Question CRUD.
-   Review state transitions.
-   Import upload and confirmation.
-   Export creation and download.
-   Job status and retry.

### Frontend tests

-   Question editor forms.
-   Type-specific answer controls.
-   Import preview and correction.
-   Validation messages.
-   Question preview.
-   Job status/error UI.

### Integration tests

-   Document extraction libraries.
-   Queue workers.
-   AI provider adapter contract (mocked in normal CI).
-   XML serialization and parsing.
-   Storage and media packaging.

### End-to-end tests

-   Manual authoring to Moodle XML.
-   RTF/DOCX import to Moodle XML.
-   AI generation to Moodle XML.
-   Real Moodle staging import and preview.

## 3. Golden document dataset

Create a versioned test fixture set covering: - Official template RTF. -
Official template DOCX. - A-D and A-E options. - Different question
numbering. - Answer key immediately after question. - Answer key in a
separate section. - Feedback/explanation. - Tables. - Images. -
Indonesian special characters. - Mixed formatting. - Missing answer
key. - Ambiguous boundaries. - Malformed/unsupported document.

Each fixture must have manually reviewed expected output. Do not use AI
output itself as the expected truth.

## 4. Moodle compatibility matrix

For every MVP type: - Generate fixture. - Export XML. - Parse XML. -
Import into target Moodle staging. - Preview. - Submit an answer. -
Verify grading. - Verify feedback. - Verify image/media.

Record Moodle version, exporter version, fixture ID, and test result.

## 5. AI evaluation

Measure: - JSON schema pass rate. - Question boundary detection. -
Question type accuracy. - Option extraction accuracy. - Answer key
preservation accuracy. - Feedback extraction accuracy. - Human
correction rate. - Unsupported factual claim rate.

A missing answer key must be scored as correctly missing, not as a
failed generation. Do not treat model-reported confidence as calibrated
probability.

## 6. Release gates

Do not release if: - Organization isolation tests fail. - Secret leakage
is detected. - Critical XSS/file upload issue exists. - Moodle import
fails for a supported type. - Correct answer/fraction changes during
export. - Media is silently dropped. - A failed job can create duplicate
questions on retry. - Backup restore has not been tested.
