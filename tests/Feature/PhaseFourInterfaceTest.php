<?php

namespace Tests\Feature;

use App\Services\MentorshipRequests\CreateMentorshipRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class PhaseFourInterfaceTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    public function test_stale_public_profile_session_never_renders_flashed_private_message_or_submission_dialog(): void
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->signIn($requester);
        $requester->forceFill(['credential_version' => 2])->save();
        $this->withSession([
            'credential_version' => 1, '_old_input' => ['message' => 'PRIVATE STALE SESSION MESSAGE'],
            'errors' => (new ViewErrorBag)->put('default', new MessageBag(['message' => 'Please review your message.'])),
        ])->get('/mentors/'.$mentor->id)->assertOk()->assertSee($mentor->full_name)
            ->assertDontSee('PRIVATE STALE SESSION MESSAGE')->assertDontSee('id="mentorship-request-dialog"', false)
            ->assertSee('Log in again');
    }

    public function test_incoming_page_context_survives_review_and_decision_with_a_direct_link_focus_fallback(): void
    {
        $mentor = $this->requestMentor();
        $records = [];
        for ($i = 0; $i < 21; $i++) {
            $requester = $this->requester();
            $this->signIn($requester);
            $records[] = app(CreateMentorshipRequest::class)->execute($requester, $mentor->id, $this->requestData($mentor), 1);
        }
        $this->signIn($mentor->user);
        $id = $records[0]->id;
        $url = route('mentorship-requests.incoming', ['request' => $id, 'page' => 2]);
        $this->get('/mentorship-requests/incoming?page=2')->assertOk()->assertSee('href="'.e($url).'"', false);
        $this->get($url)->assertOk()->assertSee('id="incoming-requests-heading"', false)
            ->assertSee('name="page" value="2"', false)->assertSee('incoming-requests-heading', false);
        $this->post('/mentorship-requests/'.$id.'/decline', ['page' => '2'])
            ->assertRedirect($url);
        $this->postJson('/mentorship-requests/'.$records[1]->id.'/accept', ['page' => 'https://evil.example'])
            ->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->assertSame('pending', $records[1]->fresh()->status->value);
    }

    public function test_privacy_and_completed_profile_copy_describe_the_available_request_and_email_workflows(): void
    {
        $this->get('/privacy')->assertOk()->assertDontSee('currently sends no transactional emails')->assertSee('transactional emails');
        $this->signIn($this->requester());
        $this->put('/account/profile', ['full_name' => 'Requester', 'contact_email' => 'profile@example.test',
            'location' => 'Belgrade', 'institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Learn'])
            ->assertRedirect(route('account.profile'))->assertSessionHas('status', 'Your profile is complete. You can now request mentorship.');
        $this->get('/account/profile')->assertOk()->assertSee('Find a mentor')->assertDontSee('when requests open');
    }
}
