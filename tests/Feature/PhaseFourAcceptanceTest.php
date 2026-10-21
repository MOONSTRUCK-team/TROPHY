<?php

namespace Tests\Feature;

use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class PhaseFourAcceptanceTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase;

    public function test_composed_discovery_request_decision_contacts_and_privacy_journey(): void
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->get('/mentors')->assertOk()->assertSee($mentor->full_name)->assertDontSee($mentor->contact_email);
        $this->signIn($requester);
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, 'COMPOSED PRIVATE MESSAGE'))->assertOk()->assertSee('Request sent');
        $record = MentorshipRequest::sole();
        $this->signIn($mentor->user);
        $this->get('/mentorship-requests/incoming?request='.$record->id)->assertOk()->assertSee('COMPOSED PRIVATE MESSAGE')->assertDontSee('requester-private@example.test');
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertRedirect();
        $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertSee('requester-private@example.test');
        $this->signIn($requester);
        $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertSee('mentor-private@example.test');
        $this->signIn(User::factory()->create());
        $this->get('/mentorship-requests/'.$record->id)->assertNotFound()->assertDontSee('COMPOSED PRIVATE MESSAGE');
    }
}
