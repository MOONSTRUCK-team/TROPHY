---
created: 2026-10-20
completed: 2026-10-21
status: complete
title: Clarify admin panel navigation and mentor workflows
area: ui
source: Phase 03 UAT test 4
scheduled_phase: 04
priority: first planned work
---

## Problem

The user passed the approved-profile and consent checks but found the admin panel unintuitive and unclear. They explicitly requested a follow-up task to improve clarity.

## Intended outcome

- Make navigation labels and page purposes understandable to an administrator without implementation knowledge.
- Clarify the distinction between inviting a mentor, creating a mentor account, reviewing profiles, and managing categories.
- Explain lifecycle, review, visibility and mail statuses, and make the next available action clear.
- Improve grouping, action labels, confirmations and empty states; validate the resulting workflows through human UAT.
- Preserve existing authorization, consent and credential rules.

## Already addressed

The admin panel is configured for light mode only, with the theme switcher hidden, per the user's immediate request. Phase04 plan01 delivered the consolidated workspace, independent statuses and separate full review/back context; both the initial clarity checkpoint and final screenshot checkpoint received user pass.

## Scheduling

User decision: "dodaj ga u sledeci korak". Include this work as the first plan of Phase 04, before discovery/request implementation. Keep this task pending until the improvement is implemented and verified.

## Completion evidence

04-01-SUMMARY.md, resolved 04-01-CHECKPOINT.md and 04-09-CHECKPOINT.md; MentorWorkspaceTest and the guarded composed browser journey passed. User opened the final admin/request screenshots and replied pass. Advisory UI polish remains documented in 04-UI-REVIEW.md; it does not reopen the confirmed clarity task.
