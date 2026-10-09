<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StartupProfile extends Model
{
    protected $guarded = ['id', 'user_id', 'completed_at'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
