<?php

namespace App\Services\Mentors;

use Illuminate\Pagination\LengthAwarePaginator;

class MentorDirectory
{
    public function __construct(private MentorPublication $publication) {}

    public function browse(array $filters = [], int $page = 1): LengthAwarePaginator
    {
        $query = $this->publication->candidates();
        if (($filters['search'] ?? '') !== '') {
            $literal = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
            $query->where(function ($query) use ($literal) {
                foreach (['full_name', 'organization', 'job_title', 'biography'] as $field) {
                    $query->orWhere($field, 'ilike', $literal);
                }
            });
        }
        foreach ($filters['expertise'] ?? [] as $id) {
            $query->whereHas('expertiseAreas', fn ($q) => $q->where('active', true)->where('expertise_areas.id', $id));
        }
        // Industry and support choices are alternatives within a group; groups combine with AND.
        foreach (['industries' => ['industryDomains', 'industry_domains'], 'support' => ['supportTypes', 'support_types']] as $group => [$relation, $table]) {
            if ($filters[$group] ?? []) {
                $query->whereHas($relation, fn ($q) => $q->where('active', true)->whereIn($table.'.id', $filters[$group]));
            }
        }
        $results = $query->orderBy('full_name')->orderBy('id')->paginate(12, ['mentor_profiles.*'], 'page', $page);
        $results->appends($filters);
        // Recheck publication under fresh locks; only allowlisted arrays reach a view.
        $results->setCollection($results->getCollection()->map(fn ($profile) => $this->publication->project($profile))->filter()->values());

        return $results;
    }
}
