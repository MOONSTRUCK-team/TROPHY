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
}
