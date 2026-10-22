<?php

namespace App\Http\Controllers;

use App\Models\ExpertiseArea;
use App\Models\IndustryDomain;
use App\Models\MentorProfile;
use App\Models\SupportType;
use App\Services\Mentors\MentorDirectory;
use App\Services\Mentors\MentorPublication;
use App\Support\SafeAccountDestination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MentorDirectoryController extends Controller
{
    public function index(Request $request, MentorDirectory $directory)
    {
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'search' => ['nullable', 'string', 'max:200']];
        foreach (['expertise' => 'expertise_areas', 'industries' => 'industry_domains', 'support' => 'support_types'] as $group => $table) {
            $rules[$group] = ['sometimes', 'array', 'max:20'];
            $rules[$group.'.*'] = ['required', 'integer', 'distinct', Rule::exists($table, 'id')->where('active', true)];
        }
        $data = $request->validate($rules);
        $filters = ['search' => trim($data['search'] ?? '')];
        foreach (['expertise', 'industries', 'support'] as $group) {
            $filters[$group] = array_map('intval', $data[$group] ?? []);
        }

        return view('mentors.index', [
            'mentors' => $directory->browse($filters, (int) ($data['page'] ?? 1)), 'applied' => $filters,
            'choices' => [
                'expertise' => ExpertiseArea::where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name'])->toArray(),
                'industries' => IndustryDomain::where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name'])->toArray(),
                'support' => SupportType::where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name'])->toArray(),
            ],
        ]);
    }

    public function show(Request $request, string $mentor, MentorPublication $publication, SafeAccountDestination $destination)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $mentor), 404);
        $profile = MentorProfile::findOrFail((int) $mentor);
        $public = $publication->project($profile);
        abort_unless($public, 404);
        if ($request->boolean('request') && $request->user()) {
            $destination->capture($request);
            if ($next = $destination->afterLogin($request)) {
                return redirect($next);
            }
        }

        return view('mentors.show', ['mentor' => $public]);
    }
}
