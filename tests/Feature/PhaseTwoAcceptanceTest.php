<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PhaseTwoAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_profile_settings_logout_and_mentor_profile_with_verification(): void
    {
        $this->withoutVite();
        Mail::fake();
        Notification::fake();
        $this->post('/register', ['role' => 'student', 'email' => 'student@example.test', 'password' => 'Original-password-123', 'password_confirmation' => 'Original-password-123', 'privacy' => '1'])->assertRedirect('/account/profile');
        $u = User::where('email', 'student@example.test')->firstOrFail();
        $this->assertNull($u->email_verified_at);
        $this->put('/account/profile', ['full_name' => 'Student', 'contact_email' => 'private@example.test', 'institution' => 'School', 'field_of_interest' => 'Science', 'location' => 'City', 'goals' => 'Learn'])->assertRedirect();
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $u->id, 'hash' => sha1($u->email)]);
        $this->get($url)->assertRedirect();
        $this->assertTrue(app(RequestEligibility::class)->allows($u->fresh()));
        $this->get('/account/settings')->assertOk();
        $this->get('/')->assertDontSee('private@example.test');
        $this->post('/logout')->assertRedirect('/');
        Auth::forgetGuards();
        $this->post('/register', ['role' => 'mentor', 'email' => 'mentor@example.test', 'password' => 'Original-password-123', 'password_confirmation' => 'Original-password-123', 'privacy' => '1'])->assertRedirect('/account/mentor-profile');
        $this->get('/account/mentor-profile')->assertOk()->assertSee('Mentor profile');
        $this->get('/account/mentor-welcome')->assertRedirect('/account/mentor-profile');
        $this->assertDatabaseMissing('student_profiles', ['user_id' => User::where('email', 'mentor@example.test')->value('id')]);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }
}
