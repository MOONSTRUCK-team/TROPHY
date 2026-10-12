<?php

namespace Tests\Feature;

use App\Jobs\SendAccountMail;
use App\Models\AccountMailAttempt;
use App\Models\User;
use App\Services\Accounts\AccountMailDelivery;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountMailDeliveryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_obsolete_jobs_cancel_and_resends_are_bounded(): void
    {
        $user = User::factory()->unverified()->create();
        $delivery = app(AccountMailDelivery::class);
        $first = $delivery->verification($user);
        $this->assertSame($first->id, $delivery->verification($user)->id);
        $user->forceFill(['email' => 'changed@example.test'])->save();
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true]);
        $this->assertSame('cancelled', $first->fresh()->status);
        $second = $delivery->verification($user);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_log_transport_fails_safely_and_failed_payload_is_encrypted(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->unverified()->create();
        $attempt = app(AccountMailDelivery::class)->verification($user);
        // A one-attempt worker invokes the real terminal callback.
        DB::table('jobs')->update(['attempts' => 2]);
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true]);
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $failed = DB::table('failed_jobs')->first();
        $this->assertNotNull($failed);
        $this->assertStringNotContainsString('signature=', $failed->payload);
        $this->assertStringNotContainsString('signature=', $failed->exception);
        $this->travel(61)->seconds();
        $this->assertNotSame($attempt->id, app(AccountMailDelivery::class)->verification($user)->id);
    }

    public function test_rollback_does_not_dispatch_and_terminal_status_is_immutable(): void
    {
        $user = User::factory()->unverified()->create();
        DB::beginTransaction();
        app(AccountMailDelivery::class)->verification($user);
        DB::rollBack();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('account_mail_attempts', 0);
        $attempt = AccountMailAttempt::create(['user_id' => $user->id, 'kind' => 'verification', 'recipient' => $user->email, 'credential_version' => 1, 'status' => 'submitted']);
        $job = new SendAccountMail($attempt->id, 'unused');
        $job->handle();
        $job->failed(new \RuntimeException);
        $this->assertSame('submitted', $attempt->fresh()->status);
    }

    public function test_owner_status_is_private_and_inactive_or_verified_jobs_cancel(): void
    {
        $this->withoutVite();
        $owner = User::factory()->unverified()->create();
        app(AccountMailDelivery::class)->verification($owner);
        $other = User::factory()->unverified()->create();
        $this->actingAs($other)->withSession(['credential_version' => 1])->get('/email/verify')->assertOk()->assertDontSee('Confirmation email queued');
        $owner->markEmailAsVerified();
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true]);
        $this->assertDatabaseHas('account_mail_attempts', ['user_id' => $owner->id, 'status' => 'cancelled']);
    }
}
