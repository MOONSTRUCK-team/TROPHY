<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MentorMailAttempt extends Model
{
    use HasUuids;

    // Created only by the typed mail service, never from request attributes.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'generation' => 'integer', 'review_cycle' => 'integer', 'credential_version' => 'integer',
            'submitted_at' => 'datetime', 'failed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }
}
