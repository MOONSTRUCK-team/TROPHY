<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class AccountEmailConcurrencyTest extends RecoveryConcurrencyTest
{
    public function test_email_token_has_exactly_one_concurrent_consumer(): void
    {
        $user = User::factory()->create();
        $token = Password::broker('users')->createToken($user);
        $this->assertSame(['denied', 'success'], $this->race(['mode' => 'email-recovery', 'email' => $user->email, 'token' => $token]));
        $this->assertSame(2, $user->fresh()->credential_version);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('manual_password_reset_tokens', ['email' => $user->email]);
    }

    public function test_cross_channel_issuance_leaves_only_one_credential(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $user = User::factory()->create();
        $this->assertSame(['success', 'success'], $this->race(['mode' => 'cross-issue', 'email' => $user->email, 'admin_id' => $admin->id, 'target_id' => $user->id]));
        $count = DB::table('password_reset_tokens')->where('email', $user->email)->count() + DB::table('manual_password_reset_tokens')->where('email', $user->email)->count();
        $this->assertSame(1, $count);
    }
}
