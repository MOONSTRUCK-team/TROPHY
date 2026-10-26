<?php

namespace App\Services\MentorshipRequests;

use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MentorshipRequestContext
{
    public function lock(int $requesterId, int $mentorProfileId, ?int $viewerId = null, ?callable $authorize = null, bool $nonContact = false): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Request context requires an active transaction.');
        }
        $ownerId = MentorProfile::whereKey($mentorProfileId)->value('user_id');
        abort_unless($ownerId && $ownerId !== $requesterId, 404);
        // Administrative readers share the lock order without hydrating contacts or password payloads.
        $users = User::whereIn('id', array_filter([$requesterId, $ownerId, $viewerId]))->orderBy('id')->lockForUpdate()
            ->get($nonContact ? ['id', 'name', 'role', 'status', 'credential_version'] : ['*'])->keyBy('id');
        $requester = $users->get($requesterId);
        $mentorUser = $users->get($ownerId);
        abort_unless($requester && $mentorUser, 404);
        if ($authorize) {
            $authorize($requester, $mentorUser, $users->get($viewerId));
        }
        // One order everywhere: users ascending, requester profile, mentor profile, request, mail attempt.
        $requesterProfile = match ($requester->role) {
            UserRole::Student => $requester->studentProfile()->lockForUpdate()->first($nonContact ? ['id', 'user_id', 'full_name', 'location', 'institution'] : ['*']),
            UserRole::Startup => $requester->startupProfile()->lockForUpdate()->first($nonContact ? ['id', 'user_id', 'full_name', 'location', 'startup_name'] : ['*']),
            default => null,
        };
        $mentorProfile = MentorProfile::whereKey($mentorProfileId)->where('user_id', $ownerId)->lockForUpdate()
            ->firstOrFail($nonContact ? ['id', 'user_id', 'full_name', 'organization', 'job_title'] : ['*']);

        return [$requester, $mentorUser, $requesterProfile, $mentorProfile, $users->get($viewerId)];
    }
}
