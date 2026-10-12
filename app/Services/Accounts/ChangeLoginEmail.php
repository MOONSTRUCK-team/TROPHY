<?php

namespace App\Services\Accounts;

use App\Models\AdminActionLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ChangeLoginEmail
{
    public function execute(User $target, string $email, bool $identityChecked, ?string $note = null): void
    {
        $actor = app(ManualPasswordRecovery::class)->authorize($identityChecked, $note);
        $email = strtolower(trim($email));
        Validator::make(['new_email' => $email], ['new_email' => 'required|email|max:255'])->validate();
        try {
            DB::transaction(function () use ($target, $email, $actor, $note) {
                $u = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
                abort_unless($u->isActive(), 403);
                if ($u->email === $email) {
                    throw ValidationException::withMessages(['new_email' => 'Choose a different login email.']);
                }Password::broker()->deleteToken($u);
                $u->email = $email;
                $u->email_verified_at = null;
                app(CredentialRevocation::class)->revoke($u);
                AdminActionLog::create(['actor_id' => $actor->id, 'target_user_id' => $u->id, 'action' => 'login_email_changed', 'note' => $note]);
                DB::afterCommit(function () use ($u) {
                    try {
                        app(AccountMailDelivery::class)->verification($u);
                    } catch (\Throwable) { /* Account remains saved; verification screen offers retry. */
                    }
                });
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['new_email' => 'This login email cannot be used.']);
            }throw $e;
        }
    }
}
