<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use App\Services\Accounts\ChangeAccountPassword;
use App\Services\Accounts\EmailPasswordRecovery;
use App\Services\Accounts\ManualPasswordRecovery;
use App\Services\Mentors\AcceptMentorInvitation;
use App\Services\Mentors\ActivateMentorAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordLengthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
    }

    public static function boundaries(): array
    {
        return [
            'ASCII at limit' => [str_repeat('a', 72), true],
            'ASCII too long' => [str_repeat('a', 73), false],
            'Unicode at limit' => [str_repeat('é', 36), true],
            'Unicode too long' => [str_repeat('é', 37), false],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_length_is_measured_in_bytes(string $password, bool $valid): void
    {
        $this->assertSame($valid, Validator::make(['password' => $password], ['password' => [new BcryptPasswordLength]])->passes());
    }

    private function rejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('An oversized new password was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }
    }

    public function test_registration_rejects_oversized_passwords_before_creating_accounts(): void
    {
        foreach ([str_repeat('a', 73), str_repeat('é', 37)] as $password) {
            $data = ['role' => 'student', 'email' => 'length@example.test', 'password' => $password, 'password_confirmation' => $password, 'privacy' => true];
            $this->post('/register', $data)->assertSessionHasErrors('password');
            $this->rejected(fn () => app(RegisterAccount::class)->execute($data));
            $this->assertDatabaseCount('users', 0);
        }
        $password = str_repeat('é', 36);
        $user = app(RegisterAccount::class)->execute(['role' => 'student', 'email' => 'boundary@example.test', 'password' => $password]);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_password_change_preserves_legacy_current_password_login_and_rejects_long_new_values(): void
    {
        $old = str_repeat('a', 72).'old-secret';
        $user = User::factory()->create(['password' => $old]);
        $hash = $user->password;
        $this->actingAs($user)->withSession(['credential_version' => 1]);
        foreach ([str_repeat('a', 72).'new-secret', str_repeat('é', 37), str_repeat('a', 72)] as $password) {
            $this->put('/account/password', ['current_password' => $old, 'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
            $request = Request::create('/account/password', 'PUT');
            $request->setUserResolver(fn () => $user);
            $request->setLaravelSession(app('session')->driver());
            $this->rejected(fn () => app(ChangeAccountPassword::class)->execute($request, $old, $password));
            $this->assertSame($hash, $user->fresh()->password);
            $this->assertSame(1, $user->fresh()->credential_version);
        }
        $new = str_repeat('b', 72);
        $this->put('/account/password', ['current_password' => $old, 'password' => $new, 'password_confirmation' => $new])->assertRedirect('/account/settings');
        $this->assertTrue(Hash::check($new, $user->fresh()->password));
        $this->assertFalse(Hash::check($old, $user->fresh()->password));
        $this->assertSame(2, $user->fresh()->credential_version);
    }

    public function test_recovery_rejects_oversized_or_equivalent_passwords_without_consuming_tokens(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        foreach (['users' => EmailPasswordRecovery::class, 'manual' => ManualPasswordRecovery::class] as $broker => $serviceClass) {
            $old = str_repeat('a', 72).'old-secret';
            $user = User::factory()->create(['password' => $old]);
            $service = app($serviceClass);
            if ($broker === 'manual') {
                $url = $service->issue($user, true);
                $token = basename(parse_url($url, PHP_URL_PATH));
            } else {
                $token = Password::broker($broker)->createToken($user);
            }
            $hash = $user->password;
            foreach ([str_repeat('a', 73), str_repeat('é', 37), str_repeat('a', 72)] as $password) {
                $this->rejected(fn () => $service->consume($user->email, $token, $password));
                $this->assertTrue(Password::broker($broker)->tokenExists($user, $token));
                $this->assertSame($hash, $user->fresh()->password);
                $this->assertSame(1, $user->fresh()->credential_version);
            }
            $service->consume($user->email, $token, str_repeat('b', 72));
            $this->assertFalse(Password::broker($broker)->tokenExists($user->fresh(), $token));
            $this->assertTrue(Hash::check(str_repeat('b', 72), $user->fresh()->password));
            $this->assertFalse(Hash::check($old, $user->fresh()->password));
        }
    }

    public function test_invitation_and_activation_keep_credentials_unused_after_password_rejection(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        foreach (['invitation', 'activation'] as $purpose) {
            $token = bin2hex(random_bytes(32));
            $user = $purpose === 'activation' ? User::factory()->create(['role' => 'mentor', 'status' => 'invited']) : null;
            $profile = $user ? MentorProfile::forceCreate(['user_id' => $user->id, 'contact_email' => $user->email, 'joining_path' => 'admin_created', 'authorizing_admin_id' => $admin->id]) : null;
            $invitation = MentorInvitation::forceCreate(['purpose' => $purpose, 'email' => $user?->email ?? 'new-mentor@example.test', 'full_name' => 'Invited mentor', 'authorizing_admin_id' => $admin->id, 'target_user_id' => $user?->id, 'mentor_profile_id' => $profile?->id, 'token_hash' => hash('sha256', $token), 'generation' => 1, 'expires_at' => now()->addDays(14)]);
            if ($user) {
                MentorMailAttempt::forceCreate(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'mentor_profile_id' => $profile->id, 'invitation_id' => $invitation->id, 'event_type' => 'activation', 'event_key' => 'activation:length-check', 'generation' => 1, 'credential_version' => 1, 'recipient' => $user->email, 'status' => 'queued']);
            }
            Auth::logout();
            $before = User::count();
            $hash = $user?->password;
            foreach ([str_repeat('a', 73), str_repeat('é', 37)] as $password) {
                $service = app($purpose === 'activation' ? ActivateMentorAccount::class : AcceptMentorInvitation::class);
                $this->rejected(fn () => $service->execute($invitation->id, $token, 1, data: ['password' => $password, 'password_confirmation' => $password, 'privacy' => true]));
                $this->assertNull($invitation->fresh()->accepted_at);
                $this->assertNull($invitation->fresh()->activated_at);
                $this->assertSame($before, User::count());
                if ($user) {
                    $this->assertSame($hash, $user->fresh()->password);
                    $this->assertSame('invited', $user->fresh()->status->value);
                }
            }
        }
    }

    public function test_administrator_creation_rejects_an_oversized_password(): void
    {
        $password = str_repeat('é', 37);
        $this->artisan('trophy:create-admin')
            ->expectsQuestion('Administrator email', 'administrator@example.test')
            ->expectsQuestion('Name', 'Administrator')
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
