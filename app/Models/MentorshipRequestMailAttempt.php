<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MentorshipRequestMailAttempt extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['generation' => 'integer', 'credential_version' => 'integer', 'enqueue_attempts' => 'integer',
            'next_enqueue_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }
}
