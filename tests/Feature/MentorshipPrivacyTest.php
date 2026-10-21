<?php

namespace Tests\Feature;

use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorshipPrivacyTest extends TestCase
{
    use RefreshDatabase, MentorshipFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    private function pending(): array
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->signIn($requester);
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor, '<script>PRIVATE MESSAGE 学生</script>'))->assertOk();

        return [$requester, $mentor, MentorshipRequest::latest('id')->firstOrFail()];
    }

    public function test_incoming_modal_navigation_is_reachable_from_mentor_account(): void
    {
        [, $mentor] = $this->pending();
        $this->signIn($mentor->user);
        $this->get('/account/mentor-profile')->assertOk()->assertSee('Incoming requests');
        $this->get('/mentorship-requests/incoming')->assertOk()->assertSee('Review request');
    }

    public function test_incoming_modal_has_message_support_and_noncontact_requester_projection(): void
    {
        [$requester, $mentor, $record] = $this->pending();
        $this->signIn($mentor->user);
        $response = $this->get('/mentorship-requests/incoming?request='.$record->id)->assertOk()
            ->assertSee('PRIVATE MESSAGE 学生')->assertDontSee('<script>PRIVATE MESSAGE 学生</script>', false)
            ->assertSee('Accept request')->assertSee('Decline request')->assertSee('showModal()', false);
        foreach (['requester-private@example.test', '+381 2222', $requester->email, 'contact_email', 'contact_phone'] as $private) {
            $response->assertDontSee($private);
            $this->assertStringNotContainsString($private, json_encode($response->viewData('selected')));
        }
    }

    public function test_accept_then_cancel_or_competing_decline_preserves_one_terminal_outcome(): void
    {
        [$requester, $mentor, $record] = $this->pending();
        $this->signIn($mentor->user);
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertRedirect();
        $this->assertSame('accepted', $record->fresh()->status->value);
        $this->assertSame($mentor->user_id, $record->fresh()->responded_by);
        $at = $record->fresh()->responded_at;
        $this->post('/mentorship-requests/'.$record->id.'/decline', ['decline_note' => 'Too late'])->assertRedirect();
        $this->signIn($requester);
        $this->post('/mentorship-requests/'.$record->id.'/cancel')->assertRedirect();
        $this->assertSame('accepted', $record->fresh()->status->value);
        $this->assertNull($record->fresh()->decline_note);
        $this->assertTrue($record->fresh()->responded_at->equalTo($at));
    }

    public function test_decline_note_is_optional_and_an_explanation_is_escaped_on_private_details(): void
    {
        foreach ([null, '<script>Optional explanation</script>'] as $note) {
            [$requester, $mentor, $record] = $this->pending();
            $this->signIn($mentor->user);
            $this->post('/mentorship-requests/'.$record->id.'/decline', ['decline_note' => $note])->assertRedirect();
            $this->assertSame('declined', $record->fresh()->status->value);
            $this->assertSame($note, $record->fresh()->decline_note);
            $this->signIn($requester);
            $response = $this->get('/mentorship-requests/'.$record->id)->assertOk();
            if ($note) {
                $response->assertSee($note)->assertDontSee($note, false);
            }
        }
    }

    public function test_incoming_owner_and_exact_expiry_are_rechecked_for_every_decision(): void
    {
        [$requester, $mentor, $record] = $this->pending();
        $other = $this->requestMentor();
        $this->signIn($other->user);
        $this->get('/mentorship-requests/incoming?request='.$record->id)->assertNotFound();
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertNotFound();
        $this->signIn($mentor->user);
        $this->travelTo($record->expires_at);
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertRedirect();
        $this->assertSame('expired', $record->fresh()->status->value);
        $this->assertNull($record->fresh()->responded_at);
    }

    public function test_message_is_available_to_active_administrator_without_participant_contact_entitlement(): void
    {
        [, , $record] = $this->pending();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertSee('PRIVATE MESSAGE 学生')
            ->assertDontSee('requester-private@example.test')->assertDontSee('mentor-private@example.test')
            ->assertDontSee('Cancel request')->assertDontSee('Accept request');
    }

    public function test_message_projection_denies_nonparticipants_before_loading_private_profile_or_message(): void
    {
        [, , $record] = $this->pending();
        $this->signIn($this->requester());
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $this->get('/mentorship-requests/'.$record->id)->assertNotFound()->assertDontSee('PRIVATE MESSAGE 学生');
        $sensitive = array_filter($queries, fn ($sql) => str_contains($sql, 'student_profiles') || str_contains($sql, 'startup_profiles') || preg_match('/select \* from "mentorship_requests"/i', $sql));
        $this->assertSame([], array_values($sensitive), 'Deny the audience before hydrating private profiles/message.');
    }

    public function test_message_projection_rechecks_participant_and_admin_activity_credentials_and_private_headers(): void
    {
        [$requester, $mentor, $record] = $this->pending();
        foreach ([$requester, $mentor->user, User::factory()->create(['role' => 'administrator'])] as $viewer) {
            $this->signIn($viewer);
            $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
            $viewer->forceFill(['status' => 'inactive'])->save();
            $this->get('/mentorship-requests/'.$record->id)->assertForbidden();
            $viewer->forceFill(['status' => 'active', 'credential_version' => 2])->save();
            $this->withSession(['credential_version' => 1])->get('/mentorship-requests/'.$record->id)->assertRedirect(route('login'));
        }
    }
}
