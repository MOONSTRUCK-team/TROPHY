<?php

namespace App\Services\Mentors;

use Illuminate\Support\Facades\DB;

class MentorRecipientLock
{
    public static function acquire(string $email): void
    {
        // A missing user has no row to lock. Both issuance paths take this lock
        // before users/profile/credential locks; PostgreSQL releases it on rollback/commit.
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['mentor-onboarding:'.strtolower(trim($email))]);
    }
}
