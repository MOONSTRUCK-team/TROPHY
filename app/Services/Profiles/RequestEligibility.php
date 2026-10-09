<?php

namespace App\Services\Profiles;

use App\Enums\UserRole;
use App\Models\User;

class RequestEligibility
{
    public function __construct(private ProfileCompleteness $completion) {}

    public function allows(User $user): bool
    {
        if (! $user->isActive() || ! $user->isRequester()) {
            return false;
        } $p = $user->role === UserRole::Student ? $user->studentProfile()->first() : $user->startupProfile()->first();

        return $p !== null && $this->completion->isComplete($p);
    }
}
