<?php

namespace Tests\Feature;

use App\Jobs\SendMentorshipRequestMail;
use App\Mail\MentorshipRequestMail;
use App\Models\MentorshipRequest;
use App\Models\MentorshipRequestMailAttempt;
use App\Models\User;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use App\Services\MentorshipRequests\ProcessDueMentorshipRequests;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorshipTimingTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->freezeTime();
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    private function request(): MentorshipRequest
    {
        $mentor = $this->requestMentor();
        $user = $this->requester();
        $this->signIn($user);

        return app(CreateMentorshipRequest::class)->execute($user, $mentor->id, $this->requestData($mentor, 'PRIVATE ORIGINAL TIMING MESSAGE'), 1);
    }

    public function test_day_7_boundary_reserves_exactly_one_reminder_then_day_14_expires(): void
    {
        $request = $this->request();
        $this->travelTo($request->reminder_due_at->subMicrosecond());
        if (class_exists(ProcessDueMentorshipRequests::class)) {
            app(ProcessDueMentorshipRequests::class)->execute();
        }
        $this->assertSame(0, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count());
        $this->travelTo($request->reminder_due_at);
        if (class_exists(ProcessDueMentorshipRequests::class)) {
            app(ProcessDueMentorshipRequests::class)->execute();
        }
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count(), 'Exactly day seven must reserve the one short reminder.');
        app(ProcessDueMentorshipRequests::class)->execute();
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count());
        $this->travelTo($request->expires_at);
        app(ProcessDueMentorshipRequests::class)->execute();
        app(ProcessDueMentorshipRequests::class)->execute();
        $this->assertSame('expired', $request->fresh()->status->value);
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'expired')->count());
    }

    public function test_day_15_catch_up_expires_without_late_reminder_and_terminal_requests_are_unchanged(): void
    {
        $request = $this->request();
        $this->travelTo($request->expires_at->addDay());
        $this->assertSame(0, Artisan::call('trophy:process-mentorship-requests', ['--limit' => 10]));
        $this->assertSame('expired', $request->fresh()->status->value);
        $this->assertSame(0, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count());
        $expiredAt = $request->fresh()->expired_at;
        app(ProcessDueMentorshipRequests::class)->execute();
        $this->assertTrue($request->fresh()->expired_at->equalTo($expiredAt));
    }

    public function test_exact_day_14_http_decision_materializes_expiry_event_without_rollback(): void
    {
        $request = $this->request();
        $this->travelTo($request->expires_at);
        $mentor = User::findOrFail($request->mentor_user_id);
        $this->signIn($mentor);
        app(DecideMentorshipRequest::class)->accept($mentor, $request->id, 1);
        $this->assertSame('expired', $request->fresh()->status->value);
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'expired')->count());
        $this->assertSame(0, MentorshipRequestMailAttempt::where('event_type', 'accepted')->count());
    }

    public function test_reminder_mail_has_exact_expiry_not_message_and_late_stale_retry_cancels(): void
    {
        $request = $this->request();
        $this->travelTo($request->reminder_due_at);
        app(ProcessDueMentorshipRequests::class)->execute();
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'reminder')->sole();
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $mail = Mail::sent(MentorshipRequestMail::class)->sole();
        $html = $mail->render();
        $this->assertTrue(str_contains($html, $request->expires_at->format('Y-m-d H:i:s').' UTC'));
        $this->assertTrue(! str_contains($html, 'PRIVATE ORIGINAL TIMING MESSAGE'));
        $late = $this->request();
        $this->travelTo($late->reminder_due_at);
        app(ProcessDueMentorshipRequests::class)->execute();
        $stale = MentorshipRequestMailAttempt::where('request_id', $late->id)->where('event_type', 'reminder')->sole();
        $this->travelTo($late->expires_at);
        (new SendMentorshipRequestMail($stale->id))->handle();
        $this->assertSame('cancelled', $stale->fresh()->status);
    }

    public function test_expiry_mail_view_request_detail_link_and_discovery_path(): void
    {
        $request = $this->request();
        $this->travelTo($request->expires_at);
        app(ProcessDueMentorshipRequests::class)->execute();
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'expired')->sole();
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $mail = Mail::sent(MentorshipRequestMail::class)->sole();
        $this->assertTrue(str_contains($mail->render(), route('mentorship-requests.show', $request->id)));
        $this->assertTrue(! str_contains($mail->render(), 'PRIVATE ORIGINAL TIMING MESSAGE'));
        $this->withoutVite()->get(route('mentorship-requests.show', $request->id))->assertOk()->assertSee('Expired')->assertSee(route('mentors.index'));
    }

    public function test_reminder_enqueue_recovery_cancels_after_expiry_using_original_event(): void
    {
        $request = $this->request();
        $this->travelTo($request->reminder_due_at);
        DB::statement("ALTER TABLE jobs ADD CONSTRAINT owned_timing_enqueue_fault CHECK (queue <> 'account-mail') NOT VALID");
        try {
            app(ProcessDueMentorshipRequests::class)->execute();
        } finally {
            DB::statement('ALTER TABLE jobs DROP CONSTRAINT owned_timing_enqueue_fault');
        }
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'reminder')->sole();
        $this->assertSame('enqueue', $attempt->failure_stage);
        $this->travelTo($request->expires_at);
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count());
    }

    public function test_expiry_mail_enqueue_recovery_reuses_identity_and_recipient_change_cancels(): void
    {
        $request = $this->request();
        $this->travelTo($request->expires_at);
        DB::statement("ALTER TABLE jobs ADD CONSTRAINT owned_expiry_enqueue_fault CHECK (queue <> 'account-mail') NOT VALID");
        try {
            app(ProcessDueMentorshipRequests::class)->execute();
        } finally {
            DB::statement('ALTER TABLE jobs DROP CONSTRAINT owned_expiry_enqueue_fault');
        }
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'expired')->sole();
        $this->assertSame('failed', $attempt->status);
        $this->travel(11)->seconds();
        Artisan::call('mentorship-requests:recover-mail-attempts', ['--attempt' => $attempt->id]);
        $this->assertSame('queued', $attempt->fresh()->status);
        $this->assertSame(2, $attempt->fresh()->enqueue_attempts);
        User::findOrFail($request->requester_id)->forceFill(['email' => 'changed-timing@example.test'])->save();
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'expired')->count());
    }

    public function test_terminal_acceptance_cancels_queued_reminder_and_sweep_never_expires_accepted(): void
    {
        $request = $this->request();
        $this->travelTo($request->reminder_due_at);
        app(ProcessDueMentorshipRequests::class)->execute();
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'reminder')->sole();
        $mentor = User::findOrFail($request->mentor_user_id);
        $this->signIn($mentor);
        app(DecideMentorshipRequest::class)->accept($mentor, $request->id, 1);
        (new SendMentorshipRequestMail($attempt->id))->handle();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        $this->travelTo($request->expires_at->addDay());
        app(ProcessDueMentorshipRequests::class)->execute();
        $this->assertSame('accepted', $request->fresh()->status->value);
        $this->assertSame(0, MentorshipRequestMailAttempt::where('event_type', 'expired')->count());
    }
}
