<?php

namespace App\Services\Opportunities;

use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OpportunityDirectory
{
    private function publicQuery(): Builder
    {
        return Opportunity::where('status', 'published')->whereNotNull('published_at')->whereNull('archived_at');
    }

    public function browse(array $filters = [], int $page = 1): LengthAwarePaginator
    {
        $results = $this->listing($filters)->paginate(12, ['*'], 'page', $page);
        $results->appends(array_filter($filters, fn ($value) => $value !== '' && $value !== false))->fragment('opportunity-results');
        $results->setCollection($results->getCollection()->map(fn (Opportunity $item) => $this->project($item)));

        return $results;
    }

    private function listing(array $filters): Builder
    {
        $query = $this->publicQuery();
        $cutoff = Carbon::now('Europe/Belgrade')->startOfDay()->utc();
        if (! ($filters['include_past'] ?? false)) {
            $query->where('occurs_at', '>=', $cutoff);
        }
        if ($filters['category'] ?? '') {
            $query->where('category', $filters['category']);
        }
        if ($filters['from'] ?? '') {
            $query->where('occurs_at', '>=', Carbon::parse($filters['from'], 'Europe/Belgrade')->startOfDay()->utc());
        }
        if ($filters['to'] ?? '') {
            // An exclusive next-day bound includes every instant of the selected local day, including DST days.
            $query->whereRaw('COALESCE(starts_at, occurs_at) < ?', [Carbon::parse($filters['to'], 'Europe/Belgrade')->startOfDay()->addDay()->utc()]);
        }

        return $query->orderByRaw('CASE WHEN occurs_at >= ? THEN 0 ELSE 1 END ASC', [$cutoff])
            ->orderByRaw('CASE WHEN occurs_at >= ? THEN occurs_at END ASC', [$cutoff])
            ->orderByRaw('CASE WHEN occurs_at < ? THEN occurs_at END DESC', [$cutoff])->orderBy('id');
    }

    public function homepage(): array
    {
        return $this->listing([])->limit(3)->get()->map(fn (Opportunity $item) => $this->project($item))->all();
    }

    private function project(Opportunity $item): array
    {
        return ['id' => $item->id, 'title' => $item->title, 'category' => $item->category,
            'short_description' => Str::limit($item->description, 180), 'source' => $item->source,
            'occurs_at' => $item->occurs_at->toISOString(),
            'starts_at' => $item->starts_at?->toISOString(),
            'start_date' => $item->starts_at?->setTimezone('Europe/Belgrade')->format('d.m.Y.'),
            'date_label' => $item->category === 'event' ? 'Event date' : 'Application deadline',
            'date' => $item->occurs_at->setTimezone('Europe/Belgrade')->format('d.m.Y.'),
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
