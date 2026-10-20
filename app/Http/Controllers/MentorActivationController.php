<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Http\Requests\ActivateMentorAccountRequest;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\ActivateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use App\Support\MentorActivationDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MentorActivationController extends Controller
{
    public function activate(ActivateMentorAccountRequest $request, string $id, ActivateMentorAccount $activate, MentorActivationDestination $destination)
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
            return response()->view('mentors.activation', ['invitation' => null], 410);
        }
        try {
            $profile = $activate->execute((int) $id, $token, (int) $generation, $request->user(),
                $request->session()->get('credential_version'), $request->accountData());
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 410) {
                throw $exception;
            }

            return response()->view('mentors.activation', ['invitation' => null], 410)->withCookie($destination->forget($request));
        }
        Auth::login($profile->user);
        $request->session()->regenerate();
        $request->session()->put('credential_version', $profile->user->credential_version);

        return redirect()->route('account.mentor')->with('status', 'Account activated. Save your progress now or return later to check and complete your profile and give public-display consent.')
            ->withCookie($destination->forget($request));
    }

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
