<?php

namespace Tests\Feature;

use App\Jobs\SendMentorshipRequestMail;
use App\Mail\MentorshipRequestMail;
use App\Models\MentorshipRequestMailAttempt;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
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
        Mail::fake();
    }

    private function createRequest(string $message = 'Full original <script>message</script> 学生')
    {
        $mentor = $this->requestMentor();
        $user = $this->requester();
        $this->signIn($user);

        return app(CreateMentorshipRequest::class)->execute($user, $mentor->id, $this->requestData($mentor, $message), 1);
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
            \App\Models\User::findOrFail($record->mentor_user_id)->forceFill([$field => $value])->save();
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
        \App\Models\User::findOrFail($record->mentor_user_id)->update(['email' => 'changed@example.test']);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame(1, MentorshipRequestMailAttempt::count());
        $this->assertSame(2, Artisan::call('mentorship-requests:recover-mail-attempts', ['--limit' => 101]));
    }

    public function test_submission_failure_is_sanitized_and_retry_does_not_claim_submitted(): void
    {
        $this->createRequest();
        $attempt = MentorshipRequestMailAttempt::sole();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('PRIVATE PROVIDER SECRET'));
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
            $mentor = \App\Models\User::findOrFail($record->mentor_user_id);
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
            $mentor = \App\Models\User::findOrFail($record->mentor_user_id);
            $this->signIn($mentor);
            $service = app(DecideMentorshipRequest::class);
            $outcome === 'accepted' ? $service->accept($mentor, $record->id, 1) : $service->decline($mentor, $record->id, 1);
            $mentor->update(['status' => 'inactive']);
            $attempt = MentorshipRequestMailAttempt::where('request_id', $record->id)->where('event_type', $outcome)->where('user_id', $record->requester_id)->sole();
            (new SendMentorshipRequestMail($attempt->id))->handle();
            $this->assertSame($outcome === 'accepted' ? 'cancelled' : 'submitted', $attempt->fresh()->status);
        }
    }
}
