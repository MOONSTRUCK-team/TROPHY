<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StartupProfile extends Model
{
    protected $guarded = ['id', 'user_id', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'] + ['year_founded' => 'integer', 'team_size' => 'integer'];
    }

    public function industryDomains()
    {
        return $this->belongsToMany(IndustryDomain::class, 'startup_profile_industry_domain');
    }

    public function industryDomainIds(): array
    {
        $ids = $this->relationLoaded('industryDomains')
            ? $this->industryDomains->pluck('id')->all()
            : $this->industryDomains()->pluck('industry_domains.id')->all();

        // Retain compatibility with older imports that still supply a single domain.
        return $ids ?: ($this->industry_domain_id ? [$this->industry_domain_id] : []);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
