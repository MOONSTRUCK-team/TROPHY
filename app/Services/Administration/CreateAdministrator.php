<?php

namespace App\Services\Administration;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateAdministrator
{
    public function execute(User $actor, array $data, int $credentialVersion): User
    {
        try {
            return DB::transaction(function () use ($actor, $data, $credentialVersion) {
                abort_unless(Auth::id() === $actor->id, 403);
                $admin = User::whereKey($actor->id)->lockForUpdate()->first();
                abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
                foreach (['name', 'email', 'institution'] as $key) {
                    if (is_string($data[$key] ?? null)) {
                        $data[$key] = trim($data[$key]);
                    }
                }
                if (is_string($data['email'] ?? null)) {
                    $data['email'] = strtolower($data['email']);
                }
                $fields = Validator::make($data, [
                    'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                    'institution' => ['nullable', 'string', 'max:255'],
                    'password' => ['required', 'string', 'min:12', new BcryptPasswordLength, 'confirmed'],
                ])->validate();
                $user = new User(collect($fields)->only(['name', 'email', 'password'])->all());
                $user->forceFill(['role' => 'administrator', 'status' => 'active', 'institution' => ($fields['institution'] ?? null) ?: null])->save();
                AdminActionLog::create(['actor_id' => $admin->id, 'performed_by' => $admin->id,
                    'target_user_id' => $user->id, 'action' => 'administrator_created', 'created_at' => now()]);

                return $user;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
            }
            throw $exception;
        }
    }
}
