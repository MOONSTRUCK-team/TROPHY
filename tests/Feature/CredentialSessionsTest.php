<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class CredentialSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function device(User $user): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => base64_encode(json_encode(['_token' => Str::random(40), Auth::guard()->getName() => $user->id, 'credential_version' => $user->credential_version])), 'last_activity' => time()]);

        return $id;
    }

    private function switchDevice(string $id): void
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->withCookie(config('session.cookie'), $id);
    }

    public function test_database_cookie_sessions_keep_current_and_reject_foreign_device_after_password_change(): void
    {
        $this->withoutVite();
        config(['session.driver' => 'database', 'session.serialization' => 'json']);
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $u = User::factory()->create(['password' => 'Original-password-123', 'remember_token' => 'old-token']);
        $first = $this->device($u);
        $second = $this->device($u);
        $token = Password::broker()->createToken($u);
        $this->switchDevice($first);
        $this->get('/account/settings')->assertOk();
        $this->put('/account/password', ['current_password' => 'Original-password-123', 'password' => 'New-password-123', 'password_confirmation' => 'New-password-123'])->assertRedirect('/account/settings');
        $current = app('session')->getId();
        $this->assertNotSame($first, $current);
        $this->assertDatabaseMissing('sessions', ['id' => $second]);
        $this->assertDatabaseMissing('sessions', ['id' => $first]);
        $this->assertDatabaseHas('sessions', ['id' => $current, 'user_id' => $u->id]);
        $this->assertFalse(Password::broker()->tokenExists($u->fresh(), $token));
        $this->assertNotSame('old-token', $u->fresh()->remember_token);
        $this->switchDevice($second);
        $this->get('/account/settings')->assertRedirect('/login');
        $this->switchDevice($current);
        $this->get('/account/settings')->assertOk();
    }
}
