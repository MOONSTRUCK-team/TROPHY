---
phase: 04-mentor-discovery-and-mentorship-requests
reviewed: 2026-10-21T10:34:13Z
depth: standard
files_reviewed: 79
files_reviewed_list:
  - app/Console/Commands/ProcessDueMentorshipRequests.php
  - app/Console/Commands/RecoverMentorshipRequestMailAttempts.php
  - app/Enums/MentorshipRequestStatus.php
  - app/Filament/Pages/CreateMentor.php
  - app/Filament/Pages/MentorInvitations.php
  - app/Filament/Pages/MentorReview.php
  - app/Filament/Pages/MentorReviews.php
  - app/Filament/Pages/MentorTaxonomies.php
  - app/Http/Controllers/Auth/LoginController.php
  - app/Http/Controllers/Auth/VerificationController.php
  - app/Http/Controllers/MentorDirectoryController.php
  - app/Http/Controllers/MentorshipRequestController.php
  - app/Http/Controllers/RequesterProfileController.php
  - app/Http/Requests/StoreMentorshipRequestRequest.php
  - app/Jobs/SendMentorshipRequestMail.php
  - app/Mail/MentorshipRequestMail.php
  - app/Models/MentorshipRequest.php
  - app/Models/MentorshipRequestMailAttempt.php
  - app/Providers/Filament/AdminPanelProvider.php
  - app/Services/Mentors/MentorDirectory.php
  - app/Services/Mentors/MentorPublication.php
  - app/Services/MentorshipRequests/AcceptedContactCard.php
  - app/Services/MentorshipRequests/CancelMentorshipRequest.php
  - app/Services/MentorshipRequests/CreateMentorshipRequest.php
  - app/Services/MentorshipRequests/DecideMentorshipRequest.php
  - app/Services/MentorshipRequests/MentorshipRequestContext.php
  - app/Services/MentorshipRequests/MentorshipRequestMailDelivery.php
  - app/Services/MentorshipRequests/MentorshipRequestProjection.php
  - app/Services/MentorshipRequests/ProcessDueMentorshipRequests.php
  - app/Support/SafeAccountDestination.php
  - bootstrap/app.php
  - database/migrations/2026_10_20_040001_create_mentorship_requests.php
  - database/migrations/2026_10_20_040002_create_mentorship_request_mail_attempts.php
  - docs/architecture.md
  - docs/communication-scope.md
  - docs/data-model.md
  - docs/email-operations.md
  - docs/wireframes.md
  - resources/css/app.css
  - resources/css/filament/admin/theme.css
  - resources/js/app.js
  - resources/views/account/mentor-profile.blade.php
  - resources/views/account/profile.blade.php
  - resources/views/components/accepted-contact-card.blade.php
  - resources/views/components/mentor-card.blade.php
  - resources/views/filament/pages/components/mentor-workspace-tabs.blade.php
  - resources/views/filament/pages/create-mentor.blade.php
  - resources/views/filament/pages/mentor-invitations.blade.php
  - resources/views/filament/pages/mentor-review.blade.php
  - resources/views/filament/pages/mentor-reviews.blade.php
  - resources/views/filament/pages/mentor-taxonomies.blade.php
  - resources/views/home.blade.php
  - resources/views/livewire/public-navigation.blade.php
  - resources/views/mail/mentorship-request.blade.php
  - resources/views/mentors/index.blade.php
  - resources/views/mentors/show.blade.php
  - resources/views/mentorship-requests/incoming.blade.php
  - resources/views/mentorship-requests/index.blade.php
  - resources/views/mentorship-requests/show.blade.php
  - resources/views/privacy.blade.php
  - routes/console.php
  - routes/web.php
  - tests/Browser/phase-four-acceptance.cjs
  - tests/Browser/run-phase-four-acceptance.cjs
  - tests/Feature/FoundationHomepageTest.php
  - tests/Feature/MentorActivationTest.php
  - tests/Feature/MentorDiscoveryTest.php
  - tests/Feature/MentorReviewTest.php
  - tests/Feature/MentorWorkspaceTest.php
  - tests/Feature/MentorshipConcurrencyTest.php
  - tests/Feature/MentorshipMailTest.php
  - tests/Feature/MentorshipPrivacyTest.php
  - tests/Feature/MentorshipRequestTest.php
  - tests/Feature/MentorshipTimingTest.php
  - tests/Feature/PhaseFourAcceptanceTest.php
  - tests/Feature/PhaseFourInterfaceTest.php
  - tests/Support/MentorshipFixtures.php
  - tests/Support/mentorship-browser-fixture.php
  - tests/Support/mentorship-race-worker.php
scope_status: degraded
scope_source: phase-range
scope_reason: no-task-commit-rows
diff_base: c6446152e4d9e2ed41668325357af116828127cb
findings:
  critical: 1
  warning: 1
  info: 0
  total: 2
status: issues_found
---

# Phase 04: Code Review Report

**Reviewed:** 2026-10-21T10:34:13Z  
**Depth:** standard  
**Files reviewed:** 79  
**Status:** issues_found

## Summary

