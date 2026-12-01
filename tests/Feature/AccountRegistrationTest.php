<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Notification::fake();
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['role' => 'student', 'email' => 'Student@Example.test', 'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123', 'privacy' => '1'], $overrides);
    }

    public function test_student_registers_with_pending_verification_and_private_draft(): void
    {
        $this->post('/register', $this->data())->assertRedirect('/account/profile');
        $user = User::first();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('student@example.test', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame('2026-12-01-draft', $user->privacy_terms_version);
        $this->assertTrue(Hash::check('a-long-password-123', $user->password));
        $this->assertSame($user->email, $user->studentProfile->contact_email);
        $this->get('/account/profile')->assertOk();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('account_mail_attempts', 1);
    }

    public function test_missing_consent_or_admin_role_is_rejected(): void
    {
        $this->post('/register', $this->data(['privacy' => '0']))->assertSessionHasErrors('privacy');
        $this->post('/register', $this->data(['role' => 'administrator']))->assertSessionHasErrors('role');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_normalized_duplicate_does_not_replace_consent_or_create_orphan(): void
    {
        $this->post('/register', $this->data());
        $stamp = User::first()->privacy_accepted_at;
        auth()->logout();
        $this->post('/register', $this->data(['email' => ' student@example.test ']))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('student_profiles', 1);
        $this->assertTrue($stamp->equalTo(User::first()->privacy_accepted_at));
    }

    public function test_profile_creation_failure_rolls_back_user_and_consent(): void
    {
        Event::listen('eloquent.creating: '.StudentProfile::class, fn () => throw new \RuntimeException('Simulated profile failure'));
        try {
            app(RegisterAccount::class)->execute($this->data());
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated profile failure', $e->getMessage());
        } $this->assertDatabaseCount('users', 0);
    }

    public function test_role_choice_precedes_account_form(): void
    {
        $this->get('/register')->assertSee('Choose how')->assertDontSee('name="password"', false);
        $this->get('/register?role=student')->assertSee('name="password"', false);
    }
}
