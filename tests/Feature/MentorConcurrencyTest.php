<?php

namespace Tests\Feature;

use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\User;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MentorConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        config(['mail.default' => 'array']);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('mentor_mail_attempts')->delete();
                // Delete dependent disposable fixture events before their issuance rows.
                foreach (DB::table('admin_action_logs')->whereNotNull('invitation_id')->orderByDesc('id')->pluck('id') as $auditId) {
                    DB::table('admin_action_logs')->where('id', $auditId)->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function invitation(): array
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        $invitation = app(ManageMentorInvitation::class)->issue($admin, 'race.mentor@example.test', 'Race Mentor', 1);
        $payload = json_decode(DB::table('jobs')->sole()->payload, true, flags: JSON_THROW_ON_ERROR);
        $job = unserialize(Crypt::decrypt($payload['data']['command']));

        return [$invitation, $job->invitationToken, $admin];
    }

    private function activation(): array
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        $invitation = app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Concurrent created mentor', 'email' => 'concurrent.activation@example.test'], 1);
        $payload = json_decode(DB::table('jobs')->sole()->payload, true, flags: JSON_THROW_ON_ERROR);
        $job = unserialize(Crypt::decrypt($payload['data']['command']));

        return [$invitation, $job->invitationToken, $admin];
    }

    private function race(string $mode, MentorInvitation $invitation, string $token, User $admin, array $extra = []): array
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::transactionLevel(), 'Process fixtures must be committed.');
        $file = tempnam(sys_get_temp_dir(), 'trophy-mentor-race-');
        chmod($file, 0600);
        file_put_contents($file, json_encode(array_replace(['mode' => $mode, 'invitation_id' => $invitation->id,
            'token' => $token, 'generation' => $invitation->generation, 'email' => strtoupper($invitation->email),
            'admin_id' => $admin->id], $extra), JSON_THROW_ON_ERROR));
        $workers = [];
        try {
            foreach ([1, 2] as $index) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/mentor-race-worker.php'), $file, (string) $index],
                    base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'trophy_testing',
                        'BCRYPT_ROUNDS' => '4', 'MAIL_MAILER' => 'array']);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (! file_exists($file.'.ready1') || ! file_exists($file.'.ready2')) {
                foreach ($workers as $worker) {
                    $this->assertTrue($worker->isRunning(), 'Race worker stopped before ready: '.$worker->getOutput().$worker->getErrorOutput());
                }
                $this->assertLessThan($deadline, microtime(true), 'Race workers did not become ready within 10 seconds.');
                usleep(10000);
            }
            file_put_contents($file.'.go', 'go');
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getOutput().$worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            foreach ([$file, $file.'.ready1', $file.'.ready2', $file.'.go'] as $temporary) {
                if (file_exists($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    public function test_two_processes_cannot_redeem_one_invitation_twice(): void
    {
        [$invitation, $token, $admin] = $this->invitation();
        $outcomes = array_column($this->race('double-redeem', $invitation, $token, $admin), 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertSame(1, User::where('email', $invitation->email)->count());
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
        $this->assertSame('cancelled', MentorMailAttempt::sole()->status);
    }

    public function test_cancel_and_redeem_processes_have_one_authoritative_winner(): void
    {
        [$invitation, $token, $admin] = $this->invitation();
        $results = $this->race('cancel-redeem', $invitation, $token, $admin);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $invitation->refresh();
        $this->assertNotSame($invitation->accepted_at !== null, $invitation->cancelled_at !== null);
        $this->assertSame($invitation->accepted_at ? 1 : 0, User::where('email', $invitation->email)->count());
        $this->assertSame($invitation->accepted_at ? 1 : 0, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
        $this->assertSame($invitation->cancelled_at ? 1 : 0, AdminActionLog::where('action', 'mentor_invitation_cancelled')->count());
        $this->assertSame('cancelled', MentorMailAttempt::sole()->status);
    }

    public function test_regenerate_and_old_generation_redeem_processes_have_one_authoritative_winner(): void
    {
        [$invitation, $token, $admin] = $this->invitation();
        $results = $this->race('regenerate-redeem', $invitation, $token, $admin);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $invitation->refresh();
        if ($invitation->accepted_at) {
            $this->assertSame(1, $invitation->generation);
            $this->assertDatabaseCount('mentor_mail_attempts', 1);
        } else {
            $this->assertSame(2, $invitation->generation);
            $this->assertNotSame(hash('sha256', $token), $invitation->token_hash);
            $this->assertDatabaseCount('mentor_mail_attempts', 2);
            $this->assertSame('queued', MentorMailAttempt::where('generation', 2)->sole()->status);
        }
        $this->assertSame('cancelled', MentorMailAttempt::where('generation', 1)->sole()->status);
        $this->assertSame($invitation->accepted_at ? 1 : 0, User::where('email', $invitation->email)->count());
        $this->assertSame($invitation->accepted_at ? 1 : 0, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
        $this->assertSame($invitation->accepted_at ? 0 : 1, AdminActionLog::where('action', 'mentor_invitation_regenerated')->count());
    }

    public function test_registration_and_invitation_redeem_processes_keep_one_normalized_fixed_role_identity(): void
    {
        [$invitation, $token, $admin] = $this->invitation();
        $results = $this->race('registration-redeem', $invitation, $token, $admin);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $winner = User::where('email', $invitation->email)->sole();
        $invitation->refresh();
        if ($invitation->accepted_at) {
            $this->assertSame('mentor', $winner->role->value);
            $this->assertSame($winner->id, $invitation->target_user_id);
            $this->assertDatabaseCount('mentor_profiles', 1);
            $this->assertDatabaseCount('student_profiles', 0);
        } else {
            $this->assertSame('student', $winner->role->value);
            $this->assertFalse($winner->hasVerifiedEmail());
            $this->assertDatabaseCount('mentor_profiles', 0);
            $this->assertDatabaseCount('student_profiles', 1);
        }
        $this->assertDatabaseCount('users', 2);
        $this->assertSame($invitation->accepted_at ? 1 : 0, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
    }

    public function test_concurrent_activate_processes_choose_one_first_password_and_one_terminal_credential(): void
    {
        [$invitation, $token, $admin] = $this->activation();
        $results = $this->race('double-activate', $invitation, $token, $admin);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $winner = collect($results)->sole(fn ($result) => $result['outcome'] === 'success');
        $mentor = User::where('email', $invitation->email)->sole();
        $this->assertTrue(Hash::check('Concurrent-activation-password-'.$winner['worker'], $mentor->password));
        $this->assertFalse(Hash::check('Concurrent-activation-password-'.($winner['worker'] === '1' ? '2' : '1'), $mentor->password));
        $this->assertTrue($mentor->isActive());
        $this->assertSame(2, $mentor->credential_version);
        $this->assertNotNull($invitation->fresh()->activated_at);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_activation_completed')->count());
        $this->assertSame(0, AdminActionLog::where('action', 'mentor_activation_approved')->count());
        $this->assertNull($mentor->mentorProfile->public_consent_at);
        $this->assertNull($mentor->mentorProfile->mentor_checked_at);
        $this->assertSame('cancelled', MentorMailAttempt::sole()->status);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
    }

    public function test_concurrent_regenerate_and_activate_leave_one_authoritative_generation_and_password(): void
    {
        [$invitation, $token, $admin] = $this->activation();
        $mentor = User::findOrFail($invitation->target_user_id);
        $passwordBefore = $mentor->password;
        $outcomes = array_column($this->race('regenerate-activate', $invitation, $token, $admin), 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $invitation->refresh();
        $mentor->refresh();
        if ($invitation->activated_at) {
            $this->assertSame(1, $invitation->generation);
            $this->assertTrue($mentor->isActive());
            $this->assertTrue(Hash::check('Concurrent-activation-password-1', $mentor->password));
            $this->assertSame(2, $mentor->credential_version);
            $this->assertDatabaseCount('mentor_mail_attempts', 1);
        } else {
            $this->assertSame(2, $invitation->generation);
            $this->assertSame('invited', $mentor->status->value);
            $this->assertSame($passwordBefore, $mentor->password);
            $this->assertSame(1, $mentor->credential_version);
            $this->assertNotSame(hash('sha256', $token), $invitation->token_hash);
            $this->assertSame('queued', MentorMailAttempt::where('generation', 2)->sole()->status);
        }
        $this->assertSame($invitation->activated_at ? 1 : 0, AdminActionLog::where('action', 'mentor_activation_completed')->count());
        $this->assertSame($invitation->activated_at ? 0 : 1, AdminActionLog::where('action', 'mentor_activation_regenerated')->count());
        $this->assertSame('cancelled', MentorMailAttempt::where('generation', 1)->sole()->status);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
    }

    public function test_concurrent_administrators_create_only_one_normalized_invited_mentor_profile_and_activation(): void
    {
        [$unrelated, $token, $admin] = $this->invitation();
        $secondAdmin = User::factory()->create(['role' => 'administrator']);
        $outcomes = array_column($this->race('double-create', $unrelated, $token, $admin,
            ['email' => '  CONCURRENT.CREATE@EXAMPLE.TEST  ', 'second_admin_id' => $secondAdmin->id]), 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $mentor = User::where('email', 'concurrent.create@example.test')->sole();
        $profile = $mentor->mentorProfile()->sole();
        $invitation = MentorInvitation::where('email', $mentor->email)->sole();
        $this->assertSame('mentor', $mentor->role->value);
        $this->assertSame('invited', $mentor->status->value);
        $this->assertFalse($mentor->hasVerifiedEmail());
        $this->assertSame('admin_created', $profile->joining_path);
        $this->assertSame($profile->authorizing_admin_id, $invitation->authorizing_admin_id);
        $this->assertSame($mentor->id, $invitation->target_user_id);
        $this->assertSame($profile->id, $invitation->mentor_profile_id);
        $this->assertNull($invitation->activated_at);
        $this->assertNull($profile->public_consent_at);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_activation_issued')->count());
        $this->assertSame(1, MentorMailAttempt::where('event_type', 'activation')->count());
        $this->assertDatabaseCount('jobs', 2);
    }
}
