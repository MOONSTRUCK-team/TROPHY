<?php

namespace App\Services\Accounts;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ChangeAccountPassword
{
    public function execute(Request $request, string $currentPassword, string $password): void
    {
        $user = DB::transaction(function () use ($request, $currentPassword, $password) {
            $u = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($u->isActive() && $request->session()->get('credential_version') === $u->credential_version, 403);
            if (! Hash::check($currentPassword, $u->password)) {
                throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
            }
            $u->password = Hash::make($password);
            app(CredentialRevocation::class)->revoke($u, $request->session()->getId());

            return $u;
        });
        $request->session()->regenerate(true);
        $request->session()->put('credential_version', $user->credential_version);
        Auth::guard()->setUser($user);
    }
}
