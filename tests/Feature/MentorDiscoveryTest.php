<?php

namespace Tests\Feature;

use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Mentors\MentorProfileCompleteness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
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

    public function test_live_homepage_shows_three_public_linked_mentors_without_private_data(): void
    {
        $this->app['env'] = 'production';
        $this->mentor('A hidden mentor', ['hidden_at' => now()]);
        $this->mentor('A pending mentor', ['approval_status' => 'pending']);
        $this->mentor('A withdrawn mentor', ['consent_withdrawn_at' => now()]);
        $this->mentor('A inactive mentor', [], ['status' => 'inactive']);
        $profiles = collect(['Alpha Mentor', 'Bravo Mentor', 'Charlie Mentor', 'Delta Mentor'])
            ->map(fn ($name) => $this->mentor($name));

        $response = $this->get('/')->assertOk()->assertSeeInOrder(['Alpha Mentor', 'Bravo Mentor', 'Charlie Mentor'])
            ->assertDontSee('Delta Mentor')->assertDontSee('A hidden mentor')->assertDontSee('A pending mentor')
            ->assertDontSee('A withdrawn mentor')->assertDontSee('A inactive mentor')
            ->assertDontSee('Sample content')->assertDontSee('Popular mentors');
        $this->assertCount(3, $response->viewData('mentors'));
        foreach ($profiles->take(3) as $profile) {
            $response->assertSee(route('mentors.show', $profile->id));
        }
        foreach (['private-contact@example.test', '+381 11 123456', 'PRIVATE ADMIN NOTE', 'PRIVATE REVIEW MESSAGE'] as $private) {
            $response->assertDontSee($private);
            $this->assertStringNotContainsString($private, json_encode($response->viewData('mentors')));
        }

        $profiles->first()->forceFill(['consent_withdrawn_at' => now()])->save();
        $this->get('/')->assertOk()->assertDontSee('Alpha Mentor')->assertSee('Delta Mentor');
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
        $this->get('/mentors')->assertOk()->assertSee('Visible 00')->assertSee('Visible 11')->assertDontSee('Visible 12')->assertDontSee('AAA Hidden')
            ->assertSee('aria-label="Mentor result pages"', false)
            ->assertSee('aria-disabled="true">Previous', false)
            ->assertSee('aria-current="page" aria-label="Page 1"', false)
            ->assertSee('rel="next">Next', false);
        $response = $this->get('/mentors?page=2')->assertOk()->assertSee('Visible 12')->assertDontSee('Visible 00');
        $response->assertSee('rel="prev">Previous', false)
            ->assertSee('aria-current="page" aria-label="Page 2"', false)
            ->assertSee('aria-disabled="true">Next', false);
        $this->assertSame(13, $response->viewData('mentors')->total());
    }

    public function test_search_keyword_is_literal_and_excludes_private_fields(): void
    {
        $literal = $this->mentor('Literal b%_ Željka');
        $this->mentor('Other broadened bXY Željka');
        $this->get('/mentors?'.http_build_query(['search' => '  b%_  ']))->assertOk()
            ->assertSee($literal->full_name)->assertDontSee('Other broadened bXY Željka');
        $this->get('/mentors?search=PRIVATE')->assertOk()->assertSee('No mentors match your search.')->assertDontSee($literal->full_name);
        $this->get('/mentors?'.http_build_query(['search' => 'ŽELJKA']))->assertOk()->assertSee($literal->full_name);
    }

    public function test_each_filter_group_requires_every_selected_category(): void
    {
        foreach (['expertise' => ['expertiseAreas', 'expertise_areas'], 'industries' => ['industryDomains', 'industry_domains'], 'support' => ['supportTypes', 'support_types']] as $group => [$relation, $table]) {
            $both = $this->mentor('All '.$group);
            $firstOnly = $this->mentor('First only '.$group);
            $secondOnly = $this->mentor('Second only '.$group);
            $first = $both->$relation()->value($table.'.id');
            $second = DB::table($table)->insertGetId(['name' => 'Second '.$group, 'active' => true]);
            $both->$relation()->attach($second);
            $firstOnly->$relation()->sync([$first]);
            $secondOnly->$relation()->sync([$second]);

            $response = $this->get('/mentors?'.http_build_query([$group => [$first, $second]]))->assertOk();
            $this->assertSame([$both->id], array_column($response->viewData('mentors')->items(), 'id'));
            $this->assertSame(1, $response->viewData('mentors')->total());
            $response->assertSee('2 selected');

            $response = $this->get('/mentors?'.http_build_query([$group => [$first]]))->assertOk();
            $this->assertEqualsCanonicalizing([$both->id, $firstOnly->id], array_column($response->viewData('mentors')->items(), 'id'));
        }
    }

    public function test_all_filter_groups_and_keyword_must_match_together(): void
    {
        $matching = $this->mentor('Complete match');
        $wrongKeyword = $this->mentor('Different name');
        $partial = [];
        foreach (['expertise', 'industries', 'support'] as $group) {
            $partial[$group] = $this->mentor('Complete except '.$group);
        }
        $query = ['search' => 'Complete'];
        foreach (['expertise' => ['expertiseAreas', 'expertise_areas'], 'industries' => ['industryDomains', 'industry_domains'], 'support' => ['supportTypes', 'support_types']] as $group => [$relation, $table]) {
            $first = $matching->$relation()->value($table.'.id');
            $second = DB::table($table)->insertGetId(['name' => 'Additional '.$group, 'active' => true]);
            $matching->$relation()->attach($second);
            $wrongKeyword->$relation()->sync([$first, $second]);
            foreach ($partial as $missingGroup => $profile) {
                $profile->$relation()->sync($missingGroup === $group ? [$first] : [$first, $second]);
            }
            $query[$group] = [$first, $second];
        }
        $response = $this->get('/mentors?'.http_build_query($query))->assertOk();
        $this->assertSame([$matching->id], array_column($response->viewData('mentors')->items(), 'id'));
        $query['search'] = 'No match';
        $this->get('/mentors?'.http_build_query($query))->assertOk()->assertSee('No mentors match your search.');
    }

    public function test_search_rejects_inactive_unknown_and_malformed_filter_values(): void
    {
        $id = DB::table('expertise_areas')->insertGetId(['name' => 'Inactive', 'active' => false]);
        foreach ([['expertise' => [$id]], ['industries' => [999999]], ['support' => '1'], ['search' => ['not a string']]] as $query) {
            $this->getJson('/mentors?'.http_build_query($query))->assertUnprocessable();
        }
    }

    public function test_retired_catalog_values_leave_filters_and_public_projection_without_detaching_history(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        foreach (['expertise' => ['expertiseAreas', 'expertise_areas'], 'industries' => ['industryDomains', 'industry_domains'], 'support' => ['supportTypes', 'support_types']] as $group => [$relation, $table]) {
            $profile = $this->mentor('Retirement '.$group);
            $id = $profile->$relation()->value($table.'.id');
            // Another active value keeps this mentor complete and publicly visible.
            $replacement = DB::table($table)->insertGetId(['name' => 'Replacement '.$group, 'active' => true]);
            $profile->$relation()->attach($replacement);
            $this->actingAs($admin);
            app(ManageMentorTaxonomy::class)->save($admin, $table, $id, 'Historical '.$group, 1);
            app(ManageMentorTaxonomy::class)->setActive($admin, $table, $id, false, 1);
            $response = $this->get('/mentors')->assertOk()->assertSee($profile->full_name)->assertDontSee('Historical '.$group);
            $this->assertNotContains($id, array_column($response->viewData('choices')[$group], 'id'));
            $this->get('/mentors/'.$profile->id)->assertOk()->assertDontSee('Historical '.$group)->assertSee('Replacement '.$group);
            $this->getJson('/mentors?'.http_build_query([$group => [$id]]))->assertUnprocessable()->assertJsonValidationErrors($group.'.0');
            $this->assertEqualsCanonicalizing([$id, $replacement], $profile->$relation()->pluck($table.'.id')->all());
            app(ManageMentorTaxonomy::class)->setActive($admin, $table, $id, true, 1);
            $this->get('/mentors?'.http_build_query([$group => [$id]]))->assertOk()->assertSee('Historical '.$group)->assertSee($profile->full_name);
        }
    }

    public function test_search_clear_reapply_and_pagination_preserve_only_applied_query(): void
    {
        for ($i = 0; $i < 13; $i++) {
            $this->mentor(sprintf('Search result %02d', $i));
        }
        $response = $this->get('/mentors?search=Search&page=2')->assertOk()->assertSee('Search result 12');
        $this->assertSame('Search', $response->viewData('applied')['search']);
        $response->assertSee('type="submit"', false)->assertSee('Search')->assertSee('Clear filters')
            ->assertDontSee('wire:model', false)->assertDontSee('onchange=', false);
        $this->get('/mentors?search=NoMatch')->assertOk()->assertSee('No mentors match your search.');
        $this->get('/mentors')->assertOk()->assertSee('Search result 00');
    }

    public function test_login_continuation_preserves_selected_mentor_until_verified_and_complete(): void
    {
        $mentor = $this->mentor();
        $requester = User::factory()->create(['role' => 'student', 'email_verified_at' => null, 'password' => 'a-long-password-123']);
        $requester->studentProfile()->create(['contact_email' => 'requester-private@example.test']);
        $this->get('/login?mentor='.$mentor->id)->assertOk()->assertSessionHas('selected_mentor_id', $mentor->id);
        $this->post('/login', ['email' => $requester->email, 'password' => 'a-long-password-123'])
            ->assertRedirect(route('verification.notice'))->assertSessionHas('selected_mentor_id', $mentor->id);
        $requester->forceFill(['email_verified_at' => now()])->save();
        $this->withSession(['selected_mentor_id' => $mentor->id])->get('/mentors/'.$mentor->id.'?request=1')
            ->assertRedirect(route('account.profile'))->assertSessionHas('selected_mentor_id', $mentor->id);
        $this->put('/account/profile', ['full_name' => 'Requester', 'contact_email' => 'requester-private@example.test',
            'location' => 'Belgrade', 'institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Learn'])
            ->assertRedirect(route('mentors.show', ['mentor' => $mentor->id]));
    }

    public function test_verification_continuation_returns_to_the_same_current_mentor_and_rejects_stale_publication(): void
    {
        $mentor = $this->mentor();
        $user = User::factory()->create(['role' => 'student', 'email_verified_at' => null]);
        $user->studentProfile()->create(['full_name' => 'Requester', 'contact_email' => 'private@example.test', 'location' => 'Belgrade',
            'institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Learn']);
        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->actingAs($user)->withSession(['credential_version' => 1, 'selected_mentor_id' => $mentor->id])
            ->get($link)->assertRedirect(route('mentors.show', ['mentor' => $mentor->id]));
        $mentor->forceFill(['hidden_at' => now()])->save();
        $this->post('/logout');
        $this->withSession(['selected_mentor_id' => $mentor->id])->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mentors.index'))->assertSessionMissing('selected_mentor_id');
        $this->get('/mentors/'.$mentor->id)->assertNotFound();
    }

    public function test_register_continuation_retains_mentor_through_profile_then_email_verification(): void
    {
        $mentor = $this->mentor();
        $this->get('/register?role=student&mentor='.$mentor->id)->assertOk()->assertSessionHas('selected_mentor_id', $mentor->id);
        $this->post('/register', ['role' => 'student', 'email' => 'selected-student@example.test',
            'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123', 'privacy' => 1])
            ->assertRedirect(route('account.profile'))->assertSessionHas('selected_mentor_id', $mentor->id);
        $this->put('/account/profile', ['full_name' => 'New Requester', 'contact_email' => 'contact@example.test',
            'location' => 'Belgrade', 'institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Learn'])
            ->assertRedirect(route('verification.notice'))->assertSessionHas('selected_mentor_id', $mentor->id);
        $user = User::where('email', 'selected-student@example.test')->sole();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect(route('mentors.show', ['mentor' => $mentor->id]))->assertSessionMissing('selected_mentor_id');
    }

    public function test_search_equal_names_have_stable_id_tiebreaker_and_pagination_keeps_query(): void
    {
        $ids = [];
        for ($i = 0; $i < 13; $i++) {
            $ids[] = $this->mentor('Same name')->id;
        }
        $first = $this->get('/mentors?search=Same')->assertOk();
        $second = $this->get('/mentors?search=Same&page=2')->assertOk();
        $this->assertSame(array_slice($ids, 0, 12), array_column($first->viewData('mentors')->items(), 'id'));
        $this->assertSame([$ids[12]], array_column($second->viewData('mentors')->items(), 'id'));
        $this->assertStringContainsString('search=Same', $first->viewData('mentors')->nextPageUrl());
        $this->assertStringEndsWith('#mentor-results', $first->viewData('mentors')->nextPageUrl());
    }
}
