# ADR-001: Modular Monolith for MVP

-   Status: Accepted
-   Date: 2026-11-27
-   Decision owner: Product owner / engineering

## Context

QuestionForge is an early-stage application with a bounded scope and
likely a small development team using AI coding agents. The core domains
are related and require frequent iteration.

## Decision

Use a Laravel modular monolith for MVP. Keep domain boundaries explicit
through modules, services/actions, DTOs, jobs, and provider adapters.

## Consequences

Positive: - Lower operational complexity. - Easier local development and
deployment. - Simpler transactions across question/import/review data. -
Faster iteration.

Trade-offs: - Requires discipline to prevent module coupling. - Scaling
workers may require separate process pools. - A future service
extraction may require additional boundaries.

## Revisit when

-   A domain has independent scaling or release requirements.
-   Queue workloads materially interfere with web requests.
-   Team ownership requires independent deployment.
