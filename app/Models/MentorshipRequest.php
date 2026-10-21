<?php

namespace App\Models;

use App\Enums\MentorshipRequestStatus;
use App\Services\MentorshipRequests\MentorshipRequestMailDelivery;
use Illuminate\Database\Eloquent\Model;

class MentorshipRequest extends Model
{
    public array $admittedMentor = [];

    protected $guarded = ['*'];

    protected $hidden = ['message', 'decline_note'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['status' => MentorshipRequestStatus::class, 'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime', 'reminder_due_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime', 'reminder_reserved_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'expired_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $request) {
            if ($request->isDirty(['requester_id', 'mentor_profile_id', 'mentor_user_id', 'support_type_id', 'message', 'created_at', 'reminder_due_at', 'expires_at'])) {
                throw new \LogicException('Request identity, original message and deadlines are immutable.');
            }
            if ($request->isDirty('status') && $request->getRawOriginal('status') !== 'pending') {
                throw new \LogicException('A terminal mentorship request cannot change outcome.');
            }
        });
    }

    // Caller holds participant/profile/request locks. Expiry must commit before returning a loser-visible outcome.
    public function expireIfDue(): bool
    {
        if ($this->status === MentorshipRequestStatus::Pending && now('UTC')->gte($this->expires_at)) {
            $this->forceFill(['status' => 'expired', 'expired_at' => now('UTC')])->save();
            app(MentorshipRequestMailDelivery::class)->reserve($this, 'expired');

            return true;
        }

        return false;
    }
}