The request mail worker permits private messages and accepted contacts to pass through a logging transport. The persisted mail reservation also has an unrecoverable gap before initial enqueue. These are source-derived findings; no database, SMTP, browser or regression processes were run during this review.

Scope came from the supplied evaluation-scope resolver output. Its status is **degraded** because task-commit rows are unavailable; the resolver conservatively used the Phase 04 commit range beginning after `c6446152e4d9e2ed41668325357af116828127cb`. No missing-on-disk, outside-union or unreachable entries were reported. All five documents in 04-09-SUMMARY are included. Nine plans/summaries, requirements and phase context supplied the intended contracts; referenced services and framework mail transport were checked where needed. No project AGENTS.md or project-local .agents/.codex skills directories exist. No structural pre-pass or external-reviewer evidence was supplied.

Previously reported passing tests and usability feedback are context, not a substitute for review. This report does not repeat advisory visual findings or claim production/inbox/accessibility certification. Source files were not modified.

## Narrative Findings (AI reviewer)

### Critical Issues

### CR-01: Request worker logs private bodies and falsely records non-delivery transports as submitted

**Classification:** BLOCKER  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Jobs/SendMentorshipRequestMail.php:41-42`

**Issue:** The worker calls `Mail::to(...)->send(...)` with the unrestricted default mailer, then marks the attempt submitted. The repository's `config/mail.php:22` defaults to `log`. Laravel's installed `Illuminate/Mail/Transport/LogTransport.php:35-56` converts the complete message to text, writes it with the logger and returns successfully. Consequently a valid new-request job writes the full original private request message into general application logs; accepted jobs write counterpart contact email/phone. Neither sends email, yet both become submitted. Selecting an array mailer similarly claims submission without a transport; selecting a failover mailer containing log can disclose content after an SMTP outage.

This is an existing configuration supported by the checkout, not an invented provider failure. The adjacent account and mentor workers already prevent it with an explicit delivery-transport allowlist. The new worker omitted that boundary. It violates the Phase 04 prohibition against messages in general logs and the documented SMTP-submission status meaning. Encryption of the queued reference does not protect the body once the mail transport receives it.

**Fix:** Apply the same fail-closed transport policy as SendAccountMail/SendMentorMail before calling any mailer, preserving the sanitized exception and leaving submitted_at unset on rejection. Prefer a shared policy so the three workers cannot drift. For example:

```php
$mailer = config('mail.default');
$transport = config("mail.mailers.$mailer.transport");
if (! in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
    throw new \RuntimeException('Request mail requires a delivery transport.');
}
Mail::mailer($mailer)->to($attempt->recipient)->send($mail);
$attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
```

Add focused tests for log, array and failover-to-log rejection with a spy asserting that no transport/logger receives the sensitive mailable and the attempt never becomes submitted. Existing fake-mail tests should configure a permitted delivery transport; the isolated browser runner can keep array mail because it does not drain the queue.

### Warnings

### WR-01: A committed reservation before initial enqueue cannot be recovered

**Classification:** WARNING  
**File:** `/Users/veljko/Arbeit/TROPHY/app/Services/MentorshipRequests/MentorshipRequestMailDelivery.php:29-34`  
**Related:** `/Users/veljko/Arbeit/TROPHY/app/Services/MentorshipRequests/MentorshipRequestMailDelivery.php:99-107`; `/Users/veljko/Arbeit/TROPHY/app/Console/Commands/RecoverMentorshipRequestMailAttempts.php:25-28`

**Issue:** The domain transaction commits the unique event row as queued with enqueue_attempts=0, but the only initial enqueue trigger is an in-memory afterCommit callback. If the HTTP/scheduler process exits after that commit and before the callback completes its enqueue transaction, the durable result is the event row with no database job. The same state results if the enqueue transaction rolls back before its inner dispatch catch is reached, such as failure while acquiring the context locks.

The recovery batch selects only failed/enqueue rows. Even an operator specifying the exact attempt UUID calls enqueue with recovery=true, whose guard rejects this queued/zero-attempt row. The unique existing event is not reserved again, and terminal accepted/declined/expired outcomes have no later transition that retries it. Required notifications can therefore remain labelled queued indefinitely with no reachable recovery command. This is separate from the documented at-least-once crash window after SMTP acceptance.

**Fix:** Make the persisted un-enqueued state an explicit recoverable outbox state. A small change can allow the bounded recovery command to select queued rows with enqueue_attempts=0, and permit those rows through enqueue's recovery guard under the existing canonical locks. The initial callback and recovery must both check that state after locking and atomically insert the database job with incrementing the counter, so one wins and the other no-ops. Keep the existing event identity, fresh eligibility checks, retry budget and exclusions for submitted/cancelled/submission failures. Use an age/grace threshold if needed to avoid scanning callbacks still executing normally; document this recovery case.

Add a committed-reservation/no-job test and a competing initial-callback/recovery test proving one job, one original event and truthful counters. No process-kill experiment was performed during this review; the unreachable state is established by the commit/callback ordering and both recovery predicates in the source.

---

_Reviewer: gsd-code-reviewer_  
_Depth: standard_

