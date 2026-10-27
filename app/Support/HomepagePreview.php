<?php

namespace App\Support;

use App\Services\Mentors\MentorDirectory;
use App\Services\Opportunities\OpportunityDirectory;
use Illuminate\Support\Arr;

class HomepagePreview
{
    public function data(): array
    {
        $samples = app()->environment(['local', 'testing']) && config('homepage.samples_enabled', true);

        return [
            'samples' => $samples,
            'mentors' => $samples ? $this->rank(config('homepage.mentors', []), 'request_count', ['id', 'name', 'organization', 'expertise', 'support', 'availability']) : app(MentorDirectory::class)->homepage(),
            'opportunities' => $samples ? $this->rank(config('homepage.opportunities', []), 'click_count', ['id', 'title', 'category', 'description', 'date']) : app(OpportunityDirectory::class)->homepage(),
        ];
    }

    private function rank(array $items, string $metric, array $publicFields): array
    {
        usort($items, fn (array $a, array $b): int => (($b[$metric] ?? 0) <=> ($a[$metric] ?? 0)) ?: (($a['id'] ?? 0) <=> ($b['id'] ?? 0)));

        return array_map(fn (array $item): array => Arr::only($item, $publicFields), $items);
    }
}
