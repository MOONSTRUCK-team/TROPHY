<?php

namespace App\Services\Opportunities;

use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class OpportunityDirectory
{
    private function publicQuery(): Builder
    {
        return Opportunity::where('status', 'published')->whereNotNull('published_at')->whereNull('archived_at');
    }

    public function browse(array $filters = [], int $page = 1): LengthAwarePaginator
    {
        $results = $this->publicQuery()->where('occurs_at', '>=', Carbon::now('Europe/Belgrade')->startOfDay()->utc())
            ->orderBy('occurs_at')->orderBy('id')->paginate(12, ['*'], 'page', $page);
        $results->setCollection($results->getCollection()->map(fn (Opportunity $item) => $this->project($item)));

        return $results;
    }

    private function project(Opportunity $item): array
    {
        return ['id' => $item->id, 'title' => $item->title, 'category' => $item->category,
            'short_description' => Str::limit($item->description, 180), 'source' => $item->source,
            'occurs_at' => $item->occurs_at->toISOString(),
            'date_label' => $item->category === 'event' ? 'Event date' : 'Application deadline',
            'date' => $item->occurs_at->setTimezone('Europe/Belgrade')->format('j M Y, H:i').' (Europe/Belgrade)',
            'url' => route('opportunities.show', $item->id)];
    }

    public function publicDetail(int $id): ?array
    {
        $item = $this->publicQuery()->whereKey($id)->first();
        if (! $item) {
            return null;
        }

        return $this->project($item) + ['description' => $item->description,
            'external_link' => Validator::make(['url' => $item->external_link], ['url' => ['required', 'url:http,https']])->passes() ? $item->external_link : null];
    }
}
