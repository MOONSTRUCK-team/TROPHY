<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\AcceptMentorInvitation;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\ReviewMentorProfile;
use App\Services\Mentors\SaveMentorProfile;
use App\Services\Mentors\SetMentorConsent;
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
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('trophy_testing', DB::selectOne('select current_database() as name')->name);
        DB::statement("SET TIME ZONE 'UTC'");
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

    private function race(string $mode, ?MentorInvitation $invitation, string $token, User $admin, array $extra = []): array
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::transactionLevel(), 'Process fixtures must be committed.');
        $file = tempnam(sys_get_temp_dir(), 'trophy-mentor-race-');
        chmod($file, 0600);
        file_put_contents($file, json_encode(array_replace(['mode' => $mode, 'invitation_id' => $invitation?->id,
            'token' => $token, 'generation' => $invitation?->generation, 'email' => strtoupper($invitation?->email ?? ''),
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
            foreach ([$file, $file.'.ready1', $file.'.ready2', $file.'.go', $file.'.checked1', $file.'.checked2'] as $temporary) {
                if (file_exists($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    private function pending(): array
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'profile.race@example.test', 'password' => 'Concurrent-password-123']);
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $data = ['full_name' => 'Race Željka 李', 'organization' => 'Race laboratory', 'job_title' => 'Adviser',
            'biography' => 'Original biography', 'contact_email' => 'private.race@example.test',
            'availability' => 'available', 'public_display_consent' => true];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId(['name' => 'Race '.$table, 'active' => true])];
        }
        $profile = app(SaveMentorProfile::class)->execute($mentor, $data, 1);
        $this->assertSame('pending', $profile->approval_status->value);

        return [$profile, $admin];
    }

    public function test_concurrent_distinct_administrators_create_vs_invite_leave_one_recoverable_onboarding_path(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $second = User::factory()->create(['role' => 'administrator']);
        $results = $this->race('create-invite', null, '', $admin, ['second_admin_id' => $second->id, 'email' => '  CROSS.PATH@EXAMPLE.TEST  ']);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $denial = collect($results)->sole(fn ($result) => $result['outcome'] === 'denied');
        $this->assertContains('email', $denial['fields']);
        $this->assertTrue($denial['record_guidance']);
        $credential = MentorInvitation::where('email', 'cross.path@example.test')->sole();
        $this->assertNull($credential->cancelled_at);
        $this->assertNull($credential->accepted_at);
        $this->assertNull($credential->activated_at);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $mentor = User::where('email', $credential->email)->first();
        if ($credential->purpose === 'activation') {
            $this->assertNotNull($mentor);
            $this->assertSame('invited', $mentor->status->value);
            $this->assertSame($mentor->id, $credential->target_user_id);
            $this->assertDatabaseCount('mentor_profiles', 1);
        } else {
            $this->assertSame('invitation', $credential->purpose);
            $this->assertNull($mentor);
            $this->assertDatabaseCount('mentor_profiles', 0);
        }
    }

    public function test_concurrent_catalog_duplicate_adds_return_name_validation_without_partial_writes(): void
    {
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $catalog) {
            $admin = User::factory()->create(['role' => 'administrator']);
            $second = User::factory()->create(['role' => 'administrator']);
            $results = $this->race('taxonomy-add', null, '', $admin, ['second_admin_id' => $second->id,
                'catalog' => $catalog, 'name' => 'Concurrent '.$catalog]);
            $outcomes = array_column($results, 'outcome');
            sort($outcomes);
            $this->assertSame(['denied', 'success'], $outcomes);
            $denial = collect($results)->sole(fn ($result) => $result['outcome'] === 'denied');
            $this->assertSame(['name'], $denial['fields']);
            $this->assertSame(1, DB::table($catalog)->where('name', 'Concurrent '.$catalog)->count());
        }
    }

    public function test_concurrent_catalog_duplicate_renames_return_name_validation_and_preserve_losing_category(): void
    {
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $catalog) {
            $admin = User::factory()->create(['role' => 'administrator']);
            $second = User::factory()->create(['role' => 'administrator']);
            $firstId = DB::table($catalog)->insertGetId(['name' => 'Original one', 'active' => true]);
            $secondId = DB::table($catalog)->insertGetId(['name' => 'Original two', 'active' => false]);
            $results = $this->race('taxonomy-rename', null, '', $admin, ['second_admin_id' => $second->id, 'catalog' => $catalog,
                'name' => 'Concurrent renamed category', 'first_category_id' => $firstId, 'second_category_id' => $secondId]);
            $outcomes = array_column($results, 'outcome');
            sort($outcomes);
            $this->assertSame(['denied', 'success'], $outcomes);
            $denial = collect($results)->sole(fn ($result) => $result['outcome'] === 'denied');
            $this->assertSame(['name'], $denial['fields']);
            $this->assertSame(1, DB::table($catalog)->where('name', 'Concurrent renamed category')->count());
            $this->assertSame(1, DB::table($catalog)->whereIn('name', ['Original one', 'Original two'])->count());
            $this->assertTrue((bool) DB::table($catalog)->where('id', $firstId)->value('active'));
            $this->assertFalse((bool) DB::table($catalog)->where('id', $secondId)->value('active'));
        }
    }

    private function profileRace(string $mode, MentorProfile $profile, User $admin, array $extra = []): array
    {
        return $this->race($mode, null, '', $admin, $extra + ['user_id' => $profile->user_id,
            'profile_id' => $profile->id, 'content_version' => $profile->content_version, 'consent_version' => $profile->consent_version]);
    }

    private function approveProfile(MentorProfile $profile, User $admin): MentorProfile
    {
        $this->actingAs($admin)->withSession(['credential_version' => 1]);

        return app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
    }

    public function test_save_and_decision_processes_never_approve_an_unreviewed_version(): void
    {
        [$profile, $admin] = $this->pending();
        $reviewedVersion = $profile->content_version;
        $results = $this->profileRace('save-decision', $profile, $admin);
        $this->assertSame('success', $results[0]['outcome']);
        $this->assertContains($results[1]['outcome'], ['success', 'denied']);
        $current = $profile->fresh();
        $this->assertSame('Concurrent edited biography', $current->biography);
        $this->assertSame($reviewedVersion + 1, $current->content_version);
        $approved = $results[1]['outcome'] === 'success';
        $this->assertSame($approved ? 'approved' : 'pending', $current->approval_status->value);
        $this->assertSame($approved ? 1 : 0, AdminActionLog::where('action', 'mentor_approved')->count());
        if ($approved) {
            // Decision first: the subsequent valid approved edit publishes immediately.
            $this->assertSame($reviewedVersion, AdminActionLog::where('action', 'mentor_approved')->sole()->reviewed_content_version);
            $this->assertSame($admin->id, $current->approved_by);
        }
    }

    public function test_competing_decisions_record_one_authoritative_audit_and_outcome(): void
    {
        [$profile, $admin] = $this->pending();
        $outcomes = array_column($this->profileRace('two-decisions', $profile, $admin), 'outcome');
        sort($outcomes);
        $this->assertSame(['denied', 'success'], $outcomes);
        $audit = AdminActionLog::where('target_user_id', $profile->user_id)->sole();
        $this->assertContains($audit->action, ['mentor_approved', 'mentor_rejected']);
        $this->assertSame($profile->content_version, $audit->reviewed_content_version);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertSame($audit->action === 'mentor_approved' ? 'approved' : 'rejected', $profile->fresh()->approval_status->value);
        $this->assertSame(1, MentorMailAttempt::where('audit_id', $audit->id)->count());
    }

    public function test_withdrawal_and_stale_profile_save_never_restore_consent(): void
    {
        [$profile, $admin] = $this->pending();
        $profile = $this->approveProfile($profile, $admin);
        $version = $profile->consent_version;
        $results = $this->profileRace('withdraw-save', $profile, $admin, ['save_data' => [
            'biography' => 'Racing consent save', 'public_display_consent' => true,
            'content_version' => $profile->content_version, 'consent_version' => $version]]);
        $this->assertSame('success', $results[0]['outcome']);
        $this->assertContains($results[1]['outcome'], ['success', 'denied']);
        $this->assertSame($version + 1, $profile->fresh()->consent_version);
        $this->assertNotNull($profile->fresh()->consent_withdrawn_at);
        $this->assertSame('approved', $profile->fresh()->approval_status->value);
        $this->assertNull(app(MentorPublication::class)->project($profile));
    }

    public function test_administrator_hide_wins_over_parallel_consent_renewal(): void
    {
        [$profile, $admin] = $this->pending();
        $profile = $this->approveProfile($profile, $admin);
        $profile = app(SetMentorConsent::class)->execute($profile->user, ['consent' => false], 1);
        $results = $this->profileRace('hide-renew', $profile, $admin);
        $this->assertSame('success', $results[0]['outcome']);
        $this->assertContains($results[1]['outcome'], ['success', 'denied']);
        $this->assertNotNull($profile->fresh()->hidden_at);
        $this->assertSame('Concurrent administrator restriction', $profile->fresh()->hide_reason);
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_hidden')->count());
        $this->assertNull(app(MentorPublication::class)->project($profile));
    }

    public function test_parallel_availability_saves_serialize_without_losing_profile_or_review_state(): void
    {
        [$profile, $admin] = $this->pending();
        $version = $profile->content_version;
        $this->assertSame(['success', 'success'], array_column($this->profileRace('parallel-availability', $profile, $admin), 'outcome'));
        $current = $profile->fresh();
        $this->assertContains($current->availability->value, ['limited', 'not_accepting_requests']);
        $this->assertSame($version + 2, $current->content_version);
        $this->assertSame('pending', $current->approval_status->value);
        $this->assertSame(1, $current->review_cycle);
        $this->assertSame('Original biography', $current->biography);
        $this->assertSame(1, MentorMailAttempt::where('event_type', 'pending_review')->count());
    }

    public function test_duplicate_completion_records_original_authorizer_and_mentor_performer_once(): void
    {
        [$invitation, $token, $admin] = $this->invitation();
        auth()->logout();
        $profile = app(AcceptMentorInvitation::class)->execute($invitation->id, $token, 1, null, null,
            ['password' => 'Completion-password-123', 'password_confirmation' => 'Completion-password-123', 'privacy' => '1']);
        $data = ['full_name' => 'Completed racing mentor', 'organization' => 'Race lab', 'job_title' => 'Mentor',
            'biography' => 'Completion biography', 'contact_email' => 'private.completion@example.test',
            'availability' => 'available', 'public_display_consent' => true];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId(['name' => 'Completion '.$table, 'active' => true])];
        }
        $this->assertSame(['success', 'success'], array_column($this->profileRace('double-completion', $profile, $admin, ['save_data' => $data]), 'outcome'));
        $audit = AdminActionLog::where('action', 'mentor_invitation_approved')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($profile->user_id, $audit->performed_by);
        $this->assertSame(AdminActionLog::where('action', 'mentor_invitation_issued')->sole()->id, $audit->issuance_id);
        $this->assertSame($admin->id, $profile->fresh()->approved_by);
        $this->assertNotNull(app(MentorPublication::class)->project($profile));
        $this->assertDatabaseCount('mentor_profiles', 1);
    }

    public function test_duplicate_mail_processes_submit_one_owned_event_once(): void
    {
        [$profile, $admin] = $this->pending();
        $profile = $this->approveProfile($profile, $admin);
        $attempt = MentorMailAttempt::where('event_type', 'approval')->sole();
        $results = $this->profileRace('duplicate-worker', $profile, $admin, ['attempt_id' => $attempt->id]);
        $this->assertSame(['success', 'success'], array_column($results, 'outcome'));
        $this->assertSame(1, array_sum(array_column($results, 'sent')));
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->submitted_at);
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_approved')->count());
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
