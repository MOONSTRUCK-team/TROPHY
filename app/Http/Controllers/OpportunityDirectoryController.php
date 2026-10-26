<?php

namespace App\Http\Controllers;

use App\Services\Opportunities\OpportunityDirectory;
use Illuminate\Http\Request;

class OpportunityDirectoryController extends Controller
{
    public function index(Request $request, OpportunityDirectory $directory)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return view('opportunities.index', ['opportunities' => $directory->browse([], (int) ($data['page'] ?? 1))]);
    }

    public function show(string $opportunity, OpportunityDirectory $directory)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $opportunity), 404);
        $public = $directory->publicDetail((int) $opportunity);
        abort_unless($public, 404);

        return view('opportunities.show', ['opportunity' => $public]);
    }
}
