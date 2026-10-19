<?php

namespace App\Http\Controllers;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorAvailability;
use App\Enums\UserRole;
use App\Http\Requests\SaveMentorProfileRequest;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\SaveMentorProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MentorProfileController extends Controller
{
    public function show(Request $request, MentorProfileCompleteness $completeness)
    {
        abort_unless($request->user()->isActive() && $request->user()->role === UserRole::Mentor, 403);
        $profile = $request->user()->mentorProfile()->firstOrFail();
        $selected = [];
        $catalogs = [];
        foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
            $selected[$field] = $profile->$relation()->pluck($field.'.id')->all();
            $catalogs[$field] = DB::table($field)->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $selected[$field]))
                ->orderBy('name')->orderBy('id')->get();
        }

        return view('account.mentor-profile', [
            'profile' => $profile, 'fields' => $completeness->fields(),
            'missing' => $completeness->missingFields($profile), 'availabilityOptions' => MentorAvailability::cases(),
            'catalogs' => $catalogs, 'selected' => $selected,
        ]);
    }

    public function save(SaveMentorProfileRequest $request, SaveMentorProfile $save)
    {
        $profile = $save->execute($request->user(), $request->validated(), $request->session()->get('credential_version'));

        $message = $profile->approval_status === MentorApprovalStatus::Pending
            ? 'Pending review — your profile is private. You can keep editing; administrators review your latest saved profile.'
            : 'Your progress is saved. Your profile remains private.';

        return redirect()->route('account.mentor')->with('status', $message);
    }
}
