<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorAvailability;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\SaveMentorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
    }

    private function mentor(array $overrides = []): User
    {
        return app(RegisterAccount::class)->execute(array_replace([
            'role' => 'mentor', 'email' => fake()->unique()->safeEmail(),
            'password' => 'a-long-password-123',
        ], $overrides));
    }

    public function test_draft_page_has_grouped_private_save_action(): void
    {
        $user = $this->mentor();
        $response = $this->actingAs($user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'));

        $response->assertOk()->assertSee('Save profile')
            ->assertSee('Professional details')->assertSee('Expertise and support')
            ->assertSee('Private contact details')->assertSee('Public-display consent')
            ->assertSee('Your profile is incomplete')->assertSee('Confirm your email')
            ->assertDontSee('Submit for approval');
        $this->assertSame(1, substr_count($response->getContent(), '>Save profile</button>'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_registration_creates_one_normalized_private_mentor_draft(): void
    {
        $this->post('/register', [
            'role' => 'mentor', 'email' => ' Mentor@Example.test ',
            'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123',
            'privacy' => '1',
        ])->assertRedirect(route('account.mentor'));
        $user = User::firstOrFail();
        $profile = $user->mentorProfile;
        $this->assertNotNull($profile);
        $this->assertSame('mentor@example.test', $profile->contact_email);
        $this->assertSame('self_registration', $profile->joining_path);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame(MentorAvailability::Available, $profile->availability);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->completed_at);

        auth()->logout();
        $this->post('/register', ['role' => 'student', 'email' => 'MENTOR@example.test',
            'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123',
            'privacy' => '1'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertSame('mentor', $user->fresh()->role->value);
    }

    public function test_registration_rolls_back_if_mentor_draft_creation_fails(): void
    {
        Event::listen('eloquent.creating: '.MentorProfile::class, fn () => throw new \RuntimeException('Profile creation failed'));
        try {
            $this->mentor();
            $this->fail('Expected profile creation failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Profile creation failed', $e->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_partial_draft_save_preserves_unicode_and_lists_all_missing_fields(): void
    {
        $user = $this->mentor(['email' => 'login@example.test']);
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), ['full_name' => '  Željka 李  ',
                'organization' => '科学', 'biography' => 'Mentoring — iskustvo',
                'contact_email' => 'private@example.test'])->assertRedirect(route('account.mentor'));
        $profile = $user->mentorProfile()->firstOrFail();
        $this->assertSame('Željka 李', $profile->full_name);
        $this->assertSame('Željka 李', $user->fresh()->name);
        $this->assertSame('login@example.test', $user->fresh()->email);
        $this->assertSame('科学', $profile->organization);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->completed_at);
        $this->assertSame(2, $profile->content_version);
        $this->get(route('account.mentor'))->assertOk()->assertSee('Your progress is saved')
            ->assertSee('href="#job_title"', false)->assertSee('href="#expertise_areas"', false)
            ->assertSee('href="#industry_domains"', false)->assertSee('href="#support_types"', false)
            ->assertDontSee('href="#contact_phone"', false);
    }

    public function test_empty_draft_save_reports_missing_fields_without_losing_defaults(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), [])->assertRedirect(route('account.mentor'));
        $this->get(route('account.mentor'))->assertOk()
            ->assertSee('href="#full_name"', false)->assertSee('href="#organization"', false)
            ->assertSee('href="#job_title"', false)->assertSee('href="#biography"', false)
            ->assertSee('href="#expertise_areas"', false)->assertSee('href="#industry_domains"', false)
            ->assertSee('href="#support_types"', false);
        $this->assertSame(MentorAvailability::Available, $user->mentorProfile->availability);
    }

    public function test_draft_supplied_values_are_validated_and_optional_phone_can_clear(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), ['contact_email' => '', 'biography' => str_repeat('界', 3001),
                'contact_phone' => str_repeat('1', 51), 'full_name' => str_repeat('界', 256)])
            ->assertSessionHasErrors(['contact_email', 'biography', 'contact_phone', 'full_name']);
        $this->assertNull($user->mentorProfile->full_name);
        $this->put(route('account.mentor.save'), ['contact_phone' => '+381 11 123456'])
            ->assertRedirect();
        $this->put(route('account.mentor.save'), ['contact_phone' => ' '])->assertRedirect();
        $this->assertNull($user->mentorProfile()->firstOrFail()->contact_phone);
        $this->assertNotNull($user->mentorProfile()->firstOrFail()->contact_email);
    }

    public function test_availability_accepts_only_three_choices_without_review_or_consent_changes(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1]);
        foreach (MentorAvailability::cases() as $availability) {
            $this->put(route('account.mentor.save'), ['availability' => $availability->value])->assertRedirect();
            $profile = $user->mentorProfile()->firstOrFail();
            $this->assertSame($availability, $profile->availability);
            $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
            $this->assertNull($profile->public_consent_at);
        }
        $this->put(route('account.mentor.save'), ['availability' => 'published'])->assertSessionHasErrors('availability');
    }

    public function test_ownership_denies_guests_and_other_roles(): void
    {
        $this->get(route('account.mentor'))->assertRedirect('/login');
        foreach (['student', 'startup', 'administrator'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->withSession(['credential_version' => 1])->get(route('account.mentor'))->assertForbidden();
            $this->put(route('account.mentor.save'), ['full_name' => 'Forged'])->assertForbidden();
        }
    }

    public function test_ownership_ignores_another_mentor_id_and_protected_lifecycle_fields(): void
    {
        $owner = $this->mentor();
        $other = $this->mentor();
        $other->mentorProfile->full_name = 'Private other mentor';
        $other->mentorProfile->save();
        $forged = ['id' => $other->mentorProfile->id, 'user_id' => $other->id,
            'full_name' => 'Own name', 'approval_status' => 'approved', 'joining_path' => 'invitation',
            'content_version' => 999, 'completed_at' => now()->toDateTimeString(),
            'public_consent_at' => now()->toDateTimeString(), 'hidden_at' => now()->toDateTimeString()];
        $this->actingAs($owner)->withSession(['credential_version' => 1])
            ->get(route('account.mentor', ['user_id' => $other->id]))->assertOk()->assertDontSee('Private other mentor');
        $this->put(route('account.mentor.save'), $forged)->assertRedirect();
        $profile = $owner->mentorProfile()->firstOrFail();
        $this->assertSame($owner->id, $profile->user_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame('self_registration', $profile->joining_path);
        $this->assertSame(2, $profile->content_version);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->hidden_at);
        $this->assertSame('Private other mentor', $other->mentorProfile()->firstOrFail()->full_name);
        $profile->fill($forged);
        $this->assertSame($owner->id, $profile->user_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->public_consent_at);
    }

    public function test_ownership_service_reloads_role_activity_and_current_credentials(): void
    {
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['role' => 'student'], ['credential_version' => 2]] as $change) {
            $user = $this->mentor();
            User::whereKey($user->id)->update($change);
            try {
                app(SaveMentorProfile::class)->execute($user, ['full_name' => 'Forbidden'], 1);
                $this->fail('Expected a fresh authorization denial');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertNull($user->mentorProfile()->firstOrFail()->full_name);
        }
    }

    public function test_draft_service_validates_even_without_a_form_request(): void
    {
        $user = $this->mentor();
        try {
            app(SaveMentorProfile::class)->execute($user, ['contact_email' => 'invalid'], 1);
            $this->fail('Expected invalid supplied value');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('contact_email', $e->errors());
        }
        $this->assertSame($user->email, $user->mentorProfile->contact_email);
    }
}
