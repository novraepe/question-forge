# ADR-002: Moodle XML as Primary MVP Export

-   Status: Accepted
-   Date: 2026-11-27
-   Decision owner: Product owner / engineering

## Context

The product replaces an ExamView → Blackboard → Moodle workflow. The
target LMS is Moodle.

## Decision

Use Moodle XML as the primary MVP export format. Direct Moodle
publishing and GIFT export are future scope.

## Consequences

Positive: - Removes unnecessary Blackboard conversion step. - Supports
Moodle-specific question metadata and feedback. - Enables a file-based
workflow without credentials or plugin deployment.

Trade-offs: - Exporter must follow Moodle XML type-specific
structures. - Real Moodle staging import tests are mandatory. - Direct
publishing remains a separate integration project.

## Constraints

-   Never write directly to Moodle database.
-   Verify target Moodle version.
-   Preserve unsupported content as warnings/errors; do not silently
    drop it.
