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

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/organizations/{org}/questions` | Search and filter accessible questions |
| GET | `/organizations/{org}/questions/{question}` | Show saved content, available actions, and authorized revision history |
| PATCH | `/organizations/{org}/questions/{question}/bank` | Classify, tag, share, or transition one question |
| POST | `/organizations/{org}/questions/bulk-actions` | Classify, tag, or transition a selection in one transaction |
| POST | `/organizations/{org}/questions/{question}/duplicate` | Duplicate as a draft |
| GET | `/organizations/{org}/questions/{question}/revisions/{revision}` | Preview a revision |
| POST | `/organizations/{org}/questions/{question}/restore/{revision}` | Restore a revision as a new draft |
| GET/POST | `/organizations/{org}/tags` | Manage organization tags |
| PATCH/DELETE | `/organizations/{org}/tags/{tag}` | Rename or remove an unused tag |

### Import

Routes are scoped to `/organizations/{organization}/imports`. The
upload returns a redirect to the batch page, which polls for completion.
Corrections and confirmations include the current item version.

| Method | Path under the imports prefix | Purpose |
| --- | --- | --- |
| GET | `/` | List visible batches |
| POST | `/` | Upload multipart `document` and optional `allow_ai` |
| GET | `/template/{format}` | Download the RTF or DOCX template |
| GET | `/{import}` | Batch status and paginated candidates |
| GET | `/{import}/images/{asset}` | Serve an authorized image |
| GET | `/{import}/items/{item}/edit` | Open the correction form |
| PATCH | `/{import}/items/{item}` | Save the editor payload with `version` |
| POST | `/{import}/items/{item}/preview` | Validate and render editor content |
| POST | `/{import}/items/{item}/reject` | Reject one item using its `version` |
| POST | `/{import}/confirm` | Confirm selected `items` as `{id, version}` pairs |
| POST | `/{import}/retry` | Requeue a failed batch |
| POST | `/{import}/cancel` | Cancel a queued or processing batch |

### AI

Routes are scoped to `/organizations/{organization}/ai`. The job form
requires an `idempotency_key` UUID and teacher consent. Generation takes
a type, count, subject, and topic. The five source-question operations
take `question_id` and the selected task.

| Method | Path under the AI prefix | Purpose |
| --- | --- | --- |
| GET | `/` | Assistant form, usage, and own job history |
| POST | `/jobs` | Create a job and redirect to the status page |
| GET | `/jobs/{aiJob}` | Poll job status and review candidates or findings |
| POST | `/jobs/{aiJob}/cancel` | Cancel a queued or processing job |
| GET | `/jobs/{aiJob}/candidates/{candidate}/edit` | Open a candidate in the editor |
| POST | `/jobs/{aiJob}/candidates/{candidate}/preview` | Validate and render the edited payload |
| POST | `/jobs/{aiJob}/candidates/{candidate}` | Save a reviewed candidate as a new draft |

### Review

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/organizations/{org}/reviews` | List submitted and in-review questions the user can access |
| POST | `/organizations/{org}/questions/{question}/review` | Assign or reassign a reviewer, add a comment, approve, or request revision |

### Export

Routes are scoped to `/organizations/{organization}/exports`.

| Method | Path under the exports prefix | Purpose |
| --- | --- | --- |
| GET | `/` | Own export history and category selection |
| POST | `/moodle-xml` | Start an export and redirect to the status page |
| GET | `/{exportJob}` | Poll progress and see field-level diagnostics |
| GET | `/{exportJob}/download` | Download the private XML while access and retention permit |

The POST takes `mode=selection` with `question_ids`, `mode=category` with
`category_id`, or `mode=filter` with the Bank Soal `filters` object.
Category exports include descendants. A filtered export includes all
matching pages. The selected question IDs and their versions are
recorded when a job is queued.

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
