---
phase: 03-mentor-onboarding-and-consent
plan: "08"
status: complete
subsystem: mentor-activation
tags: [laravel, filament, queue, identity, tdd]
requires:
  - phase: 03-07
    provides: Generation-bound mentor credential lifecycle
provides:
  - Minimal administrator-created Invited Mentor and hidden private draft
  - Activation-purpose digest-only 14-day credential and typed encrypted mail
  - Protected creation page and private landing
affects: [03-09, 03-10, 03-11]
tech-stack:
  added: []
  patterns: [Original creator authorization without manufactured mentor proof, Dedicated activation event]
key-files:
  created:
    - app/Services/Mentors/CreateMentorAccount.php
    - app/Http/Controllers/MentorActivationController.php
    - app/Filament/Pages/CreateMentor.php
    - app/Mail/MentorActivationMail.php
    - app/Support/MentorActivationDestination.php
    - tests/Feature/MentorActivationTest.php
  modified:
    - app/Services/Mentors/ManageMentorInvitation.php
    - app/Services/Mentors/MentorMailDelivery.php
    - app/Jobs/SendMentorMail.php
    - routes/web.php
    - bootstrap/app.php
requirements-completed: []
actuals:
  tasks: 1
  commits: 2
plan_head_before: 4dbdce0
completed: 2026-10-20T08:58:31.605679+00:00
---

# Phase 3 Plan 8: Minimal administrator-created mentor and activation issuance

A fresh administrator starts with name and normalized email, optionally prefills valid private profile data, and sends a purpose-bound activation while the account remains Invited and hidden.

## Accomplishments

- Creation fixes Mentor role and Invited status, rejects existing identities/open credentials, and discards a strong random password secret immediately. No administrator-selected usable password, verification, mentor check, consent or approval is manufactured.
- Profile retains original creator authorization and private optional scalar/taxonomy fields. Invalid fields/categories reject atomically; original identity and immutable audit references remain explicit.
- Activation-purpose 14-day digest credential and dedicated encrypted after-commit mail use independent lifecycle/transport states and fresh recipient/account/status/purpose/generation checks. Queued stale jobs cancel; dispatch/provider failures preserve domain state with sanitized status.
- Protected admin page `/admin/create-mentor` and GET `/mentor-activations/{id}` render escaped data and private no-store/no-referrer responses. Encrypted HttpOnly proof cookie plus validated session ID avoids plaintext bearer forms/session/previous URL.

## TDD and verification

- RED `1812bc6`: successful authenticated dashboard lacked create-mentor navigation. Actual target1 test/3 assertions failed expected missing href; ignored timestamped JUnit/evidence passed canonical RED_EVIDENCE_OK.
- GREEN commit immediately precedes this summary and implements15 paths including26 activation tests.
- Combined activation, invitation, concurrency and mentor-mail run: **93 tests,1635 assertions passed**, with fail-on-empty/skipped/incomplete flags. Includes all26 new activation tests and prior generation/identity/process-race behavior.
- Repository Pint, PHP syntax and diff checks passed. No migration, package, external send or development reset was required.

## Deviations and next contracts

Necessary extra integration: `MentorActivationDestination` for encrypted proof continuation; no schema change. Parent executed privileged DB/Git checks after terminal executor handoff.

`CreateMentorAccount::execute(User,array,int): MentorInvitation`; `ManageMentorInvitation::issueActivation(User,MentorProfile,int,?string)`; `MentorMailDelivery::activation(...)`. Activation redemption and mentor-owned delayed completion remain Plan09. IntegratedSMTP/browser verification remains Plans10–11. Shared requirements are not marked complete early.

## Self-Check: PASSED

Created artifacts and RED/GREEN task commits exist. New issuance and prior invitation/mail/process tests pass. Actual activation and public eligibility are deliberately pending Plan09.
