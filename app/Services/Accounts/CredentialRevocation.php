<?php

namespace App\Services\Accounts;

use App\Models\AccountMailAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CredentialRevocation
{
    // Caller must hold the user's row lock; the transaction covers password/email, audit and revocation.
    public function revoke(User $user, ?string $preserveSession = null): void
    {
        $user->credential_version++;
        $user->remember_token = Str::random(60);
        $user->save();
        $sessions = DB::table('sessions')->where('user_id', $user->id);
        if ($preserveSession !== null) {
            $sessions->where('id', '!=', $preserveSession);
        }
        $sessions->delete();
        $this->clearRecovery($user);
    }

    public function clearRecovery(User $user): void
    {
        Password::broker('users')->deleteToken($user);
        Password::broker('manual')->deleteToken($user);
        AccountMailAttempt::where('user_id', $user->id)->where('kind', 'recovery')->where('status', 'queued')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }
}
