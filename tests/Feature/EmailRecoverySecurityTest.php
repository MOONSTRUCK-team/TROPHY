<?php

namespace Tests\Feature;

use App\Models\AccountMailAttempt;
use App\Models\User;
use App\Services\Accounts\CredentialRevocation;
use App\Services\Accounts\EmailPasswordRecovery;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmailRecoverySecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_lifetimes_channel_separation_replacement_and_replay(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $user = User::factory()->create();
        $this->actingAs($admin);
        $email = app(EmailPasswordRecovery::class);
        $manual = app(ManualPasswordRecovery::class);
        $emailToken = Password::broker('users')->createToken($user);
        $this->assertFalse($manual->valid($user->email, $emailToken));
        $this->travel(61)->minutes();
        $this->assertFalse($email->valid($user->email, $emailToken));
        $url = $manual->issue($user, true);
        $manualToken = basename(parse_url($url, PHP_URL_PATH));
        $this->assertFalse($email->valid($user->email, $manualToken));
        $this->travel(61)->minutes();
        $this->assertTrue($manual->valid($user->email, $manualToken));
        $this->travel(48)->hours();
        $this->assertFalse($manual->valid($user->email, $manualToken));
        $this->travelBack();
        $url = $manual->issue($user, true);
        $manualToken = basename(parse_url($url, PHP_URL_PATH));
        $email->issue($user->email);
        $this->assertFalse($manual->valid($user->email, $manualToken));
        $attempt = AccountMailAttempt::where('kind', 'recovery')->firstOrFail();
        $this->assertTrue(Password::broker('users')->getRepository()->recentlyCreatedToken($user));
        $manual->issue($user, true);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertSame('cancelled', $attempt->fresh()->status);
        app(CredentialRevocation::class)->clearRecovery($user);
        $token = Password::broker('users')->createToken($user);
        $email->consume($user->email, $token, 'New-password-123');
        $this->assertFalse($email->valid($user->email, $token));
        $this->expectException(ValidationException::class);
        $email->consume($user->email, $token, 'Replay-password-123');
    }

    public function test_missing_inactive_active_throttled_and_failure_responses_are_identical(): void
    {
        $this->withoutVite();
        $active = User::factory()->create();
        $inactive = User::factory()->create(['status' => 'inactive']);
        foreach ([$active->email, $active->email, $inactive->email, 'missing@example.test'] as $address) {
            $this->post('/forgot-password', ['email' => $address])->assertRedirect('/forgot-password')->assertSessionHas('status', 'If an active account exists, a recovery email will be queued.');
            $this->get('/forgot-password')->assertOk()->assertSee('If no email arrives, try again or contact the administrator.')->assertDontSee('account_mail_attempts')->assertHeaderContains('Cache-Control', 'no-store');
        }
        $this->assertDatabaseCount('account_mail_attempts', 1);
        $this->get('/account-mail-attempts')->assertNotFound();
    }

    public function test_settings_correction_and_inactivity_invalidate_recovery(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['password' => 'Original-password-123']);
        $token = Password::broker('users')->createToken($user);
        $manual = Password::broker('manual')->createToken($user);
        $this->actingAs($user)->withSession(['credential_version' => 1])->put('/account/password', ['current_password' => 'Original-password-123', 'password' => 'New-password-123', 'password_confirmation' => 'New-password-123'])->assertRedirect();
        $this->assertFalse(Password::broker('users')->tokenExists($user, $token));
        $this->assertFalse(Password::broker('manual')->tokenExists($user, $manual));
        $token = Password::broker('users')->createToken($user);
        $user->forceFill(['status' => 'inactive'])->save();
        $this->assertFalse(app(EmailPasswordRecovery::class)->valid($user->email, $token));
    }
}
