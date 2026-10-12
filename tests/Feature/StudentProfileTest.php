<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Profiles\ProfileCompleteness;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function student(): User
    {
        $u = User::factory()->create(['email_verified_at' => now()]);
        $u->studentProfile()->create(['contact_email' => $u->email]);

        return $u;
    }

    public function test_drafts_complete_and_become_incomplete_with_biography_optional(): void
    {
        $u = $this->student();
        $this->actingAs($u)->withSession(['credential_version' => 1]);
        $this->put('/account/profile', ['contact_email' => $u->email])->assertRedirect();
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        $data = ['contact_email' => $u->email, 'full_name' => 'Željko 学生', 'institution' => 'University', 'field_of_interest' => 'AI', 'location' => 'Belgrade', 'goals' => 'Build a prototype'];
        $this->put('/account/profile', $data)->assertRedirect();
        $this->assertTrue(app(RequestEligibility::class)->allows($u));
        $this->get('/account/profile')->assertSee('Your profile is complete.')->assertSee('Željko 学生');
        $this->put('/account/profile', array_replace($data, ['goals' => '   ', 'completed_at' => now()]))->assertRedirect();
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        $this->get('/account/profile')->assertSee('Your profile is incomplete.');
    }

    public function test_invalid_supplied_fields_fail_and_other_profile_cannot_be_changed(): void
    {
        $u = $this->student();
        $other = $this->student();
        $this->actingAs($u)->withSession(['credential_version' => 1]);
        $this->put('/account/profile', ['contact_email' => 'broken', 'contact_phone' => str_repeat('x', 51)])->assertSessionHasErrors(['contact_email', 'contact_phone']);
        $this->put('/account/profile', ['contact_email' => 'private@example.test', 'full_name' => 'My name', 'user_id' => $other->id])->assertRedirect();
        $this->assertSame($other->email, $other->studentProfile->contact_email);
        $this->get('/')->assertDontSee('private@example.test');
        $this->get('/account/profile')->assertHeaderContains('Cache-Control', 'no-store');
    }

    public function test_each_required_field_blocks_completion_and_timestamp_cannot_override(): void
    {
        $u = $this->student();
        $data = ['contact_email' => $u->email, 'full_name' => 'Name', 'institution' => 'School', 'field_of_interest' => 'Science', 'location' => 'City', 'goals' => 'Learn'];
        $p = $u->studentProfile;
        foreach (array_keys($data) as $field) {
            $p->forceFill(array_replace($data, [$field => null, 'completed_at' => now()]));
            $this->assertFalse(app(ProfileCompleteness::class)->isComplete($p), $field);
        }
    }
}
