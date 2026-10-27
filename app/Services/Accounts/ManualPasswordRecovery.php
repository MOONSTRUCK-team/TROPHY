<?php

namespace App\Services\Accounts;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManualPasswordRecovery
{
    public function authorize(bool $identityChecked, ?string $note): User
    {
        $actor = Auth::user()?->fresh();
        abort_unless($actor?->isAdministrator(), 403);
        Validator::make(['identity_checked' => $identityChecked, 'note' => $note], ['identity_checked' => 'accepted', 'note' => 'nullable|string|max:1000'])->validate();

        return $actor;
    }

    public function issue(User $target, bool $identityChecked, ?string $note = null): string
    {
        $actor = $this->authorize($identityChecked, $note);

        return DB::transaction(function () use ($target, $actor, $note) {
            $user = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive(), 403);
            app(CredentialRevocation::class)->clearRecovery($user);
            $token = Password::broker('manual')->createToken($user);
            $issuance = AdminActionLog::create(['actor_id' => $actor->id, 'target_user_id' => $user->id, 'action' => 'password_recovery_issued', 'note' => $note]);
            DB::table('manual_password_reset_tokens')->where('email', $user->email)->update(['issuance_id' => $issuance->id]);

            return route('password.manual.reset', ['token' => $token, 'email' => $user->email]);
        });
    }

    public function valid(string $email, string $token): bool
    {
        $u = User::where('email', strtolower(trim($email)))->first();

        return $u?->isActive() && Password::broker('manual')->tokenExists($u, $token);
    }

    public function consume(string $email, string $token, string $password): void
    {
        Validator::make(['password' => $password], ['password' => ['required', 'string', 'min:12', new BcryptPasswordLength]])->validate();
        DB::transaction(function () use ($email, $token, $password) {
            $user = User::where('email', strtolower(trim($email)))->lockForUpdate()->first();
            if (! $user?->isActive() || ! Password::broker('manual')->tokenExists($user, $token)) {
                throw ValidationException::withMessages(['token' => 'This recovery link is invalid or expired. Contact the administrator for a new link.']);
            }
            $issuance = AdminActionLog::whereKey(DB::table('manual_password_reset_tokens')->where('email', $user->email)->value('issuance_id'))->where('target_user_id', $user->id)->where('action', 'password_recovery_issued')->first();
            if (! $issuance) {
                throw ValidationException::withMessages(['token' => 'This recovery link is invalid or expired. Contact the administrator for a new link.']);
            }
            if (Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => 'Choose a password different from your current password.']);
            }
            $user->password = Hash::make($password);
            app(CredentialRevocation::class)->revoke($user);
            AdminActionLog::create(['actor_id' => $issuance->actor_id, 'target_user_id' => $user->id, 'action' => 'password_recovery_completed', 'issuance_id' => $issuance->id]);
        });
    }
}
