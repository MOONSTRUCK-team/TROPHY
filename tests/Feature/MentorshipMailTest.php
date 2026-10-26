<?php

namespace Tests\Feature;

use App\Jobs\SendMentorshipRequestMail;
use App\Mail\MentorshipRequestMail;
use App\Models\MentorshipRequest;
use App\Models\MentorshipRequestMailAttempt;
use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use App\Services\MentorshipRequests\CancelMentorshipRequest;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use App\Services\MentorshipRequests\MentorshipRequestMailDelivery;
use App\Services\MentorshipRequests\ProcessDueMentorshipRequests;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorshipMailTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    private function createRequest(string $message = 'Full original <script>message</script> 学生')
    {
        $mentor = $this->requestMentor();
        $user = $this->requester();
        $mentor->user->forceFill(['email' => 'mail-mentor-'.$mentor->user_id.'@example.test'])->save();
        $user->forceFill(['email' => 'mail-requester-'.$user->id.'@example.test'])->save();
        $this->signIn($user);

        return app(CreateMentorshipRequest::class)->execute($user, $mentor->id, $this->requestData($mentor, $message), 1);
    }

    public function test_account_moderation_blocks_queued_contact_mail_and_restore_never_revives_stale_credentials(): void
    {
        foreach (['new_request', 'accepted'] as $event) {
            $record = $this->createRequest();
            $mentor = User::findOrFail($record->mentor_user_id);
            if ($event === 'accepted') {
                $this->signIn($mentor);
                app(DecideMentorshipRequest::class)->accept($mentor, $record->id, 1);
            }
            $attempts = MentorshipRequestMailAttempt::where('request_id', $record->id)->where('event_type', $event)->get();
            $admin = User::factory()->create(['role' => 'administrator']);
            $this->signIn($admin);
            $service = app(ManageAccountStatus::class);
            $service->deactivate($admin, $mentor, 1, 'PRIVATE QUEUED REASON');
            foreach ($attempts as $attempt) {
                (new SendMentorshipRequestMail($attempt->id))->handle();
                $this->assertSame('cancelled', $attempt->fresh()->status);
                $this->assertNull($attempt->fresh()->submitted_at);
            }
            $service->restore($admin, $mentor, 1);
            foreach ($attempts as $attempt) {
                (new SendMentorshipRequestMail($attempt->id))->handle();
                $this->assertSame('cancelled', $attempt->fresh()->status);
            }
            $this->assertSame($event === 'accepted' ? 'accepted' : 'pending', $record->fresh()->status->value);
        }
        // A worker that first wakes after restore still rejects the old recipient credential generation.
        $record = $this->createRequest();
        $mentor = User::findOrFail($record->mentor_user_id);
        $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->sole();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $service->deactivate($admin, $mentor, 1, 'Reason');
        $service->restore($admin, $mentor, 1);
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_non_delivery_transports_never_receive_private_message_or_contacts(): void
    {
        foreach (['log', 'array', 'failover'] as $transport) {
            foreach (['new_request', 'accepted'] as $event) {
                $record = $this->createRequest('PRIVATE TRANSPORT SENTINEL');
                if ($event === 'accepted') {
                    $mentor = User::findOrFail($record->mentor_user_id);
                    $this->signIn($mentor);
                    app(DecideMentorshipRequest::class)->accept($mentor, $record->id, 1);
                }
                $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->where('event_type', $event)->firstOrFail();
                config(['mail.default' => 'unsafe-test', 'mail.mailers.unsafe-test' => ['transport' => $transport, 'mailers' => ['smtp', 'log']]]);
                $rejected = false;
                try {
                    (new SendMentorshipRequestMail($attempt->id))->handle();
                } catch (\RuntimeException $exception) {
                    $rejected = true;
                    $this->assertSame('Mentorship request email submission failed.', $exception->getMessage());
                    $this->assertNull($exception->getPrevious());
                }
                $this->assertTrue($rejected, 'Non-delivery transport must be rejected before receiving the private mailable.');
                Mail::assertNothingSent();
                $this->assertSame('queued', $attempt->fresh()->status);
                $this->assertNull($attempt->fresh()->submitted_at);
            }
        }
    }

    public function test_committed_zero_enqueue_reservations_are_recovered_by_id_and_bounded_batch_once(): void
    {
        foreach (['id', 'batch'] as $mode) {
            $record = $this->createRequest();
            $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->sole();
            // Durable state at a process exit between domain commit and callback enqueue.
            $jobId = DB::table('jobs')->max('id');
            DB::table('jobs')->where('id', $jobId)->delete();
            $attempt->update(['enqueue_attempts' => 0]);
            $before = DB::table('jobs')->count();
            $options = $mode === 'id' ? ['--attempt' => $attempt->id] : ['--limit' => 1];
            $this->assertSame(0, Artisan::call('mentorship-requests:recover-mail-attempts', $options));
            $this->assertSame(1, $attempt->fresh()->enqueue_attempts);
            $this->assertSame($before + 1, DB::table('jobs')->count());
            Artisan::call('mentorship-requests:recover-mail-attempts', $options);
            app(MentorshipRequestMailDelivery::class)->enqueue($attempt->id, false);
            $this->assertSame($before + 1, DB::table('jobs')->count());
            $this->assertSame(1, MentorshipRequestMailAttempt::where('request_id', $record->id)->count());
        }
    }

    public function test_new_request_reserves_one_after_commit_encrypted_full_message_notification(): void
    {
        $record = $this->createRequest();
        $count = Schema::hasTable('mentorship_request_mail_attempts')
            ? DB::table('mentorship_request_mail_attempts')->where('request_id', $record->id)->count() : 0;
        $this->assertSame(1, $count, 'A persisted request must reserve its mentor notification atomically.');
        $attempt = MentorshipRequestMailAttempt::sole();
        $this->assertInstanceOf(ShouldBeEncrypted::class, new SendMentorshipRequestMail($attempt->id));
        $job = DB::table('jobs')->sole();
        $this->assertSame('account-mail', $job->queue);
        $this->assertStringNotContainsString($record->message, $job->payload);
        (new SendMentorshipRequestMail($attempt->id))->handle();
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('submitted', $attempt->fresh()->status);
        Mail::assertSent(MentorshipRequestMail::class, 1);
        $mail = Mail::sent(MentorshipRequestMail::class)->sole();
        $this->assertTrue(str_contains($mail->render(), e($record->message)));
        $this->assertTrue(str_contains($mail->render(), route('mentorship-requests.show', $record->id)));
    }

    public function test_recipient_changed_credentials_or_inactive_account_cancel_stale_new_request(): void
    {
        foreach (['email' => 'changed@example.test', 'credential_version' => 2, 'status' => 'inactive'] as $field => $value) {
            $record = $this->createRequest();
            $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->sole();
            User::findOrFail($record->mentor_user_id)->forceFill([$field => $value])->save();
            (new SendMentorshipRequestMail($attempt->id))->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status);
        }
        Mail::assertNothingSent();
    }

    public function test_dispatch_failure_keeps_request_and_bounded_enqueue_recovery_reuses_identity(): void
    {
        DB::statement("ALTER TABLE jobs ADD CONSTRAINT owned_request_enqueue_fault CHECK (queue <> 'account-mail')");
        try {
            $record = $this->createRequest();
        } finally {
            DB::statement('ALTER TABLE jobs DROP CONSTRAINT owned_request_enqueue_fault');
        }
        $attempt = MentorshipRequestMailAttempt::sole();
        $this->assertSame('failed', $attempt->status);
        $this->assertSame('enqueue', $attempt->failure_stage);
        $this->assertSame(1, $attempt->enqueue_attempts);
        $this->assertSame('pending', $record->fresh()->status->value);
        $this->travel(11)->seconds();
        $this->assertSame(0, Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]));
        $this->assertSame(1, MentorshipRequestMailAttempt::where('request_id', $record->id)->count());
        $this->assertSame(2, $attempt->fresh()->enqueue_attempts);
        $this->assertSame('queued', $attempt->fresh()->status);
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('submitted', $attempt->fresh()->status);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        Mail::assertSent(MentorshipRequestMail::class, 1);
    }

    public function test_enqueue_recovery_is_bounded_and_cancels_stale_recipient_without_replacement(): void
    {
        $record = $this->createRequest();
        $attempt = MentorshipRequestMailAttempt::sole();
        $attempt->update(['status' => 'failed', 'failure_stage' => 'enqueue', 'failed_at' => now(), 'next_enqueue_at' => now(), 'enqueue_attempts' => 3]);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        $this->assertSame('failed', $attempt->fresh()->status);
        $attempt->update(['enqueue_attempts' => 2]);
        User::findOrFail($record->mentor_user_id)->update(['email' => 'changed@example.test']);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame(1, MentorshipRequestMailAttempt::count());
        $this->assertSame(2, Artisan::call('mentorship-requests:recover-mail-attempts', ['--limit' => 101]));
    }

    public function test_submission_failure_is_sanitized_and_retry_does_not_claim_submitted(): void
    {
        $this->createRequest();
        $attempt = MentorshipRequestMailAttempt::sole();
        Mail::shouldReceive('mailer')->with('smtp')->once()->andThrow(new \RuntimeException('PRIVATE PROVIDER SECRET'));
        try {
            (new SendMentorshipRequestMail($attempt->id))->handle();
            $this->fail('Transport failure must be reported safely.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentorship request email submission failed.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertSame('queued', $attempt->fresh()->status);
        (new SendMentorshipRequestMail($attempt->id))->failed(null);
        $this->assertSame('submission', $attempt->fresh()->failure_stage);
        $this->assertNull($attempt->fresh()->submitted_at);
    }

    public function test_accepted_contacts_use_current_profiles_and_declined_mail_excludes_decline_note(): void
    {
        foreach (['accepted', 'declined'] as $outcome) {
            $record = $this->createRequest();
            $mentor = User::findOrFail($record->mentor_user_id);
            $this->signIn($mentor);
            $service = app(DecideMentorshipRequest::class);
            $outcome === 'accepted' ? $service->accept($mentor, $record->id, 1) : $service->decline($mentor, $record->id, 1, 'PLATFORM ONLY NOTE');
            $attempts = MentorshipRequestMailAttempt::where('request_id', $record->id)->where('event_type', $outcome)->get();
            $this->assertCount($outcome === 'accepted' ? 2 : 1, $attempts);
            $mentor->mentorProfile()->update(['contact_email' => 'current-profile@example.test']);
            foreach ($attempts as $attempt) {
                (new SendMentorshipRequestMail($attempt->id))->handle();
                $this->assertSame('submitted', $attempt->fresh()->status);
            }
        }
        foreach (Mail::sent(MentorshipRequestMail::class) as $mail) {
            $this->assertTrue(! str_contains($mail->render(), 'PLATFORM ONLY NOTE'));
            $this->assertTrue(! str_contains($mail->render(), 'Full original'));
        }
        $toRequester = Mail::sent(MentorshipRequestMail::class)->first(fn ($mail) => $mail->event === 'accepted' && $mail->contactCard['role'] === 'mentor');
        $this->assertSame('current-profile@example.test', $toRequester->contactCard['contact_email']);
    }

    public function test_accepted_inactive_counterpart_cancels_but_declined_outcome_still_reaches_active_requester(): void
    {
        foreach (['accepted', 'declined'] as $outcome) {
            $record = $this->createRequest();
            $mentor = User::findOrFail($record->mentor_user_id);
            $this->signIn($mentor);
            $service = app(DecideMentorshipRequest::class);
            $outcome === 'accepted' ? $service->accept($mentor, $record->id, 1) : $service->decline($mentor, $record->id, 1);
            $mentor->forceFill(['status' => 'inactive'])->save();
            $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->where('event_type', $outcome)->where('user_id', $record->requester_id)->sole();
            (new SendMentorshipRequestMail($attempt->id))->handle();
            $this->assertSame($outcome === 'accepted' ? 'cancelled' : 'submitted', $attempt->fresh()->status);
        }
    }

    public function test_real_database_worker_submits_all_event_families_to_owned_local_smtp(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->freezeTime();
        $sink = new Process(['node', base_path('scripts/smtp-capture.cjs')], base_path());
        $sink->setTimeout(10);
        $sink->start();
        $smtpOwned = [];
        $captureFiles = function () use ($sink) {
            preg_match_all('/^Captured ([0-9]+-[a-f0-9-]+\.eml)$/m', $sink->getOutput(), $matches);

            return array_map(fn ($name) => storage_path('app/private/mail-capture/'.$name), array_unique($matches[1]));
        };
        try {
            $this->assertTrue($sink->waitUntil(fn () => str_contains($sink->getOutput(), 'Local SMTP capture at 127.0.0.1:2525')) && $sink->isRunning());
            $sink->setTimeout(60);
            config(['mail.default' => 'capture', 'mail.from.address' => 'request-test-'.bin2hex(random_bytes(6)).'@example.test']);
            Mail::swap(new MailManager($this->app));
            $worker = function () {
                foreach (DB::table('jobs')->where('queue', 'account-mail')->get() as $job) {
                    $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
                    $this->assertSame(SendMentorshipRequestMail::class, $payload['data']['commandName']);
                    $this->assertTrue(! str_contains($payload['data']['command'], 'O:'));
                }
                foreach (MentorshipRequestMailAttempt::where('status', 'queued')->pluck('recipient') as $recipient) {
                    $this->assertTrue(str_ends_with($recipient, '.test'));
                }
                $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--stop-when-empty' => true, '--sleep' => 0, '--timeout' => 10]));
            };
            DB::statement("ALTER TABLE jobs ADD CONSTRAINT owned_smtp_enqueue_fault CHECK (queue <> 'account-mail') NOT VALID");
            try {
                $first = $this->createRequest('SMTP FULL ORIGINAL <script>学生</script>');
                $smtpOwned[] = $first->id;
            } finally {
                DB::statement('ALTER TABLE jobs DROP CONSTRAINT owned_smtp_enqueue_fault');
            }
            $originalAttempt = MentorshipRequestMailAttempt::where('request_id', $first->id)->sole();
            $this->assertSame('failed', $originalAttempt->status);
            $this->travel(11)->seconds();
            Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $originalAttempt->id]);
            $this->assertSame('queued', $originalAttempt->fresh()->status);
            $this->assertSame(2, $originalAttempt->fresh()->enqueue_attempts);
            $worker();
            $owner = User::findOrFail($first->requester_id);
            $this->signIn($owner);
            app(CancelMentorshipRequest::class)->execute($owner, $first->id, 1);
            foreach (['accepted', 'declined'] as $event) {
                $record = $this->createRequest('SMTP FULL ORIGINAL <script>学生</script>');
                $smtpOwned[] = $record->id;
                $mentor = User::findOrFail($record->mentor_user_id);
                $this->signIn($mentor);
                $event === 'accepted' ? app(DecideMentorshipRequest::class)->accept($mentor, $record->id, 1)
                    : app(DecideMentorshipRequest::class)->decline($mentor, $record->id, 1, 'SMTP PLATFORM ONLY NOTE');
                $mentor->mentorProfile()->update(['contact_email' => 'current-smtp-profile@example.test']);
                $worker();
            }
            $timed = $this->createRequest('SMTP FULL ORIGINAL <script>学生</script>');
            $smtpOwned[] = $timed->id;
            $this->travelTo($timed->reminder_due_at);
            app(ProcessDueMentorshipRequests::class)->execute();
            $worker();
            $this->travelTo($timed->expires_at);
            app(ProcessDueMentorshipRequests::class)->execute();
            $worker();
            foreach (['email', 'inactive'] as $change) {
                $staleRecord = $this->createRequest();
                $smtpOwned[] = $staleRecord->id;
                $mentor = User::findOrFail($staleRecord->mentor_user_id);
                $mentor->forceFill($change === 'email' ? ['email' => 'changed-smtp-'.$mentor->id.'@example.test'] : ['status' => 'inactive'])->save();
                $worker();
                $this->assertSame('cancelled', MentorshipRequestMailAttempt::where('request_id', $staleRecord->id)->sole()->status);
            }
            // Requeued submitted attempt is consumed without another SMTP submission.
            $submitted = MentorshipRequestMailAttempt::where('event_type', 'accepted')->firstOrFail();
            dispatch((new SendMentorshipRequestMail($submitted->id))->onConnection('database')->onQueue('account-mail'));
            $worker();
            $files = $captureFiles();
            $this->assertCount(7, $files);
            $messages = array_map(fn ($file) => quoted_printable_decode(file_get_contents($file)), $files);
            foreach (MentorshipRequestMailAttempt::where('status', 'submitted')->get() as $attempt) {
                $subject = match ($attempt->event_type) {
                    'new_request' => 'New TROPHY mentorship request', 'accepted' => 'Your TROPHY mentorship request was accepted',
                    'declined' => 'Your TROPHY mentorship request was declined', 'reminder' => 'Reminder: unanswered TROPHY mentorship request',
                    'expired' => 'Your TROPHY mentorship request expired',
                };
                $matching = array_filter($messages, fn ($mime) => str_contains($mime, 'To: '.$attempt->recipient)
                    && str_contains($mime, 'Subject: '.$subject)
                    && str_contains($mime, route('mentorship-requests.show', $attempt->request_id)));
                $this->assertCount(1, $matching, 'One exact authenticated link and recipient per submitted event.');
            }
            foreach (['New TROPHY mentorship request' => 2, 'Your TROPHY mentorship request was accepted' => 2,
                'Your TROPHY mentorship request was declined' => 1, 'Reminder: unanswered TROPHY mentorship request' => 1,
                'Your TROPHY mentorship request expired' => 1] as $subject => $count) {
                $typed = array_values(array_filter($messages, fn ($mime) => str_contains($mime, 'Subject: '.$subject)));
                $this->assertCount($count, $typed, 'Exact family submission count.');
                foreach ($typed as $mime) {
                    $this->assertTrue(str_contains($mime, 'View request'));
                    $this->assertTrue(! str_contains($mime, 'SMTP PLATFORM ONLY NOTE'));
                    $this->assertTrue(! str_contains($mime, '<script>'));
                    $this->assertTrue(! str_contains($mime, 'delivered to your inbox'));
                    $this->assertTrue(str_contains($mime, 'SMTP FULL ORIGINAL') === ($subject === 'New TROPHY mentorship request'));
                }
            }
            $accepted = array_filter($messages, fn ($mime) => str_contains($mime, 'Subject: Your TROPHY mentorship request was accepted'));
            $this->assertCount(1, array_filter($accepted, fn ($mime) => str_contains($mime, 'current-smtp-profile@example.test')));
            $this->assertCount(1, array_filter($accepted, fn ($mime) => str_contains($mime, 'requester-private@example.test')));
            $this->assertSame(7, MentorshipRequestMailAttempt::where('status', 'submitted')->count());
            $this->assertSame(0, DB::table('jobs')->count());
            $this->assertSame(0, DB::table('failed_jobs')->count());
        } finally {
            if ($sink->isRunning()) {
                $sink->stop(1);
            }
            foreach ($captureFiles() as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $attemptIds = MentorshipRequestMailAttempt::whereIn('request_id', $smtpOwned)->pluck('id')->all();
            foreach (DB::table('jobs')->where('queue', 'account-mail')->get() as $row) {
                $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
                if (($payload['data']['commandName'] ?? null) === SendMentorshipRequestMail::class) {
                    $job = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [SendMentorshipRequestMail::class]]);
                    if (in_array($job->attemptId, $attemptIds, true)) {
                        DB::table('jobs')->where('id', $row->id)->delete();
                    }
                }
            }
            MentorshipRequestMailAttempt::whereIn('id', $attemptIds)->delete();
            MentorshipRequest::whereIn('id', $smtpOwned)->delete();
        }
    }

    public function test_private_message_and_decline_note_database_failures_are_sanitized_without_bindings(): void
    {
        DB::statement("ALTER TABLE mentorship_requests ADD CONSTRAINT owned_private_message_fault CHECK (message <> 'PRIVATE SQL SENTINEL') NOT VALID");
        try {
            $this->createRequest('PRIVATE SQL SENTINEL');
            $this->fail('Expected a sanitized insert failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentorship request could not be saved.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
            $this->assertTrue(! str_contains((string) $exception, 'PRIVATE SQL SENTINEL'));
        } finally {
            DB::statement('ALTER TABLE mentorship_requests DROP CONSTRAINT owned_private_message_fault');
        }
        $record = $this->createRequest();
        $mentor = User::findOrFail($record->mentor_user_id);
        $this->signIn($mentor);
        DB::statement("ALTER TABLE mentorship_requests ADD CONSTRAINT owned_private_note_fault CHECK (decline_note IS DISTINCT FROM 'PRIVATE NOTE SENTINEL') NOT VALID");
        try {
            app(DecideMentorshipRequest::class)->decline($mentor, $record->id, 1, 'PRIVATE NOTE SENTINEL');
            $this->fail('Expected sanitized decision failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentorship request decision could not be saved.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
            $this->assertTrue(! str_contains((string) $exception, 'PRIVATE NOTE SENTINEL'));
        } finally {
            DB::statement('ALTER TABLE mentorship_requests DROP CONSTRAINT owned_private_note_fault');
        }
        $this->assertSame('pending', $record->fresh()->status->value);
    }
}
