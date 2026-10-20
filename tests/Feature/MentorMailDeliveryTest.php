<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Jobs\SendMentorMail;
use App\Mail\MentorPendingReviewMail;
use App\Mail\MentorReviewOutcomeMail;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use App\Services\Mentors\MentorMailDelivery;
use App\Services\Mentors\ReviewMentorProfile;
use App\Services\Mentors\SaveMentorProfile;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MentorMailDeliveryTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    private function pendingProfile(): MentorProfile
    {
        $mentor = app(RegisterAccount::class)->execute([
            'role' => 'mentor', 'email' => fake()->unique()->safeEmail(), 'password' => 'a-long-password-123',
        ]);
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $data = ['full_name' => '<script>alert("mentor")</script>', 'organization' => 'Outcome lab',
            'job_title' => 'Mentor', 'biography' => 'Useful professional biography.',
            'contact_email' => 'private-only@example.test', 'availability' => 'available',
            'public_display_consent' => true];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId([
                'name' => 'Mail '.$table.' '.$mentor->id, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ])];
        }

        return app(SaveMentorProfile::class)->execute($mentor, $data, 1)->fresh();
    }

    private function approve(MentorProfile $profile): AdminActionLog
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1, 'INTERNAL VETTING SECRET');

        return AdminActionLog::where('target_user_id', $profile->user_id)->sole();
    }

    private function runWorker(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', [
            'connection' => 'database', '--queue' => 'account-mail', '--once' => true, '--sleep' => 0,
        ]));
    }

    public function test_pending_transition_notifies_current_active_admins_once_per_cycle_and_not_for_edits(): void
    {
        $admins = collect([
            User::factory()->create(['role' => 'administrator']),
            User::factory()->create(['role' => 'administrator']),
        ]);
        User::factory()->create(['role' => 'administrator', 'status' => 'inactive']);
        User::factory()->create(['role' => 'administrator', 'status' => 'suspended']);
        User::factory()->create(['role' => 'student']);
        $profile = $this->pendingProfile();
        $attempts = MentorMailAttempt::where('event_type', 'pending_review')->get();
        $this->assertCount(2, $attempts);
        $this->assertSame($admins->pluck('email')->sort()->values()->all(), $attempts->pluck('recipient')->sort()->values()->all());
        $this->assertSame(1, $attempts->pluck('event_key')->unique()->count());
        foreach ($attempts as $attempt) {
            $this->assertSame($profile->id, $attempt->mentor_profile_id);
            $this->assertSame($profile->review_cycle, $attempt->review_cycle);
            $this->assertSame($profile->review_cycle, $attempt->generation);
            $this->assertSame('queued', $attempt->status);
        }
        $this->assertDatabaseCount('jobs', 2);
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Edited while pending.'], 1);
        app(SaveMentorProfile::class)->execute($profile->user, [], 1);
        $this->assertSame(2, MentorMailAttempt::where('event_type', 'pending_review')->count());
        $this->assertDatabaseCount('jobs', 2);
        $admin = $admins->first();
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        $profile->refresh();
        app(ReviewMentorProfile::class)->requestChanges($admin, $profile, $profile->content_version, 1, 'Clarify support.');
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Clarified and complete.'], 1);
        $next = MentorMailAttempt::where('event_type', 'pending_review')->where('review_cycle', $profile->review_cycle + 1)->get();
        $this->assertCount(2, $next);
        $this->assertNotSame($attempts->first()->event_key, $next->first()->event_key);
    }

    public function test_pending_notification_commits_after_profile_and_rollback_dispatches_nothing(): void
    {
        User::factory()->create(['role' => 'administrator']);
        DB::beginTransaction();
        $this->pendingProfile();
        $this->assertSame(1, MentorMailAttempt::where('event_type', 'pending_review')->count());
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_pending_encrypted_worker_targets_private_admin_page_and_deduplicates_delivery(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $profile = $this->pendingProfile();
        $attempt = MentorMailAttempt::where('event_type', 'pending_review')->sole();
        $payload = DB::table('jobs')->sole()->payload;
        $decoded = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(SendMentorMail::class, $decoded['data']['commandName']);
        $this->assertStringNotContainsString('O:', $decoded['data']['command']);
        $this->assertStringNotContainsString($admin->email, $payload);
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->runWorker();
        $this->assertSame('submitted', $attempt->fresh()->status);
        Mail::assertSent(MentorPendingReviewMail::class, function ($mail) use ($admin) {
            $html = $mail->render();
            $this->assertTrue($mail->hasTo($admin->email));
            $this->assertStringContainsString(url('/admin/mentor-reviews'), $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringNotContainsString('private-only@example.test', $html);

            return true;
        });
        (new SendMentorMail($attempt->id))->handle();
        (new SendMentorMail($attempt->id))->failed(new \RuntimeException('late duplicate'));
        Mail::assertSentCount(1);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
    }

    public function test_stale_pending_recipient_owner_event_and_generation_cancel_without_delivery(): void
    {
        Mail::fake();
        foreach (['admin_email', 'admin_inactive', 'admin_role', 'admin_credentials', 'owner_inactive', 'owner_role', 'owner_unverified', 'cycle', 'generation', 'decision', 'event_key'] as $obsolete) {
            // Isolate each intended recipient; earlier admins must not create extra attempts.
            User::where('role', 'administrator')->update(['status' => 'inactive']);
            $admin = User::factory()->create(['role' => 'administrator']);
            $profile = $this->pendingProfile();
            $attempt = MentorMailAttempt::where('mentor_profile_id', $profile->id)->where('event_type', 'pending_review')->sole();
            match ($obsolete) {
                'admin_email' => $admin->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
                'admin_inactive' => $admin->forceFill(['status' => 'inactive'])->save(),
                'admin_role' => $admin->forceFill(['role' => 'student'])->save(),
                'admin_credentials' => $admin->forceFill(['credential_version' => 2])->save(),
                'owner_inactive' => $profile->user->forceFill(['status' => 'inactive'])->save(),
                'owner_role' => $profile->user->forceFill(['role' => 'student'])->save(),
                'owner_unverified' => $profile->user->forceFill(['email_verified_at' => null])->save(),
                'cycle' => $profile->forceFill(['review_cycle' => $profile->review_cycle + 1])->save(),
                'generation' => $attempt->update(['generation' => $attempt->generation + 1]),
                'decision' => $profile->forceFill(['approval_status' => 'rejected'])->save(),
                'event_key' => $attempt->update(['event_key' => 'forged-pending-event']),
            };
            (new SendMentorMail($attempt->id))->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status, $obsolete);
            $this->assertNotNull($attempt->fresh()->cancelled_at, $obsolete);
        }
        Mail::assertNothingSent();
    }

    public function test_changes_and_rejection_outcomes_use_typed_escaped_private_mail_and_deduplicate_events(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        foreach (['requestChanges' => 'changes_requested', 'reject' => 'rejection'] as $action => $event) {
            User::where('role', 'administrator')->update(['status' => 'inactive']);
            $profile = $this->pendingProfile();
            $admin = User::factory()->create(['role' => 'administrator']);
            $this->actingAs($admin)->withSession(['credential_version' => 1]);
            $message = '<script>Mentor-facing '.$event.' explanation</script>';
            app(ReviewMentorProfile::class)->$action($admin, $profile, $profile->content_version, 1, $message, 'INTERNAL OUTCOME SECRET');
            $audit = AdminActionLog::where('target_user_id', $profile->user_id)->sole();
            $attempt = MentorMailAttempt::where('audit_id', $audit->id)->sole();
            $this->assertSame($event, $attempt->event_type);
            $again = app(MentorMailDelivery::class)->outcome($profile->fresh(), $audit);
            $this->assertSame($attempt->id, $again->id);
            (new SendMentorMail($attempt->id))->handle();
            (new SendMentorMail($attempt->id))->handle();
            $this->assertSame('submitted', $attempt->fresh()->status);
            Mail::assertSent(MentorReviewOutcomeMail::class, function ($mail) use ($profile, $message) {
                if (! $mail->hasTo($profile->user->email)) {
                    return false;
                }
                $html = $mail->render();
                $this->assertStringContainsString(e($message), $html);
                $this->assertStringNotContainsString($message, $html);
                foreach (['INTERNAL OUTCOME SECRET', 'private-only@example.test'] as $private) {
                    $this->assertStringNotContainsString($private, $html);
                }

                return true;
            });
        }
        Mail::assertSentCount(2);
    }

    public function test_stale_changes_outcome_cancels_after_resubmission_and_rejection_after_reopen(): void
    {
        Mail::fake();
        foreach (['requestChanges', 'reject'] as $action) {
            User::where('role', 'administrator')->update(['status' => 'inactive']);
            $profile = $this->pendingProfile();
            $admin = User::factory()->create(['role' => 'administrator']);
            $this->actingAs($admin)->withSession(['credential_version' => 1]);
            app(ReviewMentorProfile::class)->$action($admin, $profile, $profile->content_version, 1, 'Explanation');
            $attempt = MentorMailAttempt::where('mentor_profile_id', $profile->id)->whereIn('event_type', ['rejection', 'changes_requested'])->sole();
            $profile->refresh();
            if ($action === 'reject') {
                app(ReviewMentorProfile::class)->reopen($admin, $profile, $profile->content_version, 1);
            } else {
                app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Revised biography'], 1);
            }
            (new SendMentorMail($attempt->id))->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status);
        }
        Mail::assertNothingSent();
    }

    public function test_pending_transport_failure_keeps_pending_profile_and_sanitizes_diagnostics(): void
    {
        User::factory()->create(['role' => 'administrator']);
        $profile = $this->pendingProfile();
        $attempt = MentorMailAttempt::where('event_type', 'pending_review')->sole();
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('smtp://secret:password@provider'));
        try {
            (new SendMentorMail($attempt->id))->handle();
            $this->fail('Pending email transport failure remains retryable.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Mentor email submission failed.', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
        (new SendMentorMail($attempt->id))->failed(new \RuntimeException('private provider diagnostics'));
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $this->assertNotNull($profile->fresh()->submitted_at);
    }

    public function test_pending_edits_never_replay_notifications_to_an_administrator_added_later(): void
    {
        $profile = $this->pendingProfile();
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        User::factory()->create(['role' => 'administrator']);
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Still the same pending cycle'], 1);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(1, $profile->fresh()->review_cycle);
    }

    public function test_pending_notification_remains_valid_after_incomplete_pending_edits(): void
    {
        User::factory()->create(['role' => 'administrator']);
        $profile = $this->pendingProfile();
        $attempt = MentorMailAttempt::where('event_type', 'pending_review')->sole();
        app(SaveMentorProfile::class)->execute($profile->user, ['full_name' => null, 'biography' => null], 1);
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        Mail::fake();
        config(['mail.default' => 'smtp']);
        (new SendMentorMail($attempt->id))->handle();
        $this->assertSame('submitted', $attempt->fresh()->status);
        Mail::assertSent(MentorPendingReviewMail::class, fn ($mail) => str_contains($mail->render(), 'Unnamed mentor profile'));
        Mail::assertSentCount(1);
    }

    public function test_pending_queue_dispatch_failure_preserves_the_committed_submission(): void
    {
        User::factory()->create(['role' => 'administrator']);
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into "jobs"')) {
                throw new \RuntimeException('Queue unavailable with private provider diagnostics');
            }
        });
        $profile = $this->pendingProfile();
        $this->assertSame(MentorApprovalStatus::Pending, $profile->approval_status);
        $this->assertNotNull($profile->submitted_at);
        $this->assertSame('failed', MentorMailAttempt::where('event_type', 'pending_review')->sole()->status);
    }

    public function test_changes_and_rejection_remain_durable_when_the_outcome_transport_fails(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('smtp://private:secret@provider'));
        foreach (['requestChanges' => MentorApprovalStatus::ChangesRequested, 'reject' => MentorApprovalStatus::Rejected] as $action => $state) {
            User::where('role', 'administrator')->update(['status' => 'inactive']);
            $profile = $this->pendingProfile();
            $admin = User::factory()->create(['role' => 'administrator']);
            $this->actingAs($admin)->withSession(['credential_version' => 1]);
            app(ReviewMentorProfile::class)->$action($admin, $profile, $profile->content_version, 1, 'Saved mentor explanation', 'PRIVATE INTERNAL NOTE');
            $attempt = MentorMailAttempt::where('mentor_profile_id', $profile->id)->sole();
            try {
                (new SendMentorMail($attempt->id))->handle();
                $this->fail('Outcome transport failure must remain retryable.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Mentor email submission failed.', $e->getMessage());
                $this->assertNull($e->getPrevious());
            }
            (new SendMentorMail($attempt->id))->failed(new \RuntimeException('private diagnostics'));
            $this->assertSame('failed', $attempt->fresh()->status);
            $this->assertSame($state, $profile->fresh()->approval_status);
            $this->assertSame('Saved mentor explanation', $profile->fresh()->review_message);
            $this->assertSame(1, AdminActionLog::where('target_user_id', $profile->user_id)->count());
        }
    }

    public function test_outcome_attempt_commits_before_encrypted_job_and_rollback_dispatches_nothing(): void
    {
        $profile = $this->pendingProfile();
        DB::beginTransaction();
        $this->approve($profile);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->approve($profile->fresh());
        $attempt = MentorMailAttempt::sole();
        $job = DB::table('jobs')->sole();
        $this->assertSame('account-mail', $job->queue);
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(SendMentorMail::class, $payload['data']['commandName']);
        $this->assertStringNotContainsString('O:', $payload['data']['command']);
        foreach ([$attempt->recipient, 'INTERNAL VETTING SECRET', 'private-only@example.test'] as $private) {
            $this->assertStringNotContainsString($private, $job->payload);
        }
        $queued = new SendMentorMail($attempt->id);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $queued);
        $this->assertTrue($queued->afterCommit);
        $this->assertSame(3, $queued->tries);
        $this->assertSame(30, $queued->timeout);
        $this->assertSame([10, 30], $queued->backoff);
    }

    public function test_outcome_deduplicates_intended_recipient_for_the_same_decision_event(): void
    {
        $profile = $this->pendingProfile();
        $audit = $this->approve($profile);
        $attempt = MentorMailAttempt::sole();
        $again = app(MentorMailDelivery::class)->outcome($profile->fresh(), $audit);
        $this->assertSame($attempt->id, $again->id);
        $this->assertSame($profile->user->email, $attempt->recipient);
        $this->assertNotSame($profile->contact_email, $attempt->recipient);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('jobs', 1);
        $attributes = $attempt->getAttributes();
        unset($attributes['id'], $attributes['created_at'], $attributes['updated_at']);
        try {
            DB::transaction(fn () => MentorMailAttempt::create($attributes));
            $this->fail('Event and recipient uniqueness must also hold in the database.');
        } catch (QueryException $e) {
            $this->assertSame('23505', $e->getCode());
        }
    }

    public function test_encrypted_outcome_is_consumed_by_worker_and_submitted_never_claims_inbox_delivery(): void
    {
        $profile = $this->pendingProfile();
        $this->approve($profile);
        $attempt = MentorMailAttempt::sole();
        // Exercise the persisted encrypted job and renderer with no network send.
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->runWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->submitted_at);
        Mail::assertSent(MentorReviewOutcomeMail::class, fn ($mail) => $mail->hasTo($profile->user->email));
        Mail::assertSentCount(1);
        (new SendMentorMail($attempt->id))->handle();
        (new SendMentorMail($attempt->id))->failed(new \RuntimeException('Late duplicate callback'));
        $this->assertSame('submitted', $attempt->fresh()->status);
        Mail::assertSentCount(1);
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertSee('Approved.')
            ->assertDontSee('delivered to your inbox')->assertDontSee('Email delivered');
    }

    public function test_outcome_transport_failure_preserves_approved_status_and_sanitizes_failed_payload(): void
    {
        $profile = $this->pendingProfile();
        $this->approve($profile);
        $attempt = MentorMailAttempt::sole();
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('smtp://secret-user:secret-password@provider INTERNAL VETTING SECRET'));
        try {
            (new SendMentorMail($attempt->id))->handle();
            $this->fail('Transport failure must be retryable.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Mentor email submission failed.', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
        DB::table('jobs')->update(['attempts' => 2]);
        $this->runWorker();
        $this->assertSame('failed', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->failed_at);
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $failed = DB::table('failed_jobs')->sole();
        foreach (['secret-password', 'smtp://', 'INTERNAL VETTING SECRET', $profile->user->email] as $secret) {
            $this->assertStringNotContainsString($secret, $failed->payload);
            $this->assertStringNotContainsString($secret, $failed->exception);
        }
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertSee('Approved.')->assertDontSee('secret-password');
    }

    public function test_outcome_queue_dispatch_failure_cannot_erase_the_committed_approval(): void
    {
        $profile = $this->pendingProfile();
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into "jobs"')) {
                throw new \RuntimeException('Queue unavailable with private provider diagnostics');
            }
        });
        $this->approve($profile);
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertSame('failed', MentorMailAttempt::sole()->status);
    }

    public function test_obsolete_outcome_recipient_account_and_review_event_cancel_without_sending(): void
    {
        Mail::fake();
        foreach (['email', 'inactive', 'role', 'unverified', 'credentials', 'generation', 'event_key', 'event'] as $obsolete) {
            User::where('role', 'administrator')->update(['status' => 'inactive']);
            $profile = $this->pendingProfile();
            $this->approve($profile);
            $attempt = MentorMailAttempt::where('user_id', $profile->user_id)->sole();
            match ($obsolete) {
                'email' => $profile->user->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
                'inactive' => $profile->user->forceFill(['status' => 'inactive'])->save(),
                'role' => $profile->user->forceFill(['role' => 'student'])->save(),
                'unverified' => $profile->user->forceFill(['email_verified_at' => null])->save(),
                'credentials' => $profile->user->forceFill(['credential_version' => 2])->save(),
                'generation' => $attempt->update(['generation' => $attempt->generation + 1]),
                'event_key' => $attempt->update(['event_key' => 'forged-decision-event']),
                'event' => $profile->forceFill(['approval_status' => 'pending', 'review_cycle' => $profile->review_cycle + 1])->save(),
            };
            $this->runWorker();
            $this->assertSame('cancelled', $attempt->fresh()->status, $obsolete);
            $this->assertNotNull($attempt->fresh()->cancelled_at);
        }
        Mail::assertNothingSent();
    }

    public function test_outcome_renderer_escapes_profile_text_and_excludes_internal_or_contact_data(): void
    {
        $profile = $this->pendingProfile();
        $this->approve($profile);
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->runWorker();
        Mail::assertSent(MentorReviewOutcomeMail::class, function ($mail) {
            $html = $mail->render();
            $this->assertStringContainsString('&lt;script&gt;', $html);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringContainsString('approved', strtolower($html));
            $this->assertStringContainsString(route('account.mentor'), $html);
            foreach (['INTERNAL VETTING SECRET', 'private-only@example.test', 'delivered to your inbox'] as $private) {
                $this->assertStringNotContainsString($private, $html);
            }

            return true;
        });
    }

    public function test_additive_outcome_audit_schema_preserves_historic_recovery_references(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $owner = User::factory()->create();
        $this->actingAs($admin);
        $url = app(ManualPasswordRecovery::class)->issue($owner, true, 'Recovery history');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $issued = AdminActionLog::where('action', 'password_recovery_issued')->sole();
        app(ManualPasswordRecovery::class)->consume($query['email'], $token, 'new-strong-password-123');
        $completed = AdminActionLog::where('action', 'password_recovery_completed')->sole();
        $this->assertSame($owner->id, $issued->target_user_id);
        $this->assertSame($owner->id, $completed->target_user_id);
        $this->assertSame($issued->id, $completed->issuance_id);
        $this->assertSame($admin->id, $completed->actor_id);
        try {
            DB::transaction(fn () => AdminActionLog::create(['actor_id' => $admin->id, 'action' => 'password_recovery_issued']));
            $this->fail('The additive invitation subject must not permit subjectless account audits.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
    }

    public function test_outcome_shared_schema_allows_a_real_invitation_subject_without_a_fake_account(): void
    {
        // This schema fixture is not a mail-worker fixture. Roll it back before DatabaseMigrations
        // restores the old NOT NULL contract, which deliberately refuses to discard real audit history.
        DB::beginTransaction();
        try {
            $admin = User::factory()->create(['role' => 'administrator']);
            $invitationId = DB::table('mentor_invitations')->insertGetId([
                'purpose' => 'invitation', 'email' => 'future-mentor@example.test', 'full_name' => 'Future Mentor',
                'authorizing_admin_id' => $admin->id, 'token_hash' => hash('sha256', 'test-only-secret'),
                'generation' => 1, 'expires_at' => now()->addDays(14), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $audit = AdminActionLog::create([
                'actor_id' => $admin->id, 'performed_by' => $admin->id,
                'invitation_id' => $invitationId, 'action' => 'mentor_invitation_issued',
            ]);
            $this->assertNull($audit->target_user_id);
            $this->assertSame($invitationId, $audit->invitation_id);
            $this->assertDatabaseCount('users', 1);
            try {
                DB::transaction(fn () => AdminActionLog::create([
                    'actor_id' => $admin->id, 'invitation_id' => $invitationId + 1, 'action' => 'mentor_invitation_issued',
                ]));
                $this->fail('An invitation audit must reference a real subject.');
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode());
            }
            try {
                DB::transaction(fn () => AdminActionLog::create([
                    'actor_id' => $admin->id, 'invitation_id' => $invitationId, 'action' => 'password_recovery_issued',
                ]));
                $this->fail('Historic recovery actions still require an account subject.');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        } finally {
            DB::rollBack();
        }
    }
}
