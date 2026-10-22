<?php

namespace App\Services\MentorshipRequests;

use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MentorshipRequestContext
{
    public function lock(int $requesterId, int $mentorProfileId, ?int $viewerId = null, ?callable $authorize = null): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Request context requires an active transaction.');
        }
        $ownerId = MentorProfile::whereKey($mentorProfileId)->value('user_id');
        abort_unless($ownerId && $ownerId !== $requesterId, 404);
        $users = User::whereIn('id', array_filter([$requesterId, $ownerId, $viewerId]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $requester = $users->get($requesterId);
        $mentorUser = $users->get($ownerId);
        abort_unless($requester && $mentorUser, 404);
        if ($authorize) {
            $authorize($requester, $mentorUser, $users->get($viewerId));
        }
        // One order everywhere: users ascending, requester profile, mentor profile, request, mail attempt.
        $requesterProfile = match ($requester->role) {
            UserRole::Student => $requester->studentProfile()->lockForUpdate()->first(),
            UserRole::Startup => $requester->startupProfile()->lockForUpdate()->first(),
            default => null,
        };
        $mentorProfile = MentorProfile::whereKey($mentorProfileId)->where('user_id', $ownerId)->lockForUpdate()->firstOrFail();

        return [$requester, $mentorUser, $requesterProfile, $mentorProfile, $users->get($viewerId)];
    }
}
