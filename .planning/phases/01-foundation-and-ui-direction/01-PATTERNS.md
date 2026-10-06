# Phase 1 — Pattern Map

No application code exists. This is a greenfield pattern map performed inline under the skill's Codex spawn restriction. There are no in-repository code excerpts or validated reusable components to quote.

| Planned responsibility | Existing analog | Planned pattern |
|---|---|---|
| Runtime/routes/build/test setup | None | Generated Laravel skeleton; preserve Git/planning/PDF |
| Public home/cards/navigation | None; reference evidence in .planning/intel/sources/ui-reference.md | Blade layout/cards, small Livewire navigation, public-only HomepagePreview seam |
| Schema/lifecycle specification | .planning/intel/constraints.md | docs/data-model.md; source rules separated from proposed refinements |
| Queue/scheduler/mail probe | None | Framework database queue and mailable, console entry, local SMTP capture |
| Test structure | None | Generated PHPUnit plus FoundationBoot/Homepage/Mail feature tests |

## Ownership

01-01 owns generated scaffolding and model/setup documentation in Wave 1. 01-02 owns homepage/controller/fixture/navigation/views/styles/web routes and UI docs in Wave 2. 01-03 owns console/mail config/env example/mail view/email tests/email docs in Wave 2. Later plans must preserve generated configuration from 01-01.

No existing behavioral conventions were inferred. Official framework examples in 01-RESEARCH.md are external guidance, not codebase analogs.
