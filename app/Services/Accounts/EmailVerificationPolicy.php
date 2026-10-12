<?php

namespace App\Services\Accounts;

use App\Enums\UserRole;
use App\Models\User;

class EmailVerificationPolicy
{
    public function allowsRequests(User $user): bool
    {
        return $user->isActive() && $user->isRequester() && $user->hasVerifiedEmail();
    }

    public function allowsMentorSubmission(User $user): bool
    {
        return $user->isActive() && $user->role === UserRole::Mentor && $user->hasVerifiedEmail();
    }
}
