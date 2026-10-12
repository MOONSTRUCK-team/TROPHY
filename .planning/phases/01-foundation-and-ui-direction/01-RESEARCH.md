# Phase 1: Foundation and UI direction — Research

**Scope revision 2026-10-09:** This document records the original planning evidence. Its live-sender checkpoint and planned request timers are superseded by REQUIREMENTS.md, revised 01-03-PLAN.md and docs/communication-scope.md. Local capture is now sufficient for revised FOUND-04; live email/request timers are deferred, not verified.

**Researched:** 2026-10-06
**Requirements:** FOUND-01, FOUND-02, FOUND-03, FOUND-04
**Execution mode:** Research performed inline under the invoked skill's Codex spawn restriction. No independent research/planner/checker subagents were used.

## User Constraints

## Implementation Decisions

### Reference-based application interface
- **D-01:** Build a cleaner application interface using colors similar to the TROPHY reference website. Adapt the brand to a usable application; do not reproduce its project-information layout as the homepage.

### Homepage discovery
- **D-02:** The homepage features mentors with the most mentorship requests.
- **D-03:** The homepage features opportunities with the most clicks.
- **D-04:** Use mock mentors, opportunities and popularity values for the initial homepage preview because the platform initially has no activity. Mock counts demonstrate intended ordering; they are not measured user activity.

### Language
- **D-05:** Deliver the interface in English first.
- **D-06:** Add Serbian only later if needed; Serbian localization is not part of Phase 1.

### First working preview
- **D-07:** The first working preview is a homepage showing both mentors and opportunities, alongside the shared navigation required by FOUND-01.

### the agent's Discretion
No additional design choices were explicitly delegated by the user. Exact card layout, spacing, section size and typography are still unspecified and may be proposed during UI design/planning within the cleaner-interface and similar-color direction. Do not describe those proposals as user-confirmed decisions.

## Deferred Ideas

- Serbian localization — consider only if needed later; no committed implementation phase.
- Production ranking measurements — mentor request aggregation belongs with the real request flow in Phase 4; opportunity click aggregation belongs with real opportunity browsing in Phase 5. These are follow-up design inputs, not implemented by this Phase 1 preview.
- Define request-count eligibility/statuses, ranking time window, tie-breaking and click-count semantics when replacing mock data. Preserve anonymous aggregate visitor measurement from the PDF; do not add individual visitor tracking.
- No changes to later phase requirements or schedule were made by this discussion.

## Summary

Use the proposed Laravel monolith. Deliver a real public route with mock discovery data, a documented schema, and a queued email probe. Do not implement Phase 2–5 account/directory/admin workflows prematurely. Native PHP, Composer and Docker were not found by command lookup; Node v20.19.4 was observed. [VERIFIED: local command -v probes, 2026-10-06]

## Standard Stack

