# ADR-003: Provider-Agnostic AI Integration

-   Status: Accepted
-   Date: 2026-11-27
-   Decision owner: Product owner / engineering

## Context

AI provider availability, cost, model capability, and organizational
policy may change. The application should not couple its domain model to
a single provider.

## Decision

Define an internal provider contract and implement provider-specific
adapters. Normalize outputs into versioned application schemas.

## Consequences

Positive: - Provider can be changed without rewriting question bank
logic. - Provider capability differences can be handled explicitly. -
Easier mocked tests and provider contract tests.

Trade-offs: - Some provider-specific capabilities may not map
perfectly. - Adapter and schema maintenance is required.

## Constraints

-   API keys remain server-side.
-   All output is schema-validated.
-   AI output is always a candidate requiring teacher review.
-   Missing answer keys must never be guessed during extraction.
