# Operational reports

Source: TROPHY Networking Platform Product Summary v1.1, §3.12 (Reports), page 9. The repository's [original document extraction](../.planning/intel/sources/product-summary-v1.1.txt) preserves the source text.

The document asks for operational visibility, date-range filters and CSV export across five groups:

- Users and profile completeness.
- Mentor joining paths, approvals and invitations.
- Request outcomes, response time, requester type, expertise and support type.
- Opportunity categories, publication status and upcoming deadlines.
- Administrative activity.

Reports uses five tabs, shared dates, simple totals/tables and one CSV button. Charts are optional under §3.13 and are outside this implementation.

Date rules remain as agreed: registered accounts with current enabled/profile state; mentor account creation and original invitation issuance; submitted requests with current outcomes; publication dates for opportunity counts, actual dates for upcoming deadlines; action dates for administrative activity. Date ranges include both selected Europe/Belgrade days. Response time includes acceptance/decline only. Expertise uses current mentor categories; multi-category totals can overlap. Submitted mail means SMTP acceptance, not inbox delivery.

The user confirmed functional acceptance on 2026-10-27 and requested the simpler presentation. Technical date/cohort explanations live here rather than filling the report page. CSV exports the applied report using four columns: Section, Metric, Group and Value. It uses the same plain labels as the screen, omits inapplicable profile rows, and leaves out repeated technical metadata. Response-time labels include hours; dates inside CSV remain ISO dates, while visible dates use day–month–year.
