# Application API Specification

## 1. General conventions

QuestionForge uses Laravel + Inertia for the primary web application.
The routes below describe logical application endpoints; adapt route
names to the actual repository and use Inertia responses where
appropriate.

-   All private routes require authentication.
-   Organization context must be verified server-side.
-   Authorization must be checked by policies/services.
-   Use consistent JSON error structures for asynchronous APIs.
-   Use UUID/ULID identifiers.
-   Validate requests using Form Requests.
-   Paginate list endpoints.
-   Never trust organization IDs supplied by the browser without
    membership verification.

## 2. Route groups

### Identity and organization

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/organizations` | List accessible organizations |
| GET | `/organizations/{organization}` | Organization detail |
| PATCH | `/organizations/{organization}` | Update organization |
| GET | `/organizations/{organization}/members` | List members |
| POST | `/organizations/{organization}/members` | Add an existing account by email |
| PATCH | `/organizations/{organization}/members/{membership}` | Change role |
| DELETE | `/organizations/{organization}/members/{membership}` | Remove member |

Organization provisioning uses the operator command
`questionforge:organization:create`, which assigns the first administrator
from an existing account. Administrators can add existing accounts to their
organization by email and change or revoke memberships. The final
administrator cannot be removed or demoted.

### Academic structure

| Method | Route | Purpose |
| --- | --- | --- |
| GET/POST | `/organizations/{org}/academic-years` | List/create academic years |
| PATCH/DELETE | `/organizations/{org}/academic-years/{academic_year}` | Update/delete an academic year |
| GET/POST | `/organizations/{org}/subjects` | List/create subjects |
| PATCH/DELETE | `/organizations/{org}/subjects/{subject}` | Update/delete a subject |
| GET/POST | `/organizations/{org}/categories` | List/create categories |
| PATCH/DELETE | `/organizations/{org}/categories/{category}` | Update/delete a category |
| GET/POST | `/organizations/{org}/tags` | List/create tags (Sprint 3) |

### Question editor (Sprint 2)

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/organizations/{org}/questions` | List accessible drafts |
| GET | `/organizations/{org}/questions/create` | Open the authoring form |
| POST | `/organizations/{org}/questions` | Create a validated draft |
| GET | `/organizations/{org}/questions/{question}/edit` | Open an editable draft |
| PATCH | `/organizations/{org}/questions/{question}` | Save a versioned edit |
| POST | `/organizations/{org}/questions/preview` | Validate and preview an unsaved draft |
| POST | `/organizations/{org}/questions/{question}/preview` | Preview changes to an existing draft |
| POST | `/organizations/{org}/question-media` | Upload a private image |
| GET | `/organizations/{org}/question-media/{questionMedia}` | Read an authorized image |

The update request includes the draft version received from the editor.
Preview and save apply the same content and grading validation. Preview
does not create or update a draft.

### Question Bank

  Method   Route                                        Purpose
  -------- -------------------------------------------- ------------------------------
  GET      `/organizations/{org}/questions`             Search/list questions
  POST     `/organizations/{org}/questions`             Create question
  GET      `/questions/{question}`                      Detail/preview
  PATCH    `/questions/{question}`                      Update question
  DELETE   `/questions/{question}`                      Archive/delete per policy
  POST     `/questions/{question}/duplicate`            Duplicate question
  GET      `/questions/{question}/revisions`            Revision list
  POST     `/questions/{question}/restore/{revision}`   Restore revision
  POST     `/questions/bulk-actions`                    Bulk update/move/tag/archive

### Import

  Method   Route                                    Purpose
  -------- ---------------------------------------- -----------------------------
  POST     `/organizations/{org}/imports`           Upload and create batch
  GET      `/imports/{batch}`                       Batch status
  GET      `/imports/{batch}/items`                 Parsed items
  PATCH    `/imports/{batch}/items/{item}`          Correct parsed item
  POST     `/imports/{batch}/items/{item}/accept`   Accept item
  POST     `/imports/{batch}/items/{item}/reject`   Reject item
  POST     `/imports/{batch}/confirm`               Confirm selected items
  POST     `/imports/{batch}/retry`                 Retry eligible failed stage

### AI

  Method   Route                                Purpose
  -------- ------------------------------------ -----------------------
  POST     `/organizations/{org}/ai/generate`   Create generation job
  POST     `/organizations/{org}/ai/analyze`    Create analysis job
  POST     `/organizations/{org}/ai/rewrite`    Create rewrite job
  GET      `/ai/jobs/{job}`                     Job status/result
  POST     `/ai/jobs/{job}/cancel`              Cancel if supported
  GET      `/organizations/{org}/ai/usage`      Usage summary

### Review

  Method   Route                                   Purpose
  -------- --------------------------------------- -----------------
  POST     `/questions/{question}/submit-review`   Submit
  GET      `/organizations/{org}/reviews`          Review queue
  POST     `/reviews/{task}/claim`                 Claim review
  POST     `/reviews/{task}/approve`               Approve
  POST     `/reviews/{task}/request-revision`      Request changes
  POST     `/reviews/{task}/comments`              Add comment

### Export

  Method   Route                                       Purpose
  -------- ------------------------------------------- ---------------------
  POST     `/organizations/{org}/exports/moodle-xml`   Create export job
  GET      `/exports/{job}`                            Export status
  GET      `/exports/{job}/download`                   Authorized download
  GET      `/organizations/{org}/exports`              Export history

## 3. Asynchronous job response

Example:

``` json
{
  "data": {
    "id": "job_ulid",
    "status": "queued",
    "status_url": "/imports/batch_ulid"
  }
}
```

Use HTTP 202 Accepted for queued work where appropriate.

## 4. Error response

Example:

``` json
{
  "message": "The question cannot be exported.",
  "code": "QUESTION_EXPORT_VALIDATION_FAILED",
  "errors": [
    {
      "question_id": "question_ulid",
      "field": "answers",
      "code": "MISSING_CORRECT_ANSWER",
      "message": "A single-answer question must have exactly one correct answer."
    }
  ],
  "correlation_id": "request_or_job_id"
}
```

Do not return stack traces, SQL details, provider secrets, or internal
filesystem paths.

## 5. Filtering

Question list supports: - `q` - `subject_id` - `category_id` -
`question_type` - `status` - `difficulty` - `bloom_level` - `tag` -
`created_by` - `sort` - `direction` - `page` - `per_page`

Whitelist sort fields. Never interpolate raw user input into SQL
identifiers.

## 6. API versioning

For an internal Inertia-first application, route versioning may not be
needed initially. If public/external APIs are introduced, add an
explicit `/api/v1` contract and compatibility policy.
