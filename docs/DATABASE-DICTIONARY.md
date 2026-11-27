# Database Dictionary

This document describes the recommended MVP schema. Exact column types
and naming must be aligned with the Laravel version and existing
repository conventions.

## Common conventions

-   Primary keys use ULIDs for QuestionForge domain records and integers for
    the existing Laravel `users` table.
-   Timestamps: `created_at`, `updated_at`.
-   Use `deleted_at` only where soft deletion is justified.
-   JSON fields must have documented schemas and application-level
    validation.
-   Store HTML only after sanitization.
-   Never store provider secrets in ordinary plaintext columns.

## `organizations`

  Field                     Type            Notes
  ------------------------- --------------- -------------------------------------
  id                        UUID/ULID       PK
  name                      varchar         Organization name
  slug                      varchar         Unique identifier
  status                    varchar         active/suspended
  settings                  json nullable   Non-secret organization preferences
  created_at / updated_at   timestamps      

## `organization_users`

  -----------------------------------------------------------------------
  Field                   Type                    Notes
  ----------------------- ----------------------- -----------------------
  id                      UUID/ULID               PK

  organization_id         FK                      Organization

  user_id                 FK                      User

  role                    varchar                 organization role

  permissions             json nullable           Only if permission
                                                  package/design requires

  joined_at               timestamp nullable      

  created_at / updated_at timestamps              
  -----------------------------------------------------------------------

Unique constraint: `(organization_id, user_id)`.

## `academic_years`

  Field                     Type            Notes
  ------------------------- --------------- ----------------
  id                        UUID/ULID       PK
  organization_id           FK              
  name                      varchar         e.g. 2026/2027
  starts_on                 date nullable   
  ends_on                   date nullable   
  is_active                 boolean         
  created_at / updated_at   timestamps      

## `subjects`

  Field                     Type               Notes
  ------------------------- ------------------ -------
  id                        UUID/ULID          PK
  organization_id           FK                 
  name                      varchar            
  code                      varchar nullable   
  description               text nullable      
  is_active                 boolean            
  created_at / updated_at   timestamps         

## `question_categories`

  Field                     Type            Notes
  ------------------------- --------------- ----------------
  id                        UUID/ULID       PK
  organization_id           FK              
  parent_id                 FK nullable     Self-reference
  name                      varchar         
  description               text nullable   
  sort_order                integer         
  is_active                 boolean
  created_by                FK nullable     
  created_at / updated_at   timestamps      

## `questions`

  Field                     Type                 Notes
  ------------------------- -------------------- -------------------------------
  id                        UUID/ULID            PK
  organization_id           FK                   Required tenant scope
  subject_id                FK nullable          
  category_id               FK nullable          
  created_by                FK nullable          Author
  name                      varchar              Question name
  question_type             varchar              Internal type key
  question_text             longtext             Sanitized HTML representation
  content_json              json                 Tiptap document
  config_json               json                 Type-specific settings
  general_feedback          longtext nullable    Sanitized HTML
  general_feedback_json     json nullable        Tiptap document
  default_mark              decimal(10,5)        Positive mark
  penalty                   decimal(10,5)        Moodle-compatible penalty
  difficulty                varchar nullable     easy/medium/hard
  bloom_level               varchar nullable     C1-C6
  status                    varchar              Workflow status
  version                   integer              Revision number
  created_at / updated_at   timestamps           
  deleted_at                timestamp nullable   Optional

## `question_answers`

  -----------------------------------------------------------------------
  Field                   Type                    Notes
  ----------------------- ----------------------- -----------------------
  id                      UUID/ULID               PK

  question_id             FK                      

  answer_text             longtext                HTML for choices or plain text for short answer and true/false

  answer_json             json nullable           Rich editor structure

  fraction                decimal(10,5)           Credit
                                                  percentage/fraction per
                                                  Moodle mapping

  feedback                longtext nullable       Sanitized HTML
  feedback_json           json nullable           Tiptap document

  sort_order              integer                 

  created_at / updated_at timestamps              
  -----------------------------------------------------------------------

Fractions are stored as percentages with up to five decimal places.
For multiple-answer questions, at least two positive fractions must sum
to 100% within a tolerance of 0.00005 percentage points. Negative
fractions are separate. Short-answer questions require at least one
answer worth 100%. Moodle-specific grade options are checked at export.

## `question_media`

  Field                     Type               Notes
  ------------------------- ------------------ -------------------------
  id                        UUID/ULID          PK
  organization_id           FK                 Owning organization
  question_id               FK nullable        Empty while staged
  uploaded_by               FK nullable
  disk                      varchar            Storage disk
  path                      varchar            Storage path
  original_name             varchar            Display metadata only
  mime_type                 varchar            Validated MIME
  size_bytes                bigint             
  checksum                  char(64)           SHA-256
  created_at / updated_at   timestamps         

The prompt, choices, and feedback reference media IDs in their editor
documents. Saving a draft attaches those uploads to the question.
Uploads that remain unattached expire after 24 hours. A duplicated
question uses new media IDs and its own access policy. Media records for
the source and copy can reference the same stored bytes. Retention must
account for all records that reference a storage path.

