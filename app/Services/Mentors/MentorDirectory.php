<?php

namespace App\Services\Mentors;

use App\Enums\MentorAvailability;
use Illuminate\Pagination\LengthAwarePaginator;

class MentorDirectory
{
    public function __construct(private MentorPublication $publication) {}

    public function homepage(): array
    {
        return $this->publication->candidates()->orderBy('full_name')->orderBy('id')->limit(3)->get()
            ->map(fn ($profile) => $this->publication->project($profile))->filter()
            ->map(fn ($mentor) => [
                'name' => $mentor['full_name'], 'organization' => $mentor['organization'],
                'expertise' => implode(' · ', array_column($mentor['expertise_areas'], 'name')),
                'support' => implode(' · ', array_column($mentor['support_types'], 'name')),
                'availability' => MentorAvailability::from($mentor['availability'])->label(),
                'url' => route('mentors.show', $mentor['id']),
            ])->values()->all();
    }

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
        // Every selected category is required, within and across filter groups.
        foreach (['expertise' => ['expertiseAreas', 'expertise_areas'], 'industries' => ['industryDomains', 'industry_domains'], 'support' => ['supportTypes', 'support_types']] as $group => [$relation, $table]) {
            foreach ($filters[$group] ?? [] as $id) {
                $query->whereHas($relation, fn ($q) => $q->where('active', true)->where($table.'.id', $id));
            }
        }
        $results = $query->orderBy('full_name')->orderBy('id')->paginate(12, ['mentor_profiles.*'], 'page', $page);
        $results->appends($filters)->fragment('mentor-results');
        // Recheck publication under fresh locks; only allowlisted arrays reach a view.
        $results->setCollection($results->getCollection()->map(fn ($profile) => $this->publication->project($profile))->filter()->values());

        return $results;
    }
}
