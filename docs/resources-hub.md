# Funding opportunities and innovation resources

The 2026-11-24 partner import contains 85 records: 29 funding opportunities and 56
innovation resources. The supplied `TROPHY_Funding_Innovation_Resources_Hub_UNIFIED
(1).xlsx` workbook's **Resources Hub Data** and **Field Guide** sheets are the source;
the reference is https://fantastic-fenglisu-01ece9.netlify.app/.

The reference site's embedded English dataset was compared with all workbook rows.
It normalises four website addresses and represents four missing descriptions as empty
strings. The tracked source snapshot is `database/data/trophy-resources-hub.json`.
The importer uses each original `FO-###` / `RES-###` identifier as a stable, namespaced
`import_key`, preserving the application's numeric primary keys.

## Search and display

Public opportunities support keyword search, record type, thematic areas, support/resource
tags, eligible countries/regions, availability, date bounds, and sorting. Multiple choices
within a group match any selected option; separate groups must all match. Existing
funding, event, and program records and their old category URLs remain supported.
All filter labels and source descriptions are English; organisation/programme brand names
remain as supplied. Cards show the supplied summaries and detail pages retain attribution
and source notes. Administrators can edit the new fields in the opportunity editor.

Mentor proposals and administrator creation use the same four-way opportunity/resource
type choice: funding opportunity, innovation resource, event, or program. Both forms
offer the shared thematic area, support/resource tags, country/region and availability
options. The server derives the storage classification from the chosen type, preserves
the metadata through review, and displays it for events/programs as well as hub resources.
Only funding/resources can omit their deadline; events/programs require a date, and a
start date always requires an end date/deadline. Mentor proposals remain private until
administrator approval. Sorting and date-range search controls belong to browsing.

The spreadsheet **Date** is a submission/research date, never an application deadline.
All imported deadlines and independent verification timestamps remain null. Undated
published resources are discoverable and are not automatically expired; applying date
bounds matches only dated records. Source eligibility is preserved, including
`Not specified`; no broader country eligibility is inferred from `Europe`.

`FO-028` (Start from Knowledge) and `FO-029` (Linha IFIC Deep Tech) are published with
explicit **Closed — check for a new call** labels because the supplied status notes
identify closed calls. Other imports show **Check provider for availability**. The
import does not assert current funding availability or independently verify provider
terms. The supplied detailed status notes remain visible.

The importer corrects the source's explicit programme/organisation swaps for `RES-001`,
`RES-005`, and `RES-006`, recording a note, and changes `RES-013`'s LinkedIn admin URL
to its public company path. The four entries without full descriptions use their supplied
English card summaries and retain their missing-description notes.

## Import and deployment

Deploy the code and schema migration before importing undated records. The Heroku release
process runs schema migrations before switching web/worker processes. Back up the destination
database first. Then run from a configured production application environment:

```sh
php artisan trophy:import-resources-hub --administrator='<existing-admin-email>' --dry-run
php artisan trophy:import-resources-hub --administrator='<existing-admin-email>'
```

The command requires an existing active administrator, validates every source row before
writing, serialises concurrent imports, and imports in one transaction. Every created
opportunity has an `opportunity_imported` activity entry. It sends no emails. Repeating
the import skips existing keys and preserves administrator edits. Deleted source imports
can be created again by an intentional subsequent import; this is not a recurring sync.

When the operator has only remote database access, a local application configured exclusively
for that connection can execute the same service after deployment; the private destination
credentials and backup artifacts must stay out of Git.

Validation: `ResourcesHubTest` covers all 85 source records, dry run, duplicate prevention,
manual-edit preservation, filters and pagination, closed labels, safe text rendering,
undated resource expiry, and administrator editing. Existing opportunity lifecycle,
date-range, administration, and mentor review tests remain relevant.
