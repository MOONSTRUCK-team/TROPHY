<?php

namespace App\Models;

use App\Enums\OpportunityStatus;
use Illuminate\Database\Eloquent\Model;

class Opportunity extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['title', 'category', 'description', 'source', 'starts_at', 'occurs_at', 'external_link',
        'resource_type', 'thematic_area', 'type_tags', 'eligible_regions', 'organisation', 'summary', 'status_notes',
        'availability_status', 'submitted_by', 'source_date'];

    protected $attributes = ['status' => 'draft', 'content_version' => 1];

    protected function casts(): array
    {
        return [
            'status' => OpportunityStatus::class, 'content_version' => 'integer',
            'starts_at' => 'immutable_datetime', 'occurs_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime',
            'type_tags' => 'array', 'eligible_regions' => 'array', 'source_date' => 'immutable_date', 'last_verified_at' => 'immutable_datetime',
        ];
    }
}
