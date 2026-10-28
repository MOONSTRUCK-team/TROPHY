<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\BcryptPasswordLength;
use App\Services\Accounts\EmailPasswordRecovery;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;

class RecoveryController extends Controller
{
    public function show(Request $r, string $token, EmailPasswordRecovery $service)
    {
        $email = (string) $r->query('email', '');

        return response()->view('auth.reset-password', ['email' => $email, 'token' => $token, 'valid' => $service->valid($email, $token), 'manual' => false]);
    }

    public function store(Request $r, EmailPasswordRecovery $service)
    {
        $data = $r->validate(['email' => 'required|string|max:255', 'token' => 'required|string|max:255', 'password' => ['required', 'string', 'min:12', new BcryptPasswordLength, 'confirmed']]);
        $service->consume($data['email'], $data['token'], $data['password']);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your password has been updated. Log in with your new password.');
    }

    public function requestLink(Request $r, EmailPasswordRecovery $service)
    {
        $data = $r->validate(['email' => 'required|email|max:255']);
        (new Timebox)->call(function ($timebox) use ($r, $data, $service) {
            $keys = ['recovery-ip:'.hash('sha256', (string) $r->ip()), 'recovery-email:'.hash('sha256', strtolower(trim($data['email'])))];
            if (RateLimiter::tooManyAttempts($keys[0], 5) || RateLimiter::tooManyAttempts($keys[1], 1)) {
                return;
            }
            foreach ($keys as $key) {
                RateLimiter::hit($key, 60);
            }
            try {
                $service->issue($data['email']);
            } catch (\Throwable) { /* Uniform response also on queue/storage failure. */
            }
        }, 300000);

        return redirect()->route('password.request')->with('status', 'If an active account exists, a recovery email will be queued.');
    }

    public function manualShow(Request $r, string $token, ManualPasswordRecovery $service)
    {
        $email = (string) $r->query('email', '');

        return response()->view('auth.reset-password', ['email' => $email, 'token' => $token, 'valid' => $service->valid($email, $token), 'manual' => true]);
    }

    public function manualStore(Request $r, ManualPasswordRecovery $service)
    {
        $data = $r->validate(['email' => 'required|string|max:255', 'token' => 'required|string|max:255', 'password' => ['required', 'string', 'min:12', new BcryptPasswordLength, 'confirmed']]);
        $service->consume($data['email'], $data['token'], $data['password']);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your password has been updated. Log in with your new password.');
    }

    public function help()
    {
        $email = config('trophy.support_email');

        return view('auth.forgot-password', ['supportEmail' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null]);
    }
}
