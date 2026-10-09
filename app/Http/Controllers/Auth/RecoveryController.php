<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecoveryController extends Controller
{
    public function show(Request $r, string $token, ManualPasswordRecovery $service)
    {
        $email = (string) $r->query('email', '');

        return response()->view('auth.reset-password', ['email' => $email, 'token' => $token, 'valid' => $service->valid($email, $token)]);
    }

    public function store(Request $r, ManualPasswordRecovery $service)
    {
        $data = $r->validate(['email' => 'required|string|max:255', 'token' => 'required|string|max:255', 'password' => 'required|string|min:12|max:1024|confirmed']);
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
