<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequesterEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_status_and_current_fields_control_eligibility(): void
    {
        $this->withoutVite();
        $u = User::factory()->create(['email_verified_at' => now()]);
        $u->studentProfile()->create(['full_name' => 'Name', 'contact_email' => 'private@example.test', 'institution' => 'School', 'field_of_interest' => 'Science', 'location' => 'City', 'goals' => 'Learn']);
        $this->assertTrue(app(RequestEligibility::class)->allows($u));
        $other = User::factory()->create(['role' => 'mentor']);
        $this->actingAs($other)->withSession(['credential_version' => 1])->get('/account/profile')->assertForbidden();
        $this->put('/account/profile', ['user_id' => $u->id, 'contact_email' => 'evil@example.test'])->assertForbidden();
        $this->assertSame('private@example.test', $u->studentProfile()->first()->contact_email);
        $u->status = 'inactive';
        $u->save();
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        $this->get('/')->assertDontSee('private@example.test');
    }
}
