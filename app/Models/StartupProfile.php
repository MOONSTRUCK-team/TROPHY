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

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
