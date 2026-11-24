<?php

namespace App\Services\Opportunities;

use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\OpportunityVocabulary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ImportResourcesHub
{
    public function import(User $administrator, bool $dryRun = false): array
    {
        abort_unless($administrator->isAdministrator(), 403);
        $rows = json_decode(file_get_contents(database_path('data/trophy-resources-hub.json')), true, flags: JSON_THROW_ON_ERROR);
        $ids = array_column($rows, 'id');
        if (count($rows) !== 85 || count(array_unique($ids)) !== 85) {
            throw new \RuntimeException('Expected 85 unique source records.');
        }
        // Validate the complete source before writing any records.
        foreach ($rows as $row) {
            Validator::make($row, [
                'id' => ['required', 'regex:/^(FO|RES)-[0-9]{3}$/'],
                'type' => ['required', Rule::in(['Funding Opportunity', 'Innovation Resource'])],
                'title' => ['required', 'string', 'max:200'], 'org' => ['required', 'string', 'max:255'],
                'category' => ['required', Rule::in(OpportunityVocabulary::THEMES)],
                'tags' => ['required', 'array'], 'tags.*' => [Rule::in(OpportunityVocabulary::TAGS)],
                'regions' => ['required', 'array'], 'regions.*' => [Rule::in(OpportunityVocabulary::REGIONS)],
                'summary' => ['required', 'string', 'max:2000'], 'description' => ['present', 'string', 'max:10000'],
                'url' => ['required', 'url:http,https', 'max:2048'], 'notes' => ['present', 'string', 'max:4000'],
                'source' => ['required', 'string', 'max:255'], 'by' => ['required', 'string', 'max:255'],
                'date' => ['required', 'date_format:Y-m-d'],
            ])->validate();
        }

        return DB::transaction(function () use ($rows, $administrator, $dryRun) {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('trophy-resources-hub-import'))");
            $administrator = User::whereKey($administrator->id)->lockForUpdate()->firstOrFail();
            abort_unless($administrator->isAdministrator(), 403);
            $existing = Opportunity::whereIn('import_key', array_map(fn ($row) => 'resources-hub:'.$row['id'], $rows))->pluck('import_key')->all();
            $result = ['created' => 0, 'skipped' => 0, 'funding' => 0, 'resources' => 0, 'closed' => 0, 'dry_run' => $dryRun];
            foreach ($rows as $row) {
                $key = 'resources-hub:'.$row['id'];
                if (in_array($key, $existing, true)) {
                    $result['skipped']++;
                    continue;
                }
                $funding = $row['type'] === 'Funding Opportunity';
                $closed = in_array($row['id'], ['FO-028', 'FO-029'], true);
                $result[$funding ? 'funding' : 'resources']++;
                $result['closed'] += (int) $closed;
                $result['created']++;
                if ($dryRun) {
                    continue;
                }
                $title = $row['title'];
                $organisation = $row['org'];
                $notes = $row['notes'];
                if (in_array($row['id'], ['RES-005', 'RES-006'], true)) {
                    [$title, $organisation] = [$organisation, $title];
                    $notes = 'Programme and organisation fields were corrected during import using the supplied description.';
                } elseif ($row['id'] === 'RES-001') {
                    $title = 'Route2Launch';
                    $organisation = $row['title'];
                    $notes = 'Programme and organisation fields were corrected during import using the supplied description.';
                }
                $url = $row['id'] === 'RES-013' ? 'https://www.linkedin.com/company/102332594/' : $row['url'];
                if ($row['id'] === 'RES-013') {
                    $notes = trim($notes.' The submitted LinkedIn admin link was changed to its public company page.');
                }
                $record = new Opportunity([
                    'title' => $title, 'category' => $funding ? 'funding' : 'program', 'resource_type' => $funding ? 'funding' : 'resource',
                    'thematic_area' => $row['category'], 'type_tags' => $row['tags'], 'eligible_regions' => $row['regions'],
                    'organisation' => $organisation, 'summary' => $row['summary'], 'description' => $row['description'] ?: $row['summary'],
                    'source' => $row['source'], 'submitted_by' => $row['by'], 'source_date' => $row['date'],
                    'external_link' => $url, 'status_notes' => $notes ?: null, 'availability_status' => $closed ? 'closed' : 'unverified',
                    'starts_at' => null, 'occurs_at' => null,
                ]);
                $record->forceFill(['created_by' => $administrator->id, 'status' => 'published', 'published_at' => now(), 'import_key' => $key])->save();
                AdminActionLog::create([
                    'actor_id' => $administrator->id, 'performed_by' => $administrator->id, 'action' => 'opportunity_imported',
                    'target_type' => 'opportunity', 'target_id' => $record->id, 'target_label' => $record->title,
                    'target_snapshot' => $record->only(['id', 'title', 'category', 'resource_type', 'source', 'source_date', 'import_key', 'status', 'availability_status']),
                    'note' => 'Imported from the partner Resources Hub workbook and reference website; availability has not been independently verified.', 'created_at' => now(),
                ]);
            }

            return $result;
        });
    }
}
