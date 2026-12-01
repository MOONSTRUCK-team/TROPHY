<?php

namespace App\Actions\Accounts;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegisterAccount
{
    public function execute(array $data): User
    {
        Validator::make($data, ['password' => ['required', 'string', 'min:12', new BcryptPasswordLength]])->validate();

        try {
            return DB::transaction(function () use ($data) {
                $user = new User(['name' => '', 'email' => strtolower(trim($data['email'])), 'password' => $data['password']]);
                $user->role = UserRole::from($data['role']);
                $user->status = AccountStatus::Active;
                $user->privacy_accepted_at = now();
                $user->privacy_terms_version = config('legal.version');
                $user->save();
                if ($user->role === UserRole::Student) {
                    $user->studentProfile()->create(['contact_email' => $user->email]);
                } elseif ($user->role === UserRole::Startup) {
                    $user->startupProfile()->create(['contact_email' => $user->email]);
                } elseif ($user->role === UserRole::Mentor) {
                    $user->mentorProfile()->create(['contact_email' => $user->email]);
                }

                return $user;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw ValidationException::withMessages(['email' => 'This email cannot be used. Try signing in or contact the administrator.']);
            } throw $e;
        }
    }
}
