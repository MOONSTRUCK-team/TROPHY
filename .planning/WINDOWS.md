---
schema_version: 1
open_count: 0
waived_count: 0
fixed_count: 1
total_count: 1
last_updated: 2026-10-19T15:25:19Z
---

# Broken Windows Ledger

> Cross-phase defect register. With `workflow.windows_enforce` enabled, `/gsd-ship` blocks while `open_count > 0`.
> Waive with `gsd-tools windows waive <id> "<reason>"` (reason required).
> Mark fixed with `gsd-tools windows fixed <id>`.

| id | phase | kind | file | line | description | status | reason | recorded_at | resolved_at |
|----|-------|------|------|------|-------------|--------|--------|-------------|-------------|
| 1 | 03 | stub | resources/views/account/mentor-profile.blade.php | 25 | Draft tracer intentionally shows taxonomy preparation guidance; Plan 03-02 supplies active taxonomy controls and completion. | fixed | Plan 03-02 implements active taxonomy controls and completion; verified by 26 passing tests. | 2026-10-19T13:30:13.057Z | 2026-10-19T15:25:19Z |

````json
[
  {
    "id": 1,
    "kind": "stub",
    "phase": "03",
    "file": "resources/views/account/mentor-profile.blade.php",
    "line": 25,
    "description": "Draft tracer intentionally shows taxonomy preparation guidance; Plan 03-02 supplies active taxonomy controls and completion.",
    "status": "fixed",
    "reason": "Plan 03-02 implements active taxonomy controls and completion; verified by 26 passing tests.",
    "recorded_at": "2026-10-19T13:30:13.057Z",
    "resolved_at": "2026-10-19T15:25:19Z",
    "milestone": "v1.0"
  }
]
````
