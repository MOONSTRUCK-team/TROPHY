<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Filament\Pages\CreateMentor;
use App\Filament\Pages\MentorInvitations;
use App\Filament\Pages\MentorReviews;
use App\Filament\Pages\MentorTaxonomies;
use App\Models\MentorProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MentorWorkspaceTest extends TestCase
{
    use RefreshDatabase;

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
        foreach (['mentor-invitations', 'create-mentor', 'mentor-taxonomies'] as $slug) {
            $this->get('/admin/'.$slug)->assertOk()->assertSee('Waiting for review')->assertSee('All mentors');
        }
        $this->assertTrue(MentorReviews::shouldRegisterNavigation());
        foreach ([MentorInvitations::class, CreateMentor::class, MentorTaxonomies::class] as $page) {
            $this->assertFalse($page::shouldRegisterNavigation());
        }
        $panel = Filament::getPanel('admin');
        $this->assertFalse($panel->hasDarkMode());
        $this->assertFalse($panel->hasThemeSwitcher());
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
            ->assertSee('Public display still requires');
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
}
