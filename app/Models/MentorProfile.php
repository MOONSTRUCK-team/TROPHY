<?php

namespace App\Models;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorAvailability;
use Illuminate\Database\Eloquent\Model;

class MentorProfile extends Model
{
    protected $fillable = ['full_name', 'organization', 'job_title', 'biography', 'contact_email', 'contact_phone', 'availability'];

    protected $hidden = ['contact_email', 'contact_phone', 'internal_notes'];

    protected $attributes = ['approval_status' => 'draft', 'joining_path' => 'self_registration', 'availability' => 'available', 'content_version' => 1, 'review_cycle' => 0, 'consent_version' => 0];

    protected function casts(): array
    {
        return [
            'approval_status' => MentorApprovalStatus::class, 'availability' => MentorAvailability::class,
            'content_version' => 'integer', 'review_cycle' => 'integer', 'consent_version' => 'integer',
            'completed_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime',
            'mentor_checked_at' => 'datetime', 'public_consent_at' => 'datetime',
            'consent_withdrawn_at' => 'datetime', 'hidden_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
