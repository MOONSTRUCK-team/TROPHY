<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMentorshipRequestRequest;
use App\Models\MentorProfile;
use App\Services\MentorshipRequests\CreateMentorshipRequest;

class MentorshipRequestController extends Controller
{
    public function store(StoreMentorshipRequestRequest $request, string $mentor, CreateMentorshipRequest $create)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $mentor), 404);
        $profile = MentorProfile::findOrFail((int) $mentor);
        $record = $create->execute($request->user(), $profile->id, $request->validated(), (int) $request->session()->get('credential_version'));

        return response()->view('mentors.show', ['mentor' => $record->admittedMentor, 'submittedRequestId' => $record->id]);
    }
}
