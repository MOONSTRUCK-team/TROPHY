<?php

namespace App\Services\Profiles;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Accounts\EmailVerificationPolicy;

class RequestEligibility
{
    public function __construct(private ProfileCompleteness $completion) {}

    public function allows(User $user): bool
    {
        if (! app(EmailVerificationPolicy::class)->allowsRequests($user)) {
            return false;
        } $p = $user->role === UserRole::Student ? $user->studentProfile()->first() : $user->startupProfile()->first();

        return $p !== null && $this->completion->isComplete($p);
    }
}
