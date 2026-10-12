<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_requires_current_password_and_confirmation_and_fixed_fields_are_ignored(): void
    {
        $this->withoutVite();
        $u = User::factory()->create(['password' => 'Original-password-123']);
        $this->actingAs($u)->withSession(['credential_version' => 1]);
        $this->get('/account/settings')->assertOk()->assertSee('Login email:')->assertSee('edit your profile');
        $this->put('/account/password', ['current_password' => 'incorrect', 'password' => 'New-password-123', 'password_confirmation' => 'New-password-123'])->assertSessionHasErrors('current_password');
        $this->put('/account/password', ['current_password' => 'Original-password-123', 'password' => 'New-password-123', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => 'Original-password-123', 'password' => 'New-password-123', 'password_confirmation' => 'New-password-123', 'email' => 'spoof@example.test', 'role' => 'administrator'])->assertRedirect('/account/settings');
        $u->refresh();
        $this->assertTrue(Hash::check('New-password-123', $u->password));
        $this->assertSame('student', $u->role->value);
        $this->assertNotSame('spoof@example.test', $u->email);
        $this->get('/account/settings')->assertOk();
    }
}
