<?php

namespace App\Http\Controllers;

use App\Services\Opportunities\OpportunityDirectory;
use Illuminate\Http\Request;

class OpportunityDirectoryController extends Controller
{
    public function index(Request $request, OpportunityDirectory $directory)
    {
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'category' => ['nullable', 'string', 'in:funding,event,program'],
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d'],
            'include_past' => ['sometimes', 'boolean']];
        if ($request->filled('from')) {
            $rules['to'][] = 'after_or_equal:from';
        }
        $data = $request->validate($rules);
        $filters = ['category' => $data['category'] ?? '', 'from' => $data['from'] ?? '', 'to' => $data['to'] ?? '',
            'include_past' => (bool) ($data['include_past'] ?? false)];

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
