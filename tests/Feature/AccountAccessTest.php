<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_login_logout_and_version(): void
    {
        $u = User::factory()->create();
        $u->studentProfile()->create(['contact_email' => $u->email]);
        $this->post('/login', ['email' => strtoupper($u->email), 'password' => 'password'])->assertRedirect('/account')->assertSessionHas('credential_version', 1);
        $this->get('/account/profile')->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/account/profile')->assertRedirect('/login');
    }

    public function test_all_registration_roles_route_correctly(): void
    {
        foreach (['startup' => '/account/profile', 'mentor' => '/account/mentor-welcome'] as $role => $url) {
            $this->post('/register', ['email' => $role.'@example.test', 'role' => $role, 'password' => 'long-password-123', 'password_confirmation' => 'long-password-123', 'privacy' => 1])->assertRedirect($url);
            $this->get($url)->assertOk();
            if ($role === 'mentor') {
                $this->get('/account/profile')->assertForbidden();
            } $this->post('/logout');
        }
    }

    public function test_inactive_login_and_session_are_denied(): void
    {
        $u = User::factory()->create(['status' => 'inactive']);
        $this->post('/login', ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($u)->withSession(['credential_version' => 1])->get('/account/profile')->assertForbidden();
    }

    public function test_stale_or_missing_versions_are_not_promoted(): void
    {
        $u = User::factory()->create(['credential_version' => 2]);
        $this->actingAs($u)->withSession(['credential_version' => 1])->get('/account/profile')->assertRedirect('/login');
        auth()->forgetGuards();
        $this->actingAs($u)->get('/account/profile')->assertRedirect('/login');
    }

    public function test_login_throttles_and_hides_account_existence(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        } $this->post('/login', ['email' => 'missing@example.test', 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'Too many login attempts. Please try again in a minute.']);
    }

    public function test_internal_destination_is_preserved_and_external_redirect_ignored(): void
    {
        $this->get('/register?mentor=42&redirect=https://evil.example')->assertSessionHas('selected_mentor_id', 42);
        $this->get('/register?mentor=https://evil.example')->assertSessionHas('selected_mentor_id', 42);
    }

    public function test_admin_middleware_rejects_nonadmin_and_inactive_admin(): void
    {
        Route::get('/test-admin', fn () => 'private')->middleware(['web', 'auth', 'account.active', 'credentials.current', 'administrator']);
        foreach ([['student', 'active'], ['administrator', 'inactive']] as [$role,$status]) {
            $u = User::factory()->create(compact('role', 'status'));
            auth()->forgetGuards();
            $this->actingAs($u)->withSession(['credential_version' => 1])->get('/test-admin')->assertForbidden();
        } $a = User::factory()->create(['role' => 'administrator']);
        auth()->forgetGuards();
        $this->actingAs($a)->withSession(['credential_version' => 1])->get('/test-admin')->assertOk();
    }
}
