# Phase 2 — Pattern Map

Scouted inline. Existing sources are tracked; new symbols are proposals.

| New responsibility | Closest existing source | Reuse / difference |
|---|---|---|
| Account model, role/status | app/Models/User.php | Keep hashed cast/hidden password; add explicit protected role/status/consent/version. |
| Public account form | resources/views/components/layout.blade.php | Reuse shell/tokens; new CSRF form fields and errors. |
| Auth-aware navigation | app/Livewire/PublicNavigation.php | Preserve responsive menu/focus behavior; show profile/settings and POST logout. |
| Protected controller | app/Http/Controllers/Controller.php | Laravel session auth/middleware; no existing account controller to copy. |
| Draft profile persistence | database/migrations/0001_01_01_000000_create_users_table.php | Add forward migrations; no existing profile implementation. |
| Behavior tests | tests/Feature/FoundationBootTest.php, tests/Feature/FoundationHomepageTest.php | Follow PHPUnit/RefreshDatabase style; new session/race tests need committed shared DB fixtures. |
| Minimum administrator tools | No app-level analog | Filament 5 installed contracts verified locally; configure active admin access on every path. |
| Recovery token handling | No app-level analog | Laravel broker is the framework primitive; app adds shared row lock and audited manual handoff. |

New files/classes are enumerated in PLAN.md; do not edit vendor implementation.
