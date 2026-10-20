<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\ManageMentorInvitation;
use App\Support\MentorActivationDestination;
use Illuminate\Http\Request;

class MentorActivationController extends Controller
{
    public function show(Request $request, string $id, MentorActivationDestination $destination)
    {
        $hasQueryProof = $request->query->has('token') || $request->query->has('generation');
        $token = $request->query('token');
        $generation = $request->query('generation');
        // StartSession otherwise saves fullUrl(), including bearer proof, as _previous.
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        $invitation = ctype_digit($id) && strlen($id) < 19 ? MentorInvitation::find($id) : null;
        if (! $hasQueryProof && $invitation) {
            $proof = $destination->proof($request, $invitation->id);
            $token = $proof['token'] ?? null;
            $generation = $proof['generation'] ?? null;
        }
        if (! ManageMentorInvitation::validActivationCredential($invitation, $token, $generation)) {
            return response()->view('mentors.activation', ['invitation' => null], 410);
        }
        $target = User::where('email', $invitation->email)->first();
        $profile = $target?->mentorProfile;
        if (! $target || $target->id !== $invitation->target_user_id || $target->role !== UserRole::Mentor
            || $target->status !== AccountStatus::Invited || ! $profile || $profile->id !== $invitation->mentor_profile_id
            || $profile->joining_path !== MentorJoiningPath::AdminCreated->value
            || $profile->authorizing_admin_id !== $invitation->authorizing_admin_id
            || $profile->approval_status !== MentorApprovalStatus::Draft) {
            return response()->view('mentors.activation', ['invitation' => null], 410);
        }
        $signedIn = $request->user()?->fresh();
        $wrongIdentity = $signedIn && ($signedIn->id !== $target->id
            || $request->session()->get('credential_version') !== $signedIn->credential_version);
        $response = response()->view('mentors.activation', compact('invitation', 'wrongIdentity'));

        return $hasQueryProof ? $response->withCookie($destination->remember($request, $invitation, $token)) : $response;
    }
}