## `question_tags`

  Field                     Type         Notes
  ------------------------- ------------ -------
  id                        UUID/ULID    PK
  organization_id           FK           
  name                      varchar      
  slug                      varchar      
  created_at / updated_at   timestamps   

## `question_tag`

  Field         Type        Notes
  ------------- ----------- -------
  question_id   FK          
  tag_id        FK          
  created_at    timestamp   

Unique constraint `(question_id, tag_id)`. The pivot also stores
`organization_id` and enforces that the tag and question belong to it.

## `question_shares`

Each row links a question to a user through `question_id` and `user_id`
and records `created_at`. The pair is unique. Reading the share also
requires an active Teacher membership in the question's organization.

## `question_revisions`

  Field            Type            Notes
  ---------------- --------------- --------------------------------
  id               UUID/ULID       PK
  question_id      FK              
  version          integer         
  snapshot         json            Full restorable question state
  changed_by       FK nullable     Actor
  change_summary   varchar         Description of the change
  previous_status  varchar nullable
  status           varchar         Status recorded at this version
  comment          text nullable   Review decision note
  created_at       timestamp       

## `import_batches`

| Field | Type | Notes |
| --- | --- | --- |
| id | ULID | Primary key |
| organization_id | FK | Owning organization |
| uploaded_by | FK nullable | Original uploader |
| disk, file_path | varchar | Private source location |
| original_filename | varchar | Upload name for display |
| file_type | varchar | RTF or DOCX |
| status | varchar | Batch state |
| generation | integer | Job generation, incremented on manual retry |
| ai_allowed | boolean | Upload consent captured with organization permission |
| parser_version, template_version | varchar | Versions used by this batch |
| total_questions, parsed_questions, failed_questions | integer | Candidate counts |
| assets | JSON nullable | Image IDs, private paths, MIME, sizes, and hashes |
| warnings | JSON nullable | Document diagnostics |
| purged_at | timestamp nullable | Source and candidate content cleanup time |
| error_summary | text nullable | User-facing failure message |
| created_at, updated_at | timestamps | |

## `import_items`

| Field | Type | Notes |
| --- | --- | --- |
| id | ULID | Primary key |
| import_batch_id | FK | Parent batch |
| question_id | FK nullable, unique | Draft created by confirmation |
| source_order | integer | Unique within the batch |
| version | integer | Optimistic concurrency check |
| raw_content | JSON | Text evidence from the source |
| parsed_payload | JSON | Question editor input |
| answer_key_status | varchar | found, missing, ambiguous, or not_applicable |
| status | varchar | parsed, needs_review, invalid, confirmed, or rejected |
| warnings, errors | JSON | Item diagnostics |
| created_at, updated_at | timestamps | |

## `ai_jobs`

| Field | Type | Notes |
| --- | --- | --- |
| id | ULID | Primary key |
| organization_id | FK | Owning organization |
| user_id | FK nullable | Requester |
| question_id | FK nullable | Source question |
| source_version | integer nullable | Source version used for the request |
| idempotency_key | UUID | Unique for the organization and requester |
| provider, model | varchar | Provider and model used |
| prompt_version, task | varchar | Prompt revision and requested operation |
| input_payload, output_payload | encrypted text nullable | Serialized payloads subject to retention |
| accepted | JSON nullable | Candidate index to saved draft ID |
| status | varchar | queued, processing, completed, failed, cancelled, or expired |
| input_tokens, output_tokens, latency_ms | integer nullable | Provider usage and response time |
| error_code, error_message | varchar nullable | Sanitized diagnostics |
| finished_at, created_at, updated_at | timestamps | Used for quotas and payload retention |

## `review_tasks`

  Field                     Type                 Notes
  ------------------------- -------------------- -----------------------------------------------
  id                        UUID/ULID            PK
  question_id               FK                   
  assigned_to               FK                   Reviewer
  assigned_by               FK                   
  status                    varchar              in_review/approved/revision_requested/reassigned
  completed_at              timestamp nullable   
  created_at / updated_at   timestamps           

## `review_comments`

  Field            Type        Notes
  ---------------- ----------- -------
  id               UUID/ULID   PK
  review_task_id   FK          
  user_id          FK          
  body             text        
  created_at       timestamp   

## `export_jobs`

| Field | Type | Notes |
| --- | --- | --- |
| id | ULID | Primary key |
| organization_id | FK | Owning organization |
| requested_by | FK nullable | Original requester |
| format, mode | varchar | Moodle XML and selection, filter, or category |
| selection | JSON | Selected question IDs and content versions |
| disk, file_path, file_size | disk name, nullable path and bytes | Private artifact |
| status | varchar | queued, processing, completed, completed_with_warnings, failed, or expired |
| question_count | integer | Number of selected questions |
| warnings, errors | JSON nullable | Question ID, field path, and diagnostic message |
| exporter_version | varchar | Moodle compatibility target and writer version |
| expires_at, created_at, updated_at | timestamps | Artifact retention and job history |

## `audit_logs`

Record actor, organization, action, entity type/id, timestamp,
request/job correlation ID, and minimal metadata. Never store
credentials or full sensitive document payloads.
