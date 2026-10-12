<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RecoverySecurityTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $u): array
    {
        $url = app(ManualPasswordRecovery::class)->issue($u, true);

        return [basename(parse_url($url, PHP_URL_PATH)), $url];
    }

    public function test_expiry_boundary_replacement_binding_inactive_account_and_replay(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($admin);
        $service = app(ManualPasswordRecovery::class);
        $this->travelTo(now()->startOfSecond());
        [$old] = $this->link($u);
        [$token,$url] = $this->link($u);
        $this->assertFalse($service->valid($u->email, $old));
        $this->assertFalse($service->valid($other->email, $token));
        $this->travel(48)->hours();
        $this->assertTrue($service->valid($u->email, $token));
        $this->travel(1)->seconds();
        $this->assertFalse($service->valid($u->email, $token));
        $this->get($url)->assertSee('invalid or expired')->assertHeaderContains('Cache-Control', 'no-store');
        $this->travelBack();
        [$token] = $this->link($u);
        $u->status = 'inactive';
        $u->save();
        $this->assertFalse($service->valid($u->email, $token));
        $u->status = 'active';
        $u->save();
        $service->consume($u->email, $token, 'Password-after-recovery');
        $this->assertFalse($service->valid($u->email, $token));
        try {
            $service->consume($u->email, $token, 'Replay-password-123');
            $this->fail('Replay rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('token', $e->errors());
        }
    }

    public function test_support_is_honest_and_public_requests_do_not_enumerate(): void
    {
        $this->withoutVite();
        config(['trophy.support_email' => null]);
        $this->get('/forgot-password')->assertSee('contact details are being prepared');
        config(['trophy.support_email' => 'support@example.test']);
        $this->get('/forgot-password')->assertSee('mailto:support@example.test');
        $this->post('/forgot-password', ['email' => 'someone@example.test'])->assertRedirect('/forgot-password')->assertSessionHas('status', 'If an active account exists, a recovery email will be queued.');
        $this->post('/reset-password', ['email' => 'missing@example.test', 'token' => 'bad', 'password' => 'long-password-123', 'password_confirmation' => 'long-password-123'])->assertSessionHasErrors('token')->assertHeaderContains('Cache-Control', 'no-store');
        $this->assertArrayNotHasKey('token', session()->getOldInput());
    }

    public function test_legacy_remember_cookie_cannot_authenticate_after_recovery(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create(['remember_token' => 'legacy-remember-token']);
        $this->actingAs($admin);
        $cookie = $u->id.'|'.$u->remember_token.'|'.$u->password;
        $name = Auth::guard()->getRecallerName();
        [$token] = $this->link($u);
        app(ManualPasswordRecovery::class)->consume($u->email, $token, 'Password-after-recovery');
        Auth::logout();
        Auth::forgetGuards();
        $this->withCookie($name, $cookie)->get('/account')->assertRedirect('/login');
    }
}
