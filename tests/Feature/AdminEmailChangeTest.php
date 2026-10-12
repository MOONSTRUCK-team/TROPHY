<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountAssistance;
use App\Models\User;
use App\Services\Accounts\ChangeLoginEmail;
use App\Services\Accounts\ManualPasswordRecovery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_correction_normalizes_login_revokes_access_and_preserves_independent_contact_and_role(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create(['password' => 'Original-password-123']);
        $u->studentProfile()->create(['contact_email' => 'private@example.test']);
        $old = $u->email;
        $this->actingAs($admin);
        $url = app(ManualPasswordRecovery::class)->issue($u, true);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        app(ChangeLoginEmail::class)->execute($u, '  NEW@example.test  ', true);
        $u->refresh();
        $this->assertSame('new@example.test', $u->email);
        $this->assertSame('private@example.test', $u->studentProfile->contact_email);
        $this->assertSame('student', $u->role->value);
        $this->assertDatabaseMissing('sessions', ['user_id' => $u->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $old]);
        $this->assertDatabaseHas('admin_action_logs', ['actor_id' => $admin->id, 'action' => 'login_email_changed']);
        $this->assertFalse(app(ManualPasswordRecovery::class)->valid($old, basename(parse_url($url, PHP_URL_PATH))));
        Auth::logout();
        Auth::forgetGuards();
        $this->post('/login', ['email' => $old, 'password' => 'Original-password-123'])->assertSessionHasErrors('email');
        Auth::forgetGuards();
        $this->post('/login', ['email' => $u->email, 'password' => 'Original-password-123'])->assertRedirect('/account');
    }

    public function test_old_confirmation_cannot_verify_corrected_address(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'administrator']);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $old = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($admin);
        app(ChangeLoginEmail::class)->execute($user, 'corrected-owner@example.test', true);
        $user->refresh();
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('account_mail_attempts', ['user_id' => $user->id, 'recipient' => $user->email, 'kind' => 'verification']);
        $this->actingAs($user)->withSession(['credential_version' => $user->credential_version])->get($old)->assertForbidden();
        $fresh = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($fresh)->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_collision_rolls_back_email_revocation_and_audit_and_identity_check_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($admin);
        foreach ([[$other->email, true], ['new@example.test', false]] as [$email,$checked]) {
            try {
                app(ChangeLoginEmail::class)->execute($u, $email, $checked);
                $this->fail('Rejected');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }$this->assertSame(1, $u->fresh()->credential_version);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertSame($u->email, $u->fresh()->email);
    }

    public function test_livewire_admin_controls_require_identity_check_and_only_admin_can_mutate(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Livewire::test(AccountAssistance::class)->set('targetEmail', $u->email)->set('newEmail', 'corrected@example.test')->call('changeLoginEmail')->assertHasErrors('identityChecked')->set('identityChecked', true)->call('changeLoginEmail')->assertHasNoErrors();
        $this->assertSame('corrected@example.test', $u->fresh()->email);
        $this->actingAs($u);
        $this->expectException(HttpException::class);
        app(ChangeLoginEmail::class)->execute($u, 'evil@example.test', true);
    }
}
