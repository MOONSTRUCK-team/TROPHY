---
phase: "02"
slug: accounts-and-requester-profiles
status: approved
created: "2026-10-09"
shadcn_initialized: false
preset: none
---
# Phase 2 — UI Design Contract

Existing styling and empty/incomplete forms, field errors, responsive navigation and wrapping long text explicitly confirmed by the user. Authoring and checking performed inline under the Codex adapter; no independent checker claim.

## Design System
Tool: none. Blade/Livewire public shell with existing Tailwind/CSS tokens; administrator tools use installed Filament 5. No new component registry or external font. System sans-serif.

## Spacing Scale
4, 8, 16, 24, 32, 48, 64px. Account forms use these tokens. Existing public shell remains the agreed visual reference. A minimum 44px control height is an accessibility size exception, not a spacing token.

## Typography
| Role | Size | Weight | Line height |
|---|---|---|---|
| Label | 14px | 600 | 1.5 |
| Body | 16px | 400 | 1.6 |
| Section heading | 24px | 600 | 1.2 |
| Page heading | 32px | 600 | 1.2 |

Account screens use two weights; the existing brand wordmark/public hero and installed Filament defaults retain their prior styling.

## Color
60% dominant white #FFFFFF; 30% secondary surface #FAF9FB; 10% brand accent #C3317D. Text #2F3742, muted #59616C, borders #E5E4E8. Accent reserved for primary form buttons, role-choice borders, active navigation and focus indication. #A52667 is the semantic error/action emphasis already used by the application. No account deletion action is in scope.

## Visual Hierarchy
Page title precedes guidance, status/error summary, labeled form and one primary action. Profile completion status is the main form guidance. Administrator assistance places identity confirmation before issuing a recovery link or changing login email. All actions have text labels.

## Copywriting Contract
| Element | Copy |
|---|---|
| Registration | Create account |
| Profile action | Save profile |
| Password action | Change password |
| Recovery action | Set new password |
| Admin actions | Create recovery link / Change login email |
| Empty profile | Your profile is incomplete. Add the following before requesting mentorship. |
| Complete profile | Your profile is complete. |
| Empty taxonomy | Industry categories are being prepared. You can save your progress now. |
| Form error | Please correct the following fields. Retain non-secret supplied values and name each invalid field. |
| Recovery error | This recovery link is invalid or expired. Contact the administrator for a new link. |
| Support unavailable | Administrator contact details are being prepared. Contact the organization directly for account assistance. |
| Credential revocation | Explain that other sessions end on password change; all sessions end on administrator recovery/login email correction. Identity checkbox and explicitly named action confirm administrative mutations. |

## UI Considerations
User confirmed element kinds: account forms and controls; profile missing-field lists; account navigation; static support instructions. No media uploads or real-time content in Phase 2.

| Category | Element(s) | Status | Resolution |
|---|---|---|---|
| empty | Forms, missing fields | covered | Draft forms initialize contact email; missing fields render named links. Empty taxonomy uses Copywriting Contract guidance. |
| loading | Forms, controls, navigation | covered | Standard navigation/submission remains browser-native; admin Livewire buttons disable while their action is pending. |
| error | Forms, controls, navigation | covered | Escaped error summary and field errors preserve non-secret input; invalid recovery has generic guidance. Navigation uses existing safe routes. |
| populated | Missing-field lists | covered | Every missing required field renders once, linked to its input. |
| partial | Forms, missing fields | covered | Valid partial data saves using the single Save profile action; completion status comes from current required values. |
| overflow | Lists, navigation, static text | covered | Single-column mobile forms and wrapping text avoid horizontal document overflow at 390/768/1280px. |
| zero-one-many | Missing-field lists | covered | Zero missing fields shows complete guidance; one or many renders a semantic list without empty bullets. |
| long-text | Forms, controls, navigation, static text | covered | Character limits constrain values, text wraps, textareas resize vertically; long admin URLs wrap within their panel. |

## Registry Safety
No third-party registries or fetched component blocks. Installed Composer Filament package is the existing application dependency.

## Checker Sign-Off
Inline review: Copywriting PASS; Visuals PASS; Color PASS; Typography PASS; Spacing PASS; Registry Safety PASS; Inventory Provenance PASS (Tool none; no recalled inventory). Approved 2026-10-09. Implementation/browser verification remains required; this approval is a design contract, not a claim of completed implementation.
