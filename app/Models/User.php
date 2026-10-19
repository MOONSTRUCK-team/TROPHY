<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $attributes = ['role' => 'student', 'status' => 'active', 'credential_version' => 1];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'role' => UserRole::class, 'status' => AccountStatus::class, 'privacy_accepted_at' => 'datetime', 'credential_version' => 'integer'];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdministrator();
    }

    public function studentProfile()
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function startupProfile()
    {
        return $this->hasOne(StartupProfile::class);
    }

    public function mentorProfile()
    {
        return $this->hasOne(MentorProfile::class);
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    public function isAdministrator(): bool
    {
        return $this->isActive() && $this->role === UserRole::Administrator;
    }

    public function isRequester(): bool
    {
        return in_array($this->role, [UserRole::Student, UserRole::Startup], true);
    }
}
