<?php

namespace App\Http\Controllers;

use App\Enums\MentorApprovalStatus;
use App\Enums\UserRole;
use App\Http\Requests\AcceptMentorInvitationRequest;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\AcceptMentorInvitation;
use App\Support\MentorInvitationDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MentorInvitationController extends Controller
{
    public function show(Request $request, string $id, MentorInvitationDestination $destination)
    {
        $hasQueryProof = $request->query->has('token') || $request->query->has('generation');
        $token = $request->query('token');
        $generation = $request->query('generation');
        // Laravel records GET fullUrl() as the previous URL in the session. Once read,
        // remove the credential query so that this automatic bookkeeping cannot persist it.
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        $invitation = ctype_digit($id) && strlen($id) < 19 ? MentorInvitation::find($id) : null;
        if (! $hasQueryProof && $invitation) {
            $proof = $destination->proof($request, $invitation->id);
            $token = $proof['token'] ?? null;
            $generation = $proof['generation'] ?? null;
        }
        if (! AcceptMentorInvitation::validCredential($invitation, $token, $generation)) {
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

        $canAccept = $target && $signedIn && ! $wrongIdentity;
        $response = response()->view('mentors.invitation', compact('invitation', 'target', 'wrongIdentity', 'canAccept'));

        return $hasQueryProof ? $response->withCookie($destination->remember($request, $invitation, $token)) : $response;
    }

    public function accept(AcceptMentorInvitationRequest $request, string $id, AcceptMentorInvitation $accept, MentorInvitationDestination $destination)
    {
        $token = $request->input('token');
        $generation = $request->input('generation');
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        if (ctype_digit($id) && strlen($id) < 19 && $token === null && $generation === null) {
            $proof = $destination->proof($request, (int) $id);
            $token = $proof['token'] ?? null;
            $generation = $proof['generation'] ?? null;
        }
        if (! ctype_digit($id) || strlen($id) >= 19 || ! is_string($token)
            || (! is_int($generation) && ! is_string($generation))
            || ! preg_match('/\A[1-9][0-9]{0,8}\z/', (string) $generation)) {
            return response()->view('mentors.invitation', ['invitation' => null], 410);
        }
        try {
            $profile = $accept->execute((int) $id, $token, (int) $generation, $request->user(),
                $request->session()->get('credential_version'), $request->accountData());
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 410) {
                throw $exception;
            }

            return response()->view('mentors.invitation', ['invitation' => null], 410)->withCookie($destination->forget($request));
        }
        Auth::login($profile->user);
        $request->session()->regenerate();
        $request->session()->put('credential_version', $profile->user->credential_version);

        return redirect()->route('account.mentor')->with('status', 'Invitation accepted. You can save your progress and finish your profile later.')
            ->withCookie($destination->forget($request));
    }
}
