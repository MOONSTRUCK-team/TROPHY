<?php

namespace App\Services\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EmailPasswordRecovery
{
    public function issue(string $email): void
    {
        DB::transaction(function () use ($email) {
            $user = User::where('email', strtolower(trim($email)))->lockForUpdate()->first();
            if (! $user?->isActive() || Password::broker('users')->getRepository()->recentlyCreatedToken($user)) {
                return;
            }
            app(CredentialRevocation::class)->clearRecovery($user);
            $token = Password::broker('users')->createToken($user);
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
            app(AccountMailDelivery::class)->enqueue($user, 'recovery', $url, $token);
        });
    }

    public function valid(string $email, string $token): bool
    {
        $user = User::where('email', strtolower(trim($email)))->first();

        return $user?->isActive() && Password::broker('users')->tokenExists($user, $token);
    }

    public function consume(string $email, string $token, string $password): void
    {
        Validator::make(['password' => $password], ['password' => 'required|string|min:12|max:1024'])->validate();
        DB::transaction(function () use ($email, $token, $password) {
            $user = User::where('email', strtolower(trim($email)))->lockForUpdate()->first();
            if (! $user?->isActive() || ! Password::broker('users')->tokenExists($user, $token)) {
                throw ValidationException::withMessages(['token' => 'This recovery link is invalid or expired. Request a new link.']);
            }
            $user->password = Hash::make($password);
            app(CredentialRevocation::class)->revoke($user);
        });
    }
}
