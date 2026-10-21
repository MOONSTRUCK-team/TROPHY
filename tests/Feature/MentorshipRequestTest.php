<?php

namespace Tests\Feature;

use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorshipRequestTest extends TestCase
{
    use RefreshDatabase, MentorshipFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    public function test_eligible_requester_opens_submission_modal_on_the_mentor_profile(): void
    {
        $mentor = $this->requestMentor();
        $this->signIn($this->requester());
        $this->get('/mentors/'.$mentor->id)->assertOk()->assertSee('id="mentorship-request-dialog"', false)
            ->assertSee('Send request')->assertSee('showModal()', false);
    }

    public function test_submit_preserves_unicode_message_and_confirms_in_modal_with_utc_deadlines(): void
    {
        $this->freezeTime();
        $mentor = $this->requestMentor();
        $user = $this->requester();
        $this->signIn($user);
        $message = 'Želim pomoć 学生 <script>text only</script>';
        $response = $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, $message));
        $response->assertOk()->assertSee('Request sent')->assertSee('My requests')->assertHeaderContains('Cache-Control', 'no-store');
        $record = MentorshipRequest::sole();
        $this->assertSame($message, $record->message);
        $this->assertSame('pending', $record->status->value);
        $this->assertSame($user->id, $record->requester_id);
        $this->assertTrue($record->reminder_due_at->equalTo(now()->addDays(7)));
        $this->assertTrue($record->expires_at->equalTo(now()->addDays(14)));
        $this->assertSame($record->id, $response->viewData('submittedRequestId'));
    }

    public function test_duplicate_pending_pair_is_blocked_regardless_of_support_type(): void
    {
        $mentor = $this->requestMentor();
        $this->signIn($this->requester());
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertOk();
        $id = DB::table('support_types')->insertGetId(['name' => 'Another offered support', 'active' => true]);
        $mentor->supportTypes()->attach($id);
        $this->postJson('/mentors/'.$mentor->id.'/requests', ['support_type_id' => $id, 'message' => 'Another request'])
            ->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->assertDatabaseCount('mentorship_requests', 1);
    }

    public function test_submit_requires_verified_complete_requester_and_current_credentials(): void
    {
        $mentor = $this->requestMentor();
        $user = $this->requester();
        $this->signIn($user);
        $user->forceFill(['email_verified_at' => null])->save();
        $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertUnprocessable();
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->studentProfile()->update(['goals' => null]);
        $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertUnprocessable();
        $this->assertDatabaseCount('mentorship_requests', 0);
        $this->signIn($mentor->user);
        $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertForbidden();
    }

    public function test_submit_rechecks_publication_availability_support_and_nonblank_message(): void
    {
        $this->signIn($this->requester());
        foreach ([['hidden_at' => now()], ['consent_withdrawn_at' => now()], ['availability' => 'not_accepting_requests']] as $change) {
            $mentor = $this->requestMentor($change);
            $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertUnprocessable();
        }
        $mentor = $this->requestMentor();
        $other = $this->requestMentor();
        $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($other))->assertUnprocessable()->assertJsonValidationErrors('support_type_id');
        foreach (['', '   ', str_repeat('a', 2001)] as $message) {
            $this->postJson('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, $message))->assertUnprocessable()->assertJsonValidationErrors('message');
        }
        $this->assertDatabaseCount('mentorship_requests', 0);
    }

    public function test_requester_history_navigation_and_empty_state_are_reachable_from_account(): void
    {
        $this->signIn($this->requester());
        $this->get('/account/profile')->assertOk()->assertSee('My requests');
        $this->get('/mentorship-requests')->assertOk()->assertSee('No requests yet.');
    }

    public function test_history_details_escape_original_message_and_foreign_owner_is_denied(): void
    {
        $mentor = $this->requestMentor();
        $owner = $this->requester();
        $this->signIn($owner);
        $message = '<script>private original 学生</script>';
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, $message))->assertOk();
        $record = MentorshipRequest::sole();
        $this->get('/mentorship-requests')->assertOk()->assertSee('Pending')->assertDontSee('mentor-private@example.test');
        $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertSee($message)->assertDontSee($message, false)
            ->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->signIn($this->requester());
        $this->get('/mentorship-requests/'.$record->id)->assertNotFound();
        $this->post('/mentorship-requests/'.$record->id.'/cancel')->assertNotFound();
    }

    public function test_cancel_is_owner_only_idempotent_and_allows_later_request_with_terminal_history_retained(): void
    {
        $mentor = $this->requestMentor();
        $this->signIn($this->requester());
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertOk();
        $record = MentorshipRequest::sole();
        $this->post('/mentorship-requests/'.$record->id.'/cancel')->assertRedirect();
        $record->refresh();
        $this->assertSame('cancelled', $record->status->value);
        $cancelled = $record->cancelled_at;
        $this->post('/mentorship-requests/'.$record->id.'/cancel')->assertRedirect();
        $this->assertTrue($record->fresh()->cancelled_at->equalTo($cancelled));
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, 'New request after cancellation'))->assertOk();
        $this->assertDatabaseCount('mentorship_requests', 2);
    }

    public function test_exact_expiry_wins_over_cancel_and_overdue_pending_pair_is_reconciled_before_replacement(): void
    {
        $this->freezeTime();
        $mentor = $this->requestMentor();
        $this->signIn($this->requester());
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertOk();
        $record = MentorshipRequest::sole();
        $this->travelTo($record->expires_at);
        $this->post('/mentorship-requests/'.$record->id.'/cancel')->assertRedirect();
        $this->assertSame('expired', $record->fresh()->status->value);
        $this->assertNull($record->fresh()->cancelled_at);
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, 'Replacement'))->assertOk();
        $next = MentorshipRequest::where('status', 'pending')->sole();
        $this->travelTo($next->expires_at);
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, 'Reconcile overdue'))->assertOk();
        $this->assertSame('expired', $next->fresh()->status->value);
        $this->assertSame(1, MentorshipRequest::where('status', 'pending')->count());
    }
}
