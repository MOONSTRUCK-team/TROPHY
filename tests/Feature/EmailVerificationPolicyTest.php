<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Accounts\EmailVerificationPolicy;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_unverified_requester_can_edit_but_cannot_request(): void
    {
        $this->withoutVite();
        $user = User::factory()->unverified()->create();
        $user->studentProfile()->create(['full_name' => 'Name', 'contact_email' => 'private@example.test', 'institution' => 'School', 'field_of_interest' => 'Science', 'location' => 'City', 'goals' => 'Learn']);
        $this->actingAs($user)->withSession(['credential_version' => 1])->get('/account/profile')->assertOk()->assertSee('Your profile is complete')->assertSee('Confirm your email');
        $this->put('/account/profile', ['full_name' => 'Updated', 'contact_email' => 'private@example.test', 'institution' => 'School', 'field_of_interest' => 'Science', 'location' => 'City', 'goals' => 'Learn'])->assertRedirect();
        $this->assertFalse(app(RequestEligibility::class)->allows($user));
        $user->markEmailAsVerified();
        $this->assertTrue(app(RequestEligibility::class)->allows($user));
    }

    public function test_active_verified_role_policies(): void
    {
        $policy = app(EmailVerificationPolicy::class);
        foreach (['student', 'startup', 'mentor', 'administrator'] as $role) {
            $user = User::factory()->unverified()->create(['role' => $role]);
            $this->assertFalse($policy->allowsRequests($user));
            $this->assertFalse($policy->allowsMentorSubmission($user));
            $user->markEmailAsVerified();
            $this->assertSame(in_array($role, ['student', 'startup']), $policy->allowsRequests($user));
            $this->assertSame($role === 'mentor', $policy->allowsMentorSubmission($user));
            $user->status = 'inactive';
            $this->assertFalse($policy->allowsRequests($user));
            $this->assertFalse($policy->allowsMentorSubmission($user));
        }
    }
}
