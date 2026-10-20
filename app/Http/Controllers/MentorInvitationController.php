<?php

namespace App\Http\Controllers;

use App\Enums\MentorApprovalStatus;
use App\Enums\UserRole;
use App\Models\MentorInvitation;
use App\Models\User;
use Illuminate\Http\Request;

class MentorInvitationController extends Controller
{
    public function show(Request $request, string $id)
    {
        $token = $request->query('token');
        $generation = $request->query('generation');
        // Laravel records GET fullUrl() as the previous URL in the session. Once read,
        // remove the credential query so that this automatic bookkeeping cannot persist it.
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        $invitation = ctype_digit($id) && strlen($id) < 19 ? MentorInvitation::find($id) : null;
        if (! $invitation || $invitation->purpose !== 'invitation' || $invitation->accepted_at
            || $invitation->activated_at || $invitation->cancelled_at || $invitation->expires_at->lte(now())
            || ! is_string($token) || ! preg_match('/\A[a-f0-9]{64}\z/', $token)
            || ! is_string($generation) || $generation !== (string) $invitation->generation
            || ! hash_equals($invitation->token_hash, hash('sha256', $token))) {
            return response()->view('mentors.invitation', ['invitation' => null], 410);
        }
        $target = User::where('email', $invitation->email)->first();
        if (($invitation->target_user_id !== null && $target?->id !== $invitation->target_user_id)
            || ($target && (! $target->isActive() || $target->role !== UserRole::Mentor
                || $target->mentorProfile?->approval_status === MentorApprovalStatus::Rejected))) {
            return response()->view('mentors.invitation', ['invitation' => null], 410);
        }
        $signedIn = $request->user()?->fresh();
        $wrongIdentity = $signedIn && (! $target || $signedIn->id !== $target->id
            || ! $signedIn->isActive() || $signedIn->role !== UserRole::Mentor
            || $request->session()->get('credential_version') !== $signedIn->credential_version);

        return response()->view('mentors.invitation', compact('invitation', 'target', 'wrongIdentity'));
    }
}
