<?php

namespace App\Http\Controllers;

use App\Models\MentorProfile;
use App\Services\Mentors\MentorDirectory;
use App\Services\Mentors\MentorPublication;
use Illuminate\Http\Request;

class MentorDirectoryController extends Controller
{
    public function index(Request $request, MentorDirectory $directory)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return view('mentors.index', ['mentors' => $directory->browse((int) ($data['page'] ?? 1))]);
    }

    public function show(string $mentor, MentorPublication $publication)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $mentor), 404);
        $profile = MentorProfile::findOrFail((int) $mentor);
        $public = $publication->project($profile);
        abort_unless($public, 404);

        return view('mentors.show', ['mentor' => $public]);
    }
}
