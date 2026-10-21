<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\MentorActivationDestination;
use App\Support\MentorInvitationDestination;
use App\Support\SafeAccountDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create(Request $request, SafeAccountDestination $dest)
    {
        $dest->capture($request);

        return view('auth.login');
    }

    public function store(Request $request, SafeAccountDestination $dest, MentorInvitationDestination $invitations)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string']]);
        $key = 'login:'.hash('sha256', $data['email'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many login attempts. Please try again in a minute.']);
        }
        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password'], 'status' => 'active'])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('credential_version', Auth::user()->credential_version);
        $dest->capture($request);

        if ($invitationUrl = $invitations->afterLogin($request)) {
            return redirect($invitationUrl);
        }
        if ($mentorUrl = $dest->afterLogin($request)) {
            return redirect($mentorUrl);
        }

        return redirect()->route('account');
    }

    public function destroy(Request $request, MentorInvitationDestination $invitations, MentorActivationDestination $activations)
    {
        // Read only validated cookie-backed context before invalidating the old session.
        // Never carry an input/Referer return URL or a bearer into the new session.
        $invitationId = $invitations->validatedId($request);
        $activationId = $activations->validatedId($request);
        $preferInvitation = $invitationId !== null && ($activationId === null
            || $request->session()->get('_previous.url') === route('mentor-invitations.show', ['id' => $invitationId]));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($preferInvitation) {
            $request->session()->put(MentorInvitationDestination::SESSION, $invitationId);

            return redirect()->route('mentor-invitations.show', ['id' => $invitationId]);
        }
        if ($activationId !== null) {
            $request->session()->put(MentorActivationDestination::SESSION, $activationId);

            return redirect()->route('mentor-activations.show', ['id' => $activationId]);
        }

        return redirect()->route('home');
    }
}
