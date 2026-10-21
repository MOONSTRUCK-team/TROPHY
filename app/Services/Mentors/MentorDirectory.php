<?php

namespace App\Services\Mentors;

use Illuminate\Pagination\LengthAwarePaginator;

class MentorDirectory
{
    public function __construct(private MentorPublication $publication) {}

    public function browse(int $page = 1): LengthAwarePaginator
    {
        $results = $this->publication->candidates()->orderBy('full_name')->orderBy('id')->paginate(12, ['mentor_profiles.*'], 'page', $page);
        // Recheck publication under fresh locks; only allowlisted arrays reach a view.
        $results->setCollection($results->getCollection()->map(fn ($profile) => $this->publication->project($profile))->filter()->values());

        return $results;
    }
}
