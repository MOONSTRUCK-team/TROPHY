<?php

namespace App\Services\Mentors;

use App\Jobs\SendMentorMail;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MentorMailDelivery
{
    public function outcome(MentorProfile $profile, AdminActionLog $decision): MentorMailAttempt
    {
        return DB::transaction(function () use ($profile, $decision) {
            $ownerId = MentorProfile::whereKey($profile->id)->value('user_id');
            $user = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $current = MentorProfile::whereKey($profile->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $audit = AdminActionLog::whereKey($decision->id)->where('target_user_id', $user->id)->firstOrFail();
            // Future decision cases must be added explicitly together with their renderer and stale checks.
            $event = match ($audit->action) {
                'mentor_approved' => 'approval',
                default => throw new \InvalidArgumentException('Unsupported mentor outcome event.'),
            };
            abort_unless($audit->review_cycle !== null && $audit->review_cycle > 0 && $audit->reviewed_content_version !== null, 422);
            $attempt = MentorMailAttempt::firstOrCreate([
                'event_key' => 'decision:'.$audit->id, 'recipient' => strtolower($user->email),
            ], [
                'user_id' => $user->id, 'mentor_profile_id' => $current->id, 'audit_id' => $audit->id,
                'event_type' => $event, 'generation' => $audit->review_cycle, 'review_cycle' => $audit->review_cycle,
                'credential_version' => $user->credential_version, 'status' => 'queued',
            ]);
            if ($attempt->wasRecentlyCreated) {
                DB::afterCommit(function () use ($attempt) {
                    try {
                        SendMentorMail::dispatch($attempt->id)->onConnection('database')->onQueue('account-mail');
                    } catch (\Throwable) {
                        MentorMailAttempt::whereKey($attempt->id)->where('status', 'queued')
                            ->update(['status' => 'failed', 'failed_at' => now()]);
                    }
                });
            }

            return $attempt;
        });
    }
}
