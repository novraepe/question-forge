# Sprint Plan

## Overview

Estimated timeline: 1 week Sprint 0 + 7 sprints × 2 weeks =
approximately 15 weeks. This is a planning estimate, not a delivery
commitment.

## Sprint 0 --- Discovery & Foundation (1 week)

Tasks: - Inspect existing repository and environment. - Confirm
framework/runtime versions. - Create architecture decision records. -
Bootstrap app if repository is empty. - Set coding standards and CI. -
Build Moodle XML proof of concept. - Create sample XML for every MVP
type. - Prepare first golden document fixtures. - Verify one generated
XML file imports into Moodle staging.

Exit criteria: - Local application starts. - CI/test command runs. -
Sample XML imports into target Moodle staging. - Key technical risks are
recorded.

## Sprint 1 --- Core Application (2 weeks)

Tasks: - Authentication. - Organization and membership. -
Roles/permissions. - Academic year. - Subject. - Category hierarchy. -
Dashboard shell.

Exit criteria: - User can authenticate. - Organization isolation tests
pass. - Academic structure CRUD works.

## Sprint 2 --- Question Editor (2 weeks)

Tasks: - Tiptap integration. - Question editor layout. - Single-answer
multiple choice. - Multiple-answer multiple choice. - True/False. -
Short Answer. - Essay. - Answer/feedback/mark configuration. -
Preview. - Basic media upload.

Exit criteria: - All MVP types can be created, edited, validated, and
previewed. - Backend validation is authoritative.

## Sprint 3 --- Question Bank (2 weeks)

Tasks: - List/search/filter. - Category and subject assignment. -
Tags. - Bulk operations. - Duplicate. - Archive. - Revision history. -
Draft/review states. - Review assignment.

Exit criteria: - Teacher can manage a reusable question bank. - Revision
and authorization tests pass.

## Sprint 4 --- Document Importer (2 weeks)

Tasks: - RTF/DOCX upload. - Secure file validation. - Text/table/image
extraction. - Intermediate representation. - Deterministic parser. - AI
extraction adapter. - Normalization. - Validation. - Preview and
correction. - Confirm import. - Golden dataset regression.

Exit criteria: - Supported documents produce reviewable candidates. -
Ambiguous/missing fields are flagged. - Confirmed items save as draft. -
Retry does not duplicate questions.

## Sprint 5 --- AI Assistant (2 weeks)

Tasks: - Provider interface. - Initial provider adapters. - Secure
provider configuration. - Structured output schema. - Question
generator. - Distractor/explanation generator. - Rewrite. - Bloom
classification. - Quality analysis. - Usage/quota tracking. - AI job UI.

Exit criteria: - AI output is schema-validated. - Teacher approval
required. - Provider errors/timeouts handled. - No secret exposure.

## Sprint 6 --- Moodle XML Exporter (2 weeks)

Tasks: - XML writer. - Question type mappings. - Categories/tags as
supported. - Feedback and grading. - Media embedding. - Export queue. -
XML validation. - Export history/download. - Real Moodle staging tests.

Exit criteria: - All MVP question types import into target Moodle
staging. - Answer key, fraction, feedback, and media verified.

## Sprint 7 --- QA & Production Readiness (2 weeks)

Tasks: - Full automated test suite. - Security review. - Performance
review. - Moodle compatibility regression. - Backup/restore test. -
Monitoring/logging. - Deployment documentation. - Teacher pilot. - Bug
fixes.

Exit criteria: - MVP acceptance criteria pass. - No unresolved critical
security/data-loss issue. - Deployment and recovery procedures
documented.

## Definition of Done

A task is complete only when: - Requirement is implemented. - Backend
authorization and validation exist. - Error and empty states are
handled. - Relevant automated tests pass. - No secrets are exposed. -
Documentation is updated where needed. - Existing tests/features do not
regress.

## Agent sprint protocol

For every sprint: 1. Read relevant specifications. 2. Inspect current
repository state. 3. Report assumptions and dependencies. 4. Create a
task plan. 5. Implement one vertical slice at a time. 6. Run tests after
each slice. 7. Fix failures before moving on. 8. Update docs and ADRs.
9. Report changed files, migrations, endpoints, tests, results, known
issues, and remaining work.

Do not claim a sprint is complete based only on code generation.
