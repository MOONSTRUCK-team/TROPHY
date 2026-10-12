<?php

namespace Tests\Feature;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManualPasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_recovery_changes_password_and_revokes_real_session_rows_without_email(): void
    {
        $this->withoutVite();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create(['remember_token' => 'old-remember-token']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        foreach (['device-one', 'device-two'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => base64_encode('{}'), 'last_activity' => time()]);
        }
        $url = app(ManualPasswordRecovery::class)->issue($u, true);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertNotSame($token, DB::table('manual_password_reset_tokens')->where('email', $u->email)->value('token'));
        $this->get($url)->assertOk()->assertSee('Set new password')->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/account-assistance/reset-password', ['email' => $q['email'], 'token' => $token, 'password' => 'A-new-password-123', 'password_confirmation' => 'A-new-password-123'])->assertRedirect('/login');
        $u->refresh();
        $this->assertTrue(Hash::check('A-new-password-123', $u->password));
        $this->assertSame(2, $u->credential_version);
        $this->assertNotSame('old-remember-token', $u->remember_token);
        $this->assertDatabaseMissing('sessions', ['user_id' => $u->id]);
        $this->assertDatabaseMissing('manual_password_reset_tokens', ['email' => $u->email]);
        $this->assertDatabaseHas('admin_action_logs', ['actor_id' => $admin->id, 'target_user_id' => $u->id, 'action' => 'password_recovery_completed']);
        $this->assertStringNotContainsString($token, AdminActionLog::all()->toJson());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }
}
