<?php

namespace App\Http\Controllers;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorAvailability;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Http\Requests\SaveMentorProfileRequest;
use App\Http\Requests\SetMentorConsentRequest;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\SaveMentorProfile;
use App\Services\Mentors\SetMentorConsent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MentorProfileController extends Controller
{
    public function show(Request $request, MentorProfileCompleteness $completeness, MentorPublication $publication)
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
            'isPublic' => $publication->isPublic($profile),
            'reviewReopened' => $profile->approval_status === MentorApprovalStatus::Draft
                && AdminActionLog::where('target_user_id', $profile->user_id)->where('action', 'mentor_review_reopened')->exists(),
            'outcomeAttempt' => MentorMailAttempt::where('user_id', $request->user()->id)
                ->where('mentor_profile_id', $profile->id)->where('review_cycle', $profile->review_cycle)
                ->whereIn('event_type', ['approval', 'rejection', 'changes_requested'])->latest()->first(),
        ]);
    }

    public function save(SaveMentorProfileRequest $request, SaveMentorProfile $save)
    {
        $profile = $save->execute($request->user(), $request->validated(), $request->session()->get('credential_version'));

        $message = match ($profile->approval_status) {
            MentorApprovalStatus::Approved => 'Your profile is saved. Your approval remains valid.',
            MentorApprovalStatus::Pending => 'Pending review — your profile is private. You can keep editing; administrators review your latest saved profile.',
            default => $profile->joining_path === MentorJoiningPath::SelfRegistration->value
                && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::ChangesRequested], true)
                && $profile->completed_at && ! $request->user()->fresh()->hasVerifiedEmail()
                ? 'Your profile is saved, but has not been sent for review. Confirm your login email to send it to administrators.'
                : 'Your progress is saved. Your profile remains private.',
        };

        return redirect()->route('account.mentor')->with('status', $message);
    }

    public function consent(SetMentorConsentRequest $request, SetMentorConsent $consent)
    {
        $profile = $consent->execute($request->user(), $request->validated(), $request->session()->get('credential_version'));

        return redirect()->route('account.mentor')->with('status', $request->boolean('consent')
            ? ($profile->approval_status === MentorApprovalStatus::Pending
                ? 'Public-display consent recorded. Pending review — your profile has been sent to administrators for review.'
                : 'Public-display consent recorded. Any remaining approval, completeness or administrator restriction still applies.')
            : 'Public-display consent withdrawn. Your profile is no longer eligible for public display.');
    }
}
