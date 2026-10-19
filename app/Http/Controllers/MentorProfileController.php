<?php

namespace App\Http\Controllers;

use App\Enums\MentorAvailability;
use App\Enums\UserRole;
use App\Http\Requests\SaveMentorProfileRequest;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\SaveMentorProfile;
use Illuminate\Http\Request;

class MentorProfileController extends Controller
{
    public function show(Request $request, MentorProfileCompleteness $completeness)
    {
        abort_unless($request->user()->isActive() && $request->user()->role === UserRole::Mentor, 403);
        $profile = $request->user()->mentorProfile()->firstOrFail();

        return view('account.mentor-profile', [
            'profile' => $profile, 'fields' => $completeness->fields(),
            'missing' => $completeness->missingFields($profile), 'availabilityOptions' => MentorAvailability::cases(),
        ]);
    }

    public function save(SaveMentorProfileRequest $request, SaveMentorProfile $save)
    {
        $save->execute($request->user(), $request->validated(), $request->session()->get('credential_version'));

        return redirect()->route('account.mentor')->with('status', 'Your progress is saved. Add the missing information to complete your profile.');
    }
}
