<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Filament\Pages\CreateMentor;
use App\Filament\Pages\MentorInvitations;
use App\Filament\Pages\MentorReview;
use App\Filament\Pages\MentorReviews;
use App\Filament\Pages\MentorshipRequests;
use App\Filament\Pages\MentorTaxonomies;
use App\Filament\Pages\Opportunities;
use App\Filament\Pages\Users;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\MentorshipRequest;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorWorkspaceTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);

        return $admin;
    }

    private function profile(string $name, array $attributes = []): MentorProfile
    {
        $user = User::factory()->create(['role' => 'mentor']);
        $profile = new MentorProfile;
        $profile->forceFill(array_replace([
            'user_id' => $user->id, 'full_name' => $name, 'contact_email' => $user->email,
        ], $attributes))->save();

        return $profile;
    }

    public function test_workspace_waiting_is_initial_and_navigation_groups_distinct_workflows(): void
    {
        $this->administrator();
        $this->profile('Waiting Mentor', ['approval_status' => 'pending', 'submitted_at' => now()]);
        $this->profile('Draft Mentor');
        $this->get('/admin/mentor-reviews')->assertOk()
            ->assertSee('Waiting for review')->assertSee('All mentors')->assertSee('Invitations')
            ->assertSee('Create mentor')->assertSee('Categories')->assertSee('Waiting Mentor')->assertDontSee('Draft Mentor');
    }

    public function test_workspace_navigation_preserves_old_authorized_urls_and_light_only_panel(): void
    {
        $this->administrator();
        foreach (['mentor-invitations', 'create-mentor'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk()->assertSee('Waiting for review')->assertSee('All mentors');
        }
        $this->assertTrue(MentorReviews::shouldRegisterNavigation());
        foreach ([MentorInvitations::class, CreateMentor::class] as $page) {
            $this->assertFalse($page::shouldRegisterNavigation());
        }
        $panel = Filament::getPanel('admin');
        $this->assertFalse($panel->hasDarkMode());
        $this->assertFalse($panel->hasThemeSwitcher());
    }

    public function test_categories_is_a_distinct_top_level_destination_for_retained_profile_catalogs(): void
    {
        $this->administrator();
        $this->assertTrue(MentorTaxonomies::shouldRegisterNavigation());
        $this->assertSame('Categories', MentorTaxonomies::getNavigationLabel());
        $this->assertSame('Categories', (new MentorTaxonomies)->getTitle());
        $this->assertNull(MentorTaxonomies::getNavigationGroup());
        $this->assertSame('Mentors', MentorReviews::getNavigationLabel());
        $this->assertSame('Users', Users::getNavigationLabel());
        $this->assertSame('Opportunities', Opportunities::getNavigationLabel());
        // Request oversight is registered by the dependent 05-05 plan.
        if (class_exists(MentorshipRequests::class)) {
            $this->assertSame('Mentorship requests', MentorshipRequests::getNavigationLabel());
        }
        $this->get('/admin/mentor-taxonomies')->assertOk()
            ->assertSee('Opportunity categories are fixed as Funding, Event and Program.')
            ->assertSee('Expertise areas')->assertSee('Industry / domain')->assertSee('Support offered');
    }

    public function test_categories_mutations_recheck_role_activity_and_credentials(): void
    {
        $id = DB::table('support_types')->insertGetId(['name' => 'Retained support', 'active' => true]);
        foreach ([['role' => 'student'], ['status' => 'inactive'], ['credential_version' => 2]] as $change) {
            foreach (['saveCategory', 'editCategory', 'setActive', '$refresh'] as $action) {
                $admin = $this->administrator();
                $page = Livewire::test(MentorTaxonomies::class)->set('catalog', 'support_types')->set('name', 'Forbidden');
                User::whereKey($admin->id)->update($change);
                $arguments = match ($action) {
                    'editCategory' => ['support_types', $id],
                    'setActive' => ['support_types', $id, false],
                    default => [],
                };
                $page->call($action, ...$arguments)->assertForbidden();
                $this->assertDatabaseHas('support_types', ['id' => $id, 'name' => 'Retained support', 'active' => true]);
                $this->assertDatabaseCount('support_types', 1);
            }
        }
    }

    public function test_retiring_support_preserves_pivot_and_original_request_then_reactivates(): void
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->signIn($requester);
        $data = $this->requestData($mentor);
        $this->post('/mentors/'.$mentor->id.'/requests', $data)->assertOk();
        $record = MentorshipRequest::sole();
        $requestBefore = $record->getAttributes();
        $pivotBefore = (array) DB::table('mentor_profile_support_type')->where('support_type_id', $data['support_type_id'])->sole();
        $categoryBefore = (array) DB::table('support_types')->where('id', $data['support_type_id'])->sole();
        $this->administrator();
        $page = Livewire::test(MentorTaxonomies::class)
            ->call('setActive', 'support_types', $data['support_type_id'], false)->assertHasNoErrors()
            ->assertSee('saved relationships remain.')->assertSee('Inactive');
        $categoryAfter = (array) DB::table('support_types')->where('id', $data['support_type_id'])->sole();
        unset($categoryBefore['active'], $categoryBefore['updated_at'], $categoryAfter['active'], $categoryAfter['updated_at']);
        $this->assertSame($categoryBefore, $categoryAfter);
        $this->assertSame($pivotBefore, (array) DB::table('mentor_profile_support_type')->where('support_type_id', $data['support_type_id'])->sole());
        $this->assertSame($requestBefore, $record->fresh()->getAttributes());
        $page->call('setActive', 'support_types', $data['support_type_id'], true)->assertHasNoErrors()->assertSee('Category activated.');
        $this->assertDatabaseHas('support_types', ['id' => $data['support_type_id'], 'active' => true]);
        $this->assertSame($requestBefore, $record->fresh()->getAttributes());
    }

    public function test_renamed_retired_support_remains_queryable_in_request_history_but_rejects_new_requests(): void
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->signIn($requester);
        $data = $this->requestData($mentor);
        $this->post('/mentors/'.$mentor->id.'/requests', $data)->assertOk();
        $record = MentorshipRequest::sole();
        $before = $record->getAttributes();
        $replacement = DB::table('support_types')->insertGetId(['name' => 'Still available', 'active' => true]);
        $mentor->supportTypes()->attach($replacement);
        $this->administrator();
        Livewire::test(MentorTaxonomies::class)
            ->call('editCategory', 'support_types', $data['support_type_id'])->set('name', 'Historical request support')
            ->call('saveCategory')->assertHasNoErrors()
            ->call('setActive', 'support_types', $data['support_type_id'], false)->assertHasNoErrors();
        $this->signIn($requester);
        $this->get('/mentorship-requests')->assertOk()->assertSee('Historical request support');
        $this->get('/mentorship-requests/'.$record->id)->assertOk()->assertSee('Historical request support');
        $this->signIn($this->requester());
        $this->postJson('/mentors/'.$mentor->id.'/requests', $data)->assertUnprocessable()->assertJsonValidationErrors('support_type_id');
        $this->assertSame($before, $record->fresh()->getAttributes());
        $this->assertDatabaseCount('mentorship_requests', 1);
        $this->assertDatabaseHas('mentor_profile_support_type', ['mentor_profile_id' => $mentor->id, 'support_type_id' => $data['support_type_id']]);
    }

    public function test_category_actions_allowlist_catalogs_and_do_not_mutate_unrelated_tables(): void
    {
        $this->administrator();
        $page = Livewire::test(MentorTaxonomies::class);
        $page->set('catalog', 'users')->set('name', 'Forbidden')->call('saveCategory')->assertHasErrors('catalog');
        $page->call('setActive', 'users', auth()->id(), false)->assertHasErrors('catalog');
        Livewire::test(MentorTaxonomies::class)->call('editCategory', 'users', auth()->id())->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => auth()->id(), 'status' => 'active']);
    }

    public function test_workspace_filters_approval_consent_hiding_and_joining_independently(): void
    {
        $this->administrator();
        $this->profile('Approved Without Consent', ['approval_status' => 'approved', 'joining_path' => 'admin_created']);
        $this->profile('Approved With Consent', ['approval_status' => 'approved', 'public_consent_at' => now(), 'consent_text_version' => '1']);
        $this->profile('Hidden Draft', ['hidden_at' => now()]);
        $this->get('/admin/mentor-reviews?'.http_build_query(['tab' => 'all', 'filters' => [
            'approval' => 'approved', 'consent' => 'missing', 'visibility' => 'unrestricted', 'joining' => 'admin_created',
        ]]))->assertOk()->assertSee('Approved Without Consent')->assertDontSee('Approved With Consent')->assertDontSee('Hidden Draft');
    }

    public function test_workspace_badges_do_not_claim_approval_means_consent_or_publication(): void
    {
        $this->administrator();
        $this->profile('Approved Private Mentor', ['approval_status' => 'approved']);
        $this->get('/admin/mentor-reviews?tab=all')->assertOk()->assertSee('Approved Private Mentor')
            ->assertSee('Approved')->assertSee('Consent not given')->assertSee('No administrator restriction')
            ->assertSee('Self registration')->assertSee('No invitation or activation')->assertSee('No email attempt recorded')
            ->assertSee('Public display still requires')
            ->assertDontSee('Submitted to mail server does not confirm inbox delivery.')
            ->assertDontSee('Approval is recorded. The mentor controls public-display consent separately.');
    }

    public function test_workspace_filters_invalid_query_values_are_allowlisted_and_have_truthful_empty_states(): void
    {
        $this->administrator();
        Livewire::withQueryParams(['tab' => 'forged', 'filters' => ['approval' => ['approved'], 'sql' => 'drop'], 'page' => '-2'])
            ->test(MentorReviews::class)->assertSet('tab', 'waiting')->assertSet('filters', [])->assertSet('page', 1)
            ->assertSee('No profiles await review.');
        $this->get('/admin/mentor-reviews?tab=all&filters[approval]=rejected')->assertOk()
            ->assertSee('No mentors match these filters.')->assertSee('Clear filters');
        $this->get('/admin/mentor-reviews?tab=all')->assertOk()->assertSee('No mentor profiles yet.');
    }

    public function test_workspace_authorization_rechecks_role_activity_and_credentials_on_livewire(): void
    {
        foreach (['role', 'status', 'credential_version'] as $axis) {
            $admin = $this->administrator();
            $component = Livewire::test(MentorReviews::class);
            $admin->forceFill(match ($axis) {
                'role' => ['role' => 'student'],
                'status' => ['status' => AccountStatus::Inactive],
                default => ['credential_version' => 2],
            })->save();
            $component->call('$refresh')->assertForbidden();
        }
    }

    public function test_workspace_authorization_denies_nonadministrator_http_access(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'mentor']))->withSession(['credential_version' => 1]);
        foreach (['mentor-reviews', 'mentor-invitations', 'create-mentor', 'mentor-taxonomies'] as $slug) {
            $this->get('/admin/'.$slug)->assertForbidden();
        }
    }

    public function test_workspace_filters_activation_lifecycle_separately_from_current_generation_transport(): void
    {
        $admin = $this->administrator();
        $profile = $this->profile('Awaiting Mentor', ['joining_path' => 'admin_created', 'approval_status' => 'approved']);
        $other = $this->profile('Activated Mentor', ['joining_path' => 'admin_created']);
        foreach ([$profile, $other] as $index => $mentor) {
            $link = new MentorInvitation;
            $link->forceFill([
                'purpose' => 'activation', 'email' => $mentor->user->email, 'full_name' => $mentor->full_name,
                'authorizing_admin_id' => $admin->id, 'target_user_id' => $mentor->user_id,
                'mentor_profile_id' => $mentor->id, 'token_hash' => hash('sha256', (string) $mentor->id),
                'generation' => 2, 'expires_at' => now()->addDays(14),
                'activated_at' => $index ? now() : null,
            ])->save();
            foreach ([1 => 'submitted', 2 => 'failed'] as $generation => $status) {
                MentorMailAttempt::create([
                    'invitation_id' => $link->id, 'event_type' => 'activation',
                    'event_key' => 'workspace-'.$link->id.'-'.$generation, 'generation' => $generation,
                    'recipient' => $link->email, 'status' => $status,
                    // An obsolete generation remains obsolete even when newer in history.
                    'created_at' => now()->addSeconds(3 - $generation),
                ]);
            }
        }
        $this->get('/admin/mentor-reviews?'.http_build_query(['tab' => 'all', 'filters' => [
            'lifecycle' => 'awaiting_activation', 'transport' => 'failed', 'approval' => 'approved',
        ]]))->assertOk()->assertSee('Awaiting Mentor')->assertDontSee('Activated Mentor');
        $this->get('/admin/mentor-reviews?tab=all&filters[transport]=submitted')->assertOk()
            ->assertSee('No mentors match these filters.')->assertDontSee('Awaiting Mentor');
        $this->get('/admin/mentor-reviews?tab=all&filters[lifecycle]=activated')->assertOk()
            ->assertSee('Activated Mentor')->assertDontSee('Awaiting Mentor');
    }

    public function test_workspace_filters_paginate_after_filtering_and_exclude_private_fields_from_component_state(): void
    {
        $this->administrator();
        for ($i = 1; $i <= 21; $i++) {
            $this->profile(sprintf('Pending mentor %02d', $i), ['approval_status' => 'pending', 'submitted_at' => now()]);
        }
        $this->profile('Excluded draft', ['internal_notes' => 'PRIVATE WORKSPACE NOTE']);
        $this->get('/admin/mentor-reviews?tab=all&filters[approval]=pending&page=2')->assertOk()
            ->assertSee('Pending mentor 21')->assertDontSee('Pending mentor 01')->assertDontSee('Excluded draft')
            ->assertDontSee('PRIVATE WORKSPACE NOTE')
            ->assertSee('aria-label="Mentor review pages"', false)
            ->assertSee('aria-current="page" aria-label="Page 2"', false)
            ->assertSee('aria-disabled="true">Next', false)
            ->assertSee('href="'.e(url('/admin/mentor-reviews').'?tab=all&filters%5Bapproval%5D=pending&page=1#mentor-results').'"', false);
    }

    public function test_category_catalogs_paginate_independently_and_keep_page_state_during_edits(): void
    {
        $this->administrator();
        $ids = [];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            for ($i = 1; $i <= 11; $i++) {
                $ids[$table][] = DB::table($table)->insertGetId(['name' => sprintf('%s %02d', $table, $i), 'active' => true]);
            }
        }
        $page = Livewire::withQueryParams(['expertise_page' => 2, 'industry_page' => 2])->test(MentorTaxonomies::class)
            ->assertSet('expertisePage', 2)->assertSet('industryPage', 2)->assertSet('supportPage', 1)
            ->assertSee('expertise_areas 11')->assertDontSee('expertise_areas 01')
            ->assertSee('industry_domains 11')->assertDontSee('industry_domains 01')
            ->assertSee('support_types 01')->assertDontSee('support_types 11')
            ->assertSee('aria-label="Expertise area pages"', false)
            ->assertViewHas('catalogs', function ($catalogs) {
                $this->assertSame(11, $catalogs['expertise_areas']->total());
                $this->assertSame(1, $catalogs['expertise_areas']->count());
                $this->assertSame(10, $catalogs['support_types']->count());
                $this->assertStringContainsString('industry_page=2', $catalogs['expertise_areas']->url(1));
                $this->assertStringContainsString('/admin/mentor-taxonomies?', $catalogs['expertise_areas']->url(1));

                return true;
            });

        $page->call('editCategory', 'expertise_areas', $ids['expertise_areas'][10])
            ->set('name', 'expertise_areas 11 renamed')->call('saveCategory')->assertHasNoErrors()
            ->assertSet('expertisePage', 2)->assertSet('industryPage', 2)->assertSee('expertise_areas 11 renamed')
            ->call('setActive', 'expertise_areas', $ids['expertise_areas'][10], false)->assertHasNoErrors()
            ->assertSet('expertisePage', 2)->assertSee('Inactive');
        $this->assertDatabaseHas('expertise_areas', ['id' => $ids['expertise_areas'][10], 'name' => 'expertise_areas 11 renamed', 'active' => false]);
    }

    public function test_category_page_parameters_are_normalized_and_empty_pages_have_a_way_back(): void
    {
        $this->administrator();
        Livewire::withQueryParams(['expertise_page' => ['2'], 'industry_page' => '-1', 'support_page' => '9999999'])
            ->test(MentorTaxonomies::class)->assertSet('expertisePage', 1)->assertSet('industryPage', 1)->assertSet('supportPage', 1);
        DB::table('expertise_areas')->insert(['name' => 'Available category', 'active' => true]);
        $this->get('/admin/mentor-taxonomies?expertise_page=99')->assertOk()
            ->assertSee('No categories on this page.')->assertSee('Return to the first page');
    }

    public function test_full_page_workspace_links_to_review_with_validated_return_context(): void
    {
        $this->administrator();
        $profile = $this->profile('Full Page Mentor', ['approval_status' => 'approved']);
        $response = $this->get('/admin/mentor-reviews?tab=all&filters[approval]=approved');
        $response->assertOk()->assertSee('href="'.e(url('/admin/mentor-review/'.$profile->id).'?'.http_build_query([
            'tab' => 'all', 'filters' => ['approval' => 'approved'], 'page' => 1,
        ])).'"', false)->assertDontSee('wire:click="reviewProfile(', false);
    }

    public function test_full_page_return_uses_only_allowlisted_workspace_state(): void
    {
        $this->administrator();
        $profile = $this->profile('Full Page Mentor');
        $this->get('/admin/mentor-review/'.$profile->id.'?'.http_build_query([
            'tab' => 'all', 'filters' => ['approval' => 'draft', 'return' => 'https://evil.example'],
            'page' => 2, 'returnUrl' => 'https://evil.example',
        ]))->assertOk()->assertSee('Review Full Page Mentor')->assertSee('Back to mentors')
            ->assertSee('href="'.e(url('/admin/mentor-reviews').'?'.http_build_query([
                'tab' => 'all', 'filters' => ['approval' => 'draft'], 'page' => 2,
            ]).'#mentor-results').'"', false)->assertDontSee('evil.example');
    }

    public function test_full_page_authorization_and_reload_cannot_switch_the_locked_profile(): void
    {
        $admin = $this->administrator();
        $profile = $this->profile('Current Profile');
        $other = $this->profile('Different Profile');
        Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])
            ->call('reviewProfile', $other->id)->assertForbidden();
        $page = Livewire::test(MentorReview::class, ['profile' => (string) $profile->id]);
        $admin->forceFill(['credential_version' => 2])->save();
        $page->call('$refresh')->assertForbidden();
        $this->actingAs($other->user)->withSession(['credential_version' => 1])
            ->get('/admin/mentor-review/'.$profile->id)->assertForbidden();
    }
}
