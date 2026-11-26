<?php

namespace App\Services\Opportunities;

use App\Models\Opportunity;
use App\Support\OpportunityVocabulary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OpportunityDirectory
{
    private function publicQuery(): Builder
    {
        return Opportunity::where('status', 'published')->whereNotNull('published_at')->whereNull('archived_at')
            ->where(fn ($query) => $query->whereNull('occurs_at')->orWhere('occurs_at', '>=', Carbon::now('Europe/Belgrade')->startOfDay()->utc()));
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
        if ($filters['q'] ?? '') {
            foreach (preg_split('/\s+/u', trim($filters['q'])) as $word) {
                $pattern = '%'.addcslashes($word, '\\%_').'%';
                $query->where(function ($search) use ($pattern) {
                    foreach (['title', 'organisation', 'description', 'summary', 'source', 'thematic_area'] as $column) {
                        $search->orWhereRaw($column.' ILIKE ?', [$pattern]);
                    }
                    $search->orWhereRaw('type_tags::text ILIKE ?', [$pattern])->orWhereRaw('eligible_regions::text ILIKE ?', [$pattern]);
                });
            }
        }
        if ($filters['type'] ?? '') {
            $type = $filters['type'];
            $query->where(fn ($types) => $types->where('resource_type', $type)
                ->orWhere(fn ($legacy) => $legacy->whereNull('resource_type')->where('category', $type)));
        }
        if ($filters['themes'] ?? []) {
            $query->whereIn('thematic_area', $filters['themes']);
        }
        foreach (['tags' => 'type_tags', 'regions' => 'eligible_regions'] as $filter => $column) {
            if ($filters[$filter] ?? []) {
                $query->where(function ($choices) use ($filters, $filter, $column) {
                    foreach ($filters[$filter] as $value) {
                        $choices->orWhereJsonContains($column, $value);
                    }
                });
            }
        }
        if ($filters['availability'] ?? '') {
            $query->where('availability_status', $filters['availability']);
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

        return match ($filters['sort'] ?? '') {
            'az' => $query->orderByRaw('lower(title)')->orderBy('id'),
            'newest' => $query->orderByRaw('source_date DESC NULLS LAST')->orderByDesc('id'),
            default => $query->orderBy('occurs_at')->orderBy('id'),
        };
    }

    public function homepage(): array
    {
        return $this->listing([])->limit(3)->get()->map(fn (Opportunity $item) => $this->project($item))->all();
    }

    private function project(Opportunity $item): array
    {
        $result = ['id' => $item->id, 'title' => $item->title, 'category' => $item->category,
            'short_description' => $item->summary ?: Str::limit($item->description, 180), 'source' => $item->source,
            'occurs_at' => $item->occurs_at?->toISOString(),
            'starts_at' => $item->starts_at?->toISOString(),
            'start_date' => $item->starts_at?->setTimezone('Europe/Belgrade')->format('d.m.Y.'),
            'date_label' => $item->category === 'event' ? 'Event date' : 'Application deadline',
            'date' => $item->occurs_at?->setTimezone('Europe/Belgrade')->format('d.m.Y.'),
            'url' => route('opportunities.show', $item->id)];
        if ($item->resource_type || $item->thematic_area || $item->type_tags || $item->eligible_regions || $item->organisation || $item->summary || $item->status_notes || $item->availability_status !== 'unverified') {
            $result += ['type_label' => OpportunityVocabulary::ENTRY_TYPES[$item->resource_type ?: $item->category] ?? ucfirst($item->category),
                'thematic_area' => $item->thematic_area, 'type_tags' => $item->type_tags, 'eligible_regions' => $item->eligible_regions,
                'organisation' => $item->organisation, 'status_notes' => $item->status_notes,
                'availability_label' => OpportunityVocabulary::AVAILABILITY[$item->availability_status] ?? OpportunityVocabulary::AVAILABILITY['unverified'],
                'availability_status' => $item->availability_status, 'submitted_by' => $item->submitted_by,
                'source_date' => $item->source_date?->format('d.m.Y.'), 'last_verified_at' => $item->last_verified_at?->format('d.m.Y.')];
        }

        return $result;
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
