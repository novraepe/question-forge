# Architecture Specification

## 1. Tujuan

Mendefinisikan arsitektur QuestionForge agar implementasi dapat dibangun
bertahap, mudah diuji, dan tidak terikat pada satu AI provider atau
format dokumen.

## 2. Keputusan arsitektur

-   Pattern: Modular Monolith.
-   Backend: Laravel.
-   Frontend: React + Inertia.js.
-   Frontend language: TypeScript untuk kode baru bila repository
    mendukungnya.
-   Database: MySQL.
-   Queue: Laravel Queue with the database driver.
-   Cache and sessions: Laravel database drivers.
-   Rich text: Tiptap.
-   File storage: Laravel Storage abstraction; local untuk development,
    S3-compatible dapat diaktifkan.
-   XML: PHP `XMLWriter`/DOM API.
-   AI: Provider adapter dan structured output.
-   Moodle integration MVP: Moodle XML file export.
-   Direct Moodle publishing: future scope melalui Moodle Web
    Services/custom local plugin.

Microservices tidak digunakan pada MVP.

## 3. High-level architecture

``` mermaid
flowchart TB
  USER[Teacher / Reviewer / Admin] --> UI[React + Inertia]
  UI --> APP[Laravel Application]

  APP --> ID[Identity & Organization]
  APP --> QB[Question Bank]
  APP --> EDITOR[Question Editor]
  APP --> MEDIA[Media]
  APP --> IMPORT[Document Import]
  APP --> AI[AI Assistant]
  APP --> VALIDATION[Validation]
  APP --> REVIEW[Review Workflow]
  APP --> EXPORT[Moodle XML Export]

  ID --> DB[(MySQL)]
  QB --> DB
  REVIEW --> DB

  IMPORT --> QUEUE[Laravel Database Queue]
  AI --> QUEUE
  EXPORT --> QUEUE
  QUEUE --> DB

  QUEUE --> WORKER[Queue Workers]
  WORKER --> EXTRACTOR[Document Extractor]
  WORKER --> PROVIDER[AI Provider Adapter]
  WORKER --> XML[XML Generator]
  WORKER --> STORAGE[File Storage]
  WORKER --> DB

  XML --> DOWNLOAD[Export Artifact]
  DOWNLOAD --> MOODLE[Moodle Question Bank]
```

## 4. Module boundaries

### Identity

Authentication, user profile, organization membership, role and
permission.

### Organization

Organization lifecycle, academic year, subject, class/grade,
organization preferences.

### QuestionBank

Question aggregate, category, tag, ownership, sharing, search, archive,
revision.

### QuestionEditor

Question type definitions, editor payload, answer configuration, preview
representation.

### Media

Upload, validation, storage, media references, retention and packaging.

### DocumentImport

Import batch, extractor, deterministic parser, AI extraction handoff,
normalizer, import preview, confirmation.

### AI

Provider contract, provider adapters, prompt templates, structured
output, usage, quota, job status.

### Validation

Schema validation, question-type validation, answer/fraction rules,
export preflight validation.

### Review

Submission, assignment, reviewer comments, approval, revision request.

### Export

Moodle XML generation, media packaging, XML validation, export artifacts
and history.

### Audit

Security-relevant and business-critical activity records.

## 5. Suggested code layout

``` text
app/
  Modules/
    Identity/
    Organization/
    AcademicStructure/
    QuestionBank/
    QuestionEditor/
    Media/
    DocumentImport/
    AI/
    Validation/
    Review/
    Export/
      MoodleXML/
    Audit/
  Http/
    Controllers/
    Middleware/
    Requests/
  Jobs/
  Providers/
```

Do not create empty folders/classes solely to match this tree. Add
abstractions when a real use case needs them.

## 6. Layer responsibilities

-   Controller: HTTP orchestration and response.
-   Form Request: request validation.
-   Policy: authorization.
-   Action/Service: use case and domain orchestration.
-   DTO: stable data contract between layers.
-   Job: asynchronous work.
-   Provider Adapter: external AI API boundary.
-   Extractor: document-specific extraction.
-   Parser: deterministic structure recognition.
-   Normalizer: map extracted data into canonical internal schema.
-   Validator: schema and business-rule validation.
-   Exporter: transform canonical question model to target format.

## 7. Asynchronous boundaries

Must run asynchronously: - Document extraction and parsing for uploaded
files. - AI generation, extraction, rewriting, and analysis. - Moodle
XML export and media packaging when the batch is non-trivial.

HTTP request should create a job and return its identifier/status.
Frontend polls or receives updates using the application's supported
mechanism. Do not keep an HTTP request open while waiting for an LLM or
document conversion.

## 8. Canonical question model

The internal question model is the source of truth. Importers normalize
into it; editors update it; validators inspect it; exporters transform
it.

Do not let Moodle XML-specific fields leak throughout unrelated business
logic. Keep Moodle mapping in the exporter module.

## 9. Architecture constraints

-   No direct SQL writes to Moodle database.
-   No AI vendor-specific response shape outside provider adapters.
-   No direct file-system path assumptions in domain code; use Storage
    abstraction.
-   No business logic in React components.
-   No XML string concatenation.
-   No unvalidated AI payload persistence as approved questions.
-   Enforce organization scope at backend query/policy level.

## 10. External references

-   Laravel: https://laravel.com/docs
-   Inertia: https://inertiajs.com/
-   Tiptap: https://tiptap.dev/docs/editor/getting-started/overview
-   Moodle developer docs: https://moodledev.io/
