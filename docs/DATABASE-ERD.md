# Database ERD Specification

## 1. Modeling principles

-   Use ULIDs for QuestionForge domain records. The existing Laravel
    `users.id` and its references use integer keys.
-   All organization-owned records must be scoped by `organization_id`
    directly or through a verified parent relation.
-   Use relational columns for important relationships; use JSON only
    for variable content/configuration.
-   Define foreign-key delete behavior deliberately.
-   Use transactions for confirmation of an import batch.
-   Avoid hard delete where revision/audit retention is required.

## 2. Core ERD

``` mermaid
erDiagram
  ORGANIZATIONS ||--o{ ORGANIZATION_USERS : has
  USERS ||--o{ ORGANIZATION_USERS : joins

  ORGANIZATIONS ||--o{ ACADEMIC_YEARS : owns
  ORGANIZATIONS ||--o{ SUBJECTS : owns
  ORGANIZATIONS ||--o{ QUESTION_CATEGORIES : owns
  ORGANIZATIONS ||--o{ QUESTIONS : owns

  SUBJECTS ||--o{ QUESTIONS : classifies
  QUESTION_CATEGORIES ||--o{ QUESTIONS : contains
  QUESTION_CATEGORIES ||--o{ QUESTION_CATEGORIES : parent

  USERS ||--o{ QUESTIONS : authors
  USERS ||--o{ QUESTION_SHARES : receives
  QUESTIONS ||--o{ QUESTION_SHARES : grants
  QUESTIONS ||--o{ QUESTION_ANSWERS : has
  QUESTIONS ||--o{ QUESTION_MEDIA : contains
  QUESTIONS ||--o{ QUESTION_REVISIONS : versions

  QUESTIONS ||--o{ QUESTION_TAG : tagged
  QUESTION_TAGS ||--o{ QUESTION_TAG : applied

  IMPORT_BATCHES ||--o{ IMPORT_ITEMS : contains
  QUESTIONS o|--o{ IMPORT_ITEMS : source

  USERS ||--o{ AI_JOBS : requests
  QUESTIONS o|--o{ AI_JOBS : analyzes

  QUESTIONS ||--o{ REVIEW_TASKS : reviewed
  USERS ||--o{ REVIEW_TASKS : assigned
  REVIEW_TASKS ||--o{ REVIEW_COMMENTS : has

  ORGANIZATIONS ||--o{ EXPORT_JOBS : exports
  USERS ||--o{ EXPORT_JOBS : requests
  ORGANIZATIONS ||--o{ MOODLE_CONNECTIONS : configures
```

## 3. Main entities

-   `users`
-   `organizations`
-   `organization_users`
-   `academic_years`
-   `subjects`
-   `question_categories`
-   `questions`
-   `question_answers`
-   `question_media`
-   `question_tags`
-   `question_tag`
-   `question_shares`
-   `question_revisions`
-   `import_batches`
-   `import_items`
-   `ai_jobs`
-   `review_tasks`
-   `review_comments`
-   `export_jobs`
-   `moodle_connections` (future integration; may be omitted from MVP
    migrations)
-   `audit_logs`

## 4. Relationship rules

-   Organization has many users through `organization_users`.
-   Organization has many subjects, categories, questions, import
    batches, and export jobs.
-   Category is hierarchical using nullable `parent_id`.
-   Question belongs to an organization, author, optional subject, and
    optional category.
-   Question has many answers, media references, revisions, and tags.
-   Import batch has many import items. An import item may link to a
    created question after confirmation.
-   AI job belongs to a requesting user and organization; it may refer
    to a question.
-   Review task refers to a question and assigned reviewer.
-   Export job belongs to an organization and requesting user.

## 5. Indexes and constraints

Minimum suggested indexes: - `organization_users`: unique
`(organization_id, user_id)`. - `subjects`: `(organization_id, name)` or
unique slug per organization. - `question_categories`:
`(organization_id, parent_id)`. - `questions`:
`(organization_id, status, updated_at)`. - `questions`:
`(organization_id, question_type)`. - `questions`:
`(organization_id, subject_id, category_id)`. - `question_answers`:
`(question_id, sort_order)`. - `question_tag`: unique
`(question_id, tag_id)`. - `import_items`:
`(import_batch_id, status)`. - `ai_jobs`:
`(organization_id, user_id, status, created_at)`. - `export_jobs`:
`(organization_id, status, created_at)`.

Review actual query plans before adding excessive indexes.

## 6. Category hierarchy safeguards

-   Parent and child must belong to the same organization.
-   A category cannot be its own parent.
-   Moving a category must not create a cycle.
-   Deleting a category with questions/children must require an explicit
    move/archive strategy.
-   Enforce these rules in application services and, where practical,
    database constraints.

## 7. Future entities

Matching pairs, numerical tolerances, cloze subquestions, question usage
statistics, exam blueprints, and Moodle sync mappings should be added
only when those features enter an approved sprint.
