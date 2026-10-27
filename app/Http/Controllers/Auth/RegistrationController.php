<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Accounts\RegisterAccount;
use App\Http\Controllers\Controller;
use App\Rules\BcryptPasswordLength;
use App\Services\Accounts\AccountMailDelivery;
use App\Support\SafeAccountDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegistrationController extends Controller
{
    public function create(Request $request, SafeAccountDestination $destination)
    {
        $destination->capture($request);

        return view('auth.register');
    }

    public function store(Request $request, RegisterAccount $register, SafeAccountDestination $destination)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['role' => ['required', Rule::in(['student', 'startup', 'mentor'])], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'confirmed', Password::min(12), new BcryptPasswordLength], 'privacy' => ['required', 'accepted']]);
        $user = $register->execute($data);
        try {
            app(AccountMailDelivery::class)->verification($user);
        } catch (\Throwable) {
            $request->session()->flash('status', 'Your account was saved. Confirmation could not be queued; use Resend confirmation.');
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('credential_version', $user->credential_version);
        $destination->capture($request);

        return redirect()->route($user->isRequester() ? 'account.profile' : 'account.mentor');
    }
}
