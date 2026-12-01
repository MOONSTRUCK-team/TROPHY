<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'trophy:create-admin';

    protected $description = 'Interactively provision an administrator after privacy consent';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->ask('Administrator email')));
        $name = $this->ask('Name');
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');
        $v = Validator::make(compact('email', 'name', 'password') + ['password_confirmation' => $confirmation], ['email' => 'required|email|max:255|unique:users', 'name' => 'required|string|max:255', 'password' => ['required', 'string', 'min:12', new BcryptPasswordLength, 'confirmed']]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }if (! $this->confirm('Has this administrator acknowledged the Privacy Policy and accepted the Terms of Service version '.config('legal.version').'?', false)) {
            return self::FAILURE;
        }DB::transaction(function () use ($email, $name, $password) {
            $u = new User(compact('email', 'name', 'password'));
            $u->role = 'administrator';
            $u->status = 'active';
            $u->privacy_accepted_at = now();
            $u->privacy_terms_version = config('legal.version');
            $u->save();
        });
        $this->info('Administrator created.');

        return self::SUCCESS;
    }
}
