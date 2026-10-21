<?php

namespace Tests\Feature;

use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MentorDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    private function mentor(string $name = 'Željka 李', array $attributes = [], array $userAttributes = []): MentorProfile
    {
        $user = User::factory()->create(array_replace(['role' => 'mentor', 'email_verified_at' => now()], $userAttributes));
        $profile = new MentorProfile;
        $profile->forceFill(array_replace([
            'user_id' => $user->id, 'full_name' => $name, 'organization' => 'Research lab',
            'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products.',
            'contact_email' => 'private-contact@example.test', 'contact_phone' => '+381 11 123456',
            'approval_status' => 'approved', 'public_consent_at' => now(),
            'consent_text_version' => MentorProfileCompleteness::CONSENT_TEXT_VERSION,
            'internal_notes' => 'PRIVATE ADMIN NOTE', 'review_message' => 'PRIVATE REVIEW MESSAGE',
        ], $attributes))->save();
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            $id = DB::table($table)->insertGetId(['name' => 'Category '.$table.' '.$user->id, 'active' => true]);
            $profile->$relation()->attach($id);
        }

        return $profile;
    }

    public function test_browse_eligible_mentor_card_opens_full_public_profile(): void
    {
        $profile = $this->mentor();
        $this->get('/mentors')->assertOk()->assertSee('Željka 李')->assertSee('Research lab')
            ->assertSee('/mentors/'.$profile->id, false);
        $this->get('/mentors/'.$profile->id)->assertOk()->assertSee('Research lead')
            ->assertSee('Helping founders build useful products.')->assertSee('Request mentorship');
    }

    public function test_hidden_consent_inactive_incomplete_and_unverified_mentors_are_never_public(): void
    {
        foreach ([['hidden_at' => now()], ['public_consent_at' => null], ['consent_withdrawn_at' => now()],
            ['consent_text_version' => 'obsolete'], ['approval_status' => 'pending'], ['biography' => null],
            ['joining_path' => 'admin_created', 'mentor_checked_at' => null]] as $index => $attributes) {
            $profile = $this->mentor('Private profile '.$index, $attributes);
            $this->get('/mentors')->assertOk()->assertDontSee($profile->full_name);
            $this->get('/mentors/'.$profile->id)->assertNotFound();
        }
        foreach ([['status' => 'inactive'], ['email_verified_at' => null], ['role' => 'student']] as $index => $attributes) {
            $profile = $this->mentor('Ineligible account '.$index, [], $attributes);
            $this->get('/mentors')->assertOk()->assertDontSee($profile->full_name);
            $this->get('/mentors/'.$profile->id)->assertNotFound();
        }
    }

    public function test_profile_rechecks_consent_and_active_categories_after_a_directory_read(): void
    {
        $profile = $this->mentor();
        $this->get('/mentors')->assertSee($profile->full_name);
        $profile->forceFill(['consent_withdrawn_at' => now()])->save();
        $this->get('/mentors/'.$profile->id)->assertNotFound();
        $profile->forceFill(['consent_withdrawn_at' => null])->save();
        DB::table('support_types')->whereIn('id', $profile->supportTypes()->pluck('support_types.id'))->update(['active' => false]);
        $this->get('/mentors/'.$profile->id)->assertNotFound();
        $this->get('/mentors')->assertDontSee($profile->full_name);
    }

    public function test_private_fields_are_absent_from_html_and_all_public_view_data(): void
    {
        $profile = $this->mentor();
        foreach (['/mentors', '/mentors/'.$profile->id] as $url) {
            $response = $this->get($url)->assertOk();
            foreach (['private-contact@example.test', '+381 11 123456', 'PRIVATE ADMIN NOTE',
                'PRIVATE REVIEW MESSAGE', $profile->user->email, 'contact_email', 'internal_notes', 'approved_by'] as $secret) {
                $response->assertDontSee($secret);
            }
            $data = $url === '/mentors' ? $response->viewData('mentors')->items() : [$response->viewData('mentor')];
            foreach ($data as $projection) {
                $this->assertIsArray($projection);
                $this->assertSame(['id', 'full_name', 'organization', 'job_title', 'biography', 'availability', 'expertise_areas', 'industry_domains', 'support_types'], array_keys($projection));
            }
        }
    }

    public function test_not_accepting_mentor_is_visible_without_a_request_cta_and_unicode_is_escaped(): void
    {
        $profile = $this->mentor('Željka <script>alert(1)</script>', ['availability' => 'not_accepting_requests']);
        $this->get('/mentors')->assertOk()->assertSee($profile->full_name)->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/mentors/'.$profile->id)->assertOk()->assertSee('Not accepting requests')
            ->assertDontSee('Request mentorship');
    }

    public function test_empty_directory_and_paginated_eligible_results_are_truthful(): void
    {
        $this->get('/mentors')->assertOk()->assertSee('No mentors available yet.');
        for ($i = 0; $i < 13; $i++) {
            $this->mentor(sprintf('Visible %02d', $i));
            $this->mentor(sprintf('AAA Hidden %02d', $i), ['hidden_at' => now()]);
        }
        $this->get('/mentors')->assertOk()->assertSee('Visible 00')->assertSee('Visible 11')->assertDontSee('Visible 12')->assertDontSee('AAA Hidden');
        $response = $this->get('/mentors?page=2')->assertOk()->assertSee('Visible 12')->assertDontSee('Visible 00');
        $this->assertSame(13, $response->viewData('mentors')->total());
    }
}
