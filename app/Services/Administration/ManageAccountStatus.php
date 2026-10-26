<?php

namespace App\Services\Administration;

use App\Enums\AccountStatus;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Accounts\CredentialRevocation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageAccountStatus
{
    public function deactivate(User $actor, User $target, int $credentialVersion, string $reason): User
    {
        return $this->change($actor, $target, $credentialVersion, false, $reason);
    }

    public function restore(User $actor, User $target, int $credentialVersion): User
    {
        return $this->change($actor, $target, $credentialVersion, true);
    }

    private function change(User $actor, User $target, int $credentialVersion, bool $restore, ?string $reason = null): User
    {
        return DB::transaction(function () use ($actor, $target, $credentialVersion, $restore, $reason) {
            abort_unless(Auth::id() === $actor->id, 403);
            // Include all administrator rows in the same ordered lock set. Concurrent
            // cross-deactivations therefore share the count boundary, without lock inversion.
            $users = User::where(fn ($q) => $q->where('role', 'administrator')->orWhereIn('id', [$actor->id, $target->id]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
            $current = $users->get($target->id);
            abort_unless($current, 404);
            if ($current->id === $admin->id || $current->status !== ($restore ? AccountStatus::Inactive : AccountStatus::Active)
                || (! $restore && $current->isAdministrator() && $users->filter(fn ($user) => $user->isAdministrator())->count() <= 1)) {
                throw ValidationException::withMessages(['account' => 'This account cannot be changed. Reload the users list.']);
            }
            if (! $restore) {
                $reason = trim($reason ?? '');
                Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000']])->validate();
            }
            $current->forceFill(['status' => $restore ? AccountStatus::Active : AccountStatus::Inactive])->save();
            if (! $restore) {
                app(CredentialRevocation::class)->revoke($current);
            }
            AdminActionLog::create(['actor_id' => $admin->id, 'performed_by' => $admin->id,
                'target_user_id' => $current->id, 'action' => $restore ? 'account_restored' : 'account_deactivated', 'note' => $reason, 'created_at' => now()]);

            return $current;
        });
    }
}