- Laravel 13 with PHP 8.3+; recommend PHP 8.4 for this build and resolve exact dependency versions into lockfiles during execution. [CITED: https://laravel.com/framework/docs/releases]
- Filament 5 requires Laravel 11.28+, PHP 8.2+ and Tailwind 4.1+. Install as the future admin foundation, without open admin registration. [CITED: https://filamentphp.com/docs/5.x/introduction/installation]
- Filament 5 integrates Livewire 4; use that major together with server-rendered Blade public pages. [CITED: https://filamentphp.com/insights/danharrin-filament-v5-blueprint]
- Tailwind's Vite integration uses @tailwindcss/vite and a CSS import; preserve generated configuration rather than mixing older Tailwind installation recipes. [CITED: https://tailwindcss.com/docs/installation/using-vite]
- PostgreSQL is the source proposal. Recommend PostgreSQL 17 for a reproducible local target; exact setup/availability is an execution prerequisite, not a detected local service. [PROPOSAL: primary PDF §6]
- Use database-backed queues to avoid introducing a Redis service for this MVP foundation. This is a planning choice, not a locked user decision. [CITED: https://laravel.com/framework/docs/queues]
- Use PHPUnit supplied by Laravel; select the compatible generated version instead of hardcoding an unverified test-runner version. [CITED: https://laravel.com/framework/docs]

## Architecture Patterns

1. Scaffold in a temporary directory and copy only application files into the repository root. Never overwrite .git, .planning or the source PDF. Exact destination layout is a plan proposal.
2. HomeController receives public preview data through a small HomepagePreview service. Use separate mentor/request-count and opportunity/click-count fixtures, sort descending with a deterministic ID tie-break. This tie-break is an implementation default, not a user-approved production ranking policy.
3. Mock mode is local/testing only. Production with no data shows an honest empty state; no invented activity or individual click tracking. Cards expose only public summary fields.
4. Build shared Blade layout/navigation/cards and a Livewire mobile navigation component. Provide honest preview destination routes for mentors/opportunities/login/registration; do not implement authentication or submit requests.
5. Model the complete source schema in docs/data-model.md, including field types/indexes and transition tables, but migrate only Laravel's runtime tables now. Later workflow phases introduce domain tables with the actual features.
6. Queue FoundationProbeMail through a console-only command. A second local/testing-only scheduled command sends a probe to the capture inbox to demonstrate scheduler → database queue → worker → SMTP. No public send endpoint.
7. Source mail transport is SMTP configurable through environment variables. Recommend Mailgun EU for the live check, but provider selection is not user-locked. Its EU SMTP hostname is smtp.eu.mailgun.org. [CITED: https://documentation.mailgun.com/docs/mailgun/api-reference/api-overview]
8. Laravel mail configuration, queue dispatch and testing are documented primitives; a fake asserts dispatch, whereas a real worker and SMTP capture confirm delivery. [CITED: https://laravel.com/framework/docs/mail]
9. Scheduler production invocation is one schedule:run each minute; use schedule:work locally. [CITED: https://laravel.com/framework/docs/scheduling]

## Don't Hand-Roll

Use framework hashing, mail, queue, scheduling, route/rendering and test infrastructure. Do not build custom auth or booking/chat in foundation. Framework tooling recommendations are implementation choices, not added product requirements.

## Common Pitfalls

- Mixing Filament 4 with Livewire 4; resolve the Filament 5 pair.
- Treating a successful fake-mail test as actual email delivery or a local capture as production sender authentication.
- Using sync queue driver while claiming worker delivery; test a real persisted queue.
- Exposing admin scaffolding without access restrictions before account roles exist. Keep panel unavailable pending Phase 2/3 authorization wiring.
- Polluting user-facing UI with technical phase descriptions; label mock content simply as preview/sample content.
- Sending to real addresses without designated test recipient authorization; default to local SMTP capture.
- Publishing seed data in production or leaking mentor contact fields.
- Installing scaffold over .planning or current Git metadata.
- Assuming tooling, provider credentials or domain DNS control exist because a plan was written.

## Code Examples

Illustrative pattern; validate against resolved framework version during execution:

```php
Mail::to($recipient)->queue(new FoundationProbeMail());
Schedule::command('trophy:scheduled-mail-probe')
    ->everyMinute()->environments(['local', 'testing']);
```

[CITED: https://laravel.com/framework/docs/mail; https://laravel.com/framework/docs/scheduling]

## Validation Architecture

Use PHPUnit feature tests for home/navigation, fixture ordering/privacy and console queue dispatch. Run against the configured local PostgreSQL test database. Build Vite assets for CSS/JS integration. Run real queue worker plus local SMTP capture, and separately verify live sender DNS/provider/inbox evidence if credentials are available. Capture tool/precondition failures distinctly from functional failures.

Wave 0: install PHP/Composer and PostgreSQL locally if missing (with sandbox escalation when required), scaffold runtime and test setup, then write tests before expanding the first working route. Commands are from repository root. Do not invent a docker command when Docker is absent.

Quick feedback: php artisan test --compact --filter=Foundation
Full feedback: php artisan test --compact && npm run build
Expected feedback budget: 60 seconds target, to measure at execution; no measured test durations exist yet.
Manual: reference fidelity, 390/768/1280px navigation, keyboard access, live authenticated inbox delivery.
Tests, capture service and app code are planned files, not existing infrastructure.

## Open Questions and External Prerequisites

- Exact provider/domain/recipient and DNS control are missing. Preserve a human action checkpoint for the live check; do not mark FOUND-04 complete using only fakes or capture evidence.
- Wireframes must cover home, mentor list/detail, opportunity list/detail, authentication, requester profiles and mentor onboarding/request states, although only homepage/navigation previews are implemented now.
- No UI-SPEC exists. Deterministic ui-plan-gate returned frontend=true, hasUiSpec=false, block=false in this session; planning is allowed, with bounded UI direction/wireframes planned. A standalone UI-SPEC can be added later without discarding D-01–D-07.
- No full dependency resolution was run; compatibility evidence is documentation-level until Composer install/check-platform-reqs succeeds.
