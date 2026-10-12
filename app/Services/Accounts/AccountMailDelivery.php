<?php

namespace App\Services\Accounts;

use App\Jobs\SendAccountMail;
use App\Models\AccountMailAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class AccountMailDelivery
{
    public function verification(User $user): ?AccountMailAttempt
    {
        return DB::transaction(function () use ($user) {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $current->isActive() || $current->hasVerifiedEmail()) {
                return null;
            }
            $recent = AccountMailAttempt::where('user_id', $current->id)->where('kind', 'verification')->where('created_at', '>', now()->subMinute())->latest()->first();
            if ($recent && $recent->recipient === $current->email && (int) $recent->credential_version === $current->credential_version) {
                return $recent;
            }
            $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $current->id, 'hash' => sha1($current->getEmailForVerification())]);

            return $this->enqueue($current, 'verification', $url);
        });
    }

    public function enqueue(User $user, string $kind, string $url, ?string $token = null): AccountMailAttempt
    {
        $attempt = AccountMailAttempt::create(['user_id' => $user->id, 'kind' => $kind, 'credential_version' => $user->credential_version, 'recipient' => strtolower($user->email), 'status' => 'queued']);
        DB::afterCommit(function () use ($attempt, $url, $token) {
            try {
                SendAccountMail::dispatch($attempt->id, $url, $token)->onConnection('database')->onQueue('account-mail');
            } catch (\Throwable) {
                AccountMailAttempt::whereKey($attempt->id)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
            }
        });

        return $attempt;
    }
}
