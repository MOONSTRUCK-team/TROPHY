<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MentorInvitation extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['token_hash', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'generation' => 'integer', 'expires_at' => 'datetime', 'accepted_at' => 'datetime',
            'activated_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $invitation) {
            if ($invitation->isDirty(['email', 'purpose', 'authorizing_admin_id'])) {
                throw new \LogicException('Invitation identity and authorizer are immutable.');
            }
        });
    }
}
