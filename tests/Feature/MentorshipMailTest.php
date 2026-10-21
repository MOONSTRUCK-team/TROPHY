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
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('secret transport details'));
        $record = $this->createRequest();
        $attempt = MentorshipRequestMailAttempt::sole();
        $this->assertSame('failed', $attempt->status);
        $this->assertSame('enqueue', $attempt->failure_stage);
        $this->assertSame(1, $attempt->enqueue_attempts);
        $this->assertSame('pending', $record->fresh()->status->value);
        Bus::swap(new \Illuminate\Bus\Dispatcher($this->app));
        app('bus')->map([]);
        $this->travel(11)->seconds();
        // Restore the real dispatcher including the queue resolver after the transient dispatch failure.
        $this->app->forgetInstance(\Illuminate\Contracts\Bus\Dispatcher::class);
        $this->app->forgetInstance(\Illuminate\Contracts\Bus\QueueingDispatcher::class);
        Bus::clearResolvedInstance('bus');
        $this->assertSame(0, Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]));
        $this->assertSame(1, MentorshipRequestMailAttempt::where('request_id', $record->id)->count());
        $this->assertSame(2, $attempt->fresh()->enqueue_attempts);
        $this->assertSame('queued', $attempt->fresh()->status);
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('submitted', $attempt->fresh()->status);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        Mail::assertSent(MentorshipRequestMail::class, 1);
    }
}
