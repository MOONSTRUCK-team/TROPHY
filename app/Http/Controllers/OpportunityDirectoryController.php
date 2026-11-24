<?php

namespace App\Http\Controllers;

use App\Services\Opportunities\OpportunityDirectory;
use App\Support\OpportunityVocabulary;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OpportunityDirectoryController extends Controller
{
    public function index(Request $request, OpportunityDirectory $directory)
    {
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'category' => ['nullable', 'string', 'in:funding,event,program'],
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d'],
            'include_past' => ['sometimes', 'boolean'],
            'q' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', 'string', Rule::in(['funding', 'resource', 'event', 'program'])],
            'themes' => ['sometimes', 'array', 'max:12'], 'themes.*' => ['string', Rule::in(OpportunityVocabulary::THEMES)],
            'tags' => ['sometimes', 'array', 'max:12'], 'tags.*' => ['string', Rule::in(OpportunityVocabulary::TAGS)],
            'regions' => ['sometimes', 'array', 'max:7'], 'regions.*' => ['string', Rule::in(OpportunityVocabulary::REGIONS)],
            'availability' => ['nullable', 'string', Rule::in(array_keys(OpportunityVocabulary::AVAILABILITY))],
            'sort' => ['nullable', 'string', Rule::in(['date', 'az', 'newest'])]];
        if ($request->filled('from')) {
            $rules['to'][] = 'after_or_equal:from';
        }
        $data = $request->validate($rules);
        $filters = ['category' => $data['category'] ?? '', 'from' => $data['from'] ?? '', 'to' => $data['to'] ?? '',
            'include_past' => (bool) ($data['include_past'] ?? false)];
        foreach (['q', 'type', 'themes', 'tags', 'regions', 'availability', 'sort'] as $key) {
            if (! empty($data[$key])) {
                $filters[$key] = is_array($data[$key]) ? array_values(array_unique($data[$key])) : trim($data[$key]);
            }
        }

        return view('opportunities.index', ['opportunities' => $directory->browse($filters, (int) ($data['page'] ?? 1)), 'applied' => $filters]);
    }

    public function show(string $opportunity, OpportunityDirectory $directory)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $opportunity), 404);
        $public = $directory->publicDetail((int) $opportunity);
        abort_unless($public, 404);

        return view('opportunities.show', ['opportunity' => $public]);
    }
}
