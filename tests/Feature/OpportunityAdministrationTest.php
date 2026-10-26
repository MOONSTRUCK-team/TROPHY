<?php

namespace Tests\Feature;

use App\Filament\Pages\Opportunities;
use App\Models\Opportunity;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class OpportunityAdministrationTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('Opportunity administration tests require trophy_testing.');
        }
        $this->refreshTestingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function administrator(): User
    {
        $user = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($user)->withSession(['credential_version' => $user->credential_version]);

        return $user;
    }

    private function fields(): array
    {
        return ['title' => 'Research funding', 'category' => 'funding', 'description' => 'A research grant.',
            'source' => 'Consortium', 'occurs_at' => '2026-12-01T12:00', 'external_link' => 'https://example.test/grant'];
    }

    public function test_administrator_opens_real_opportunities_workspace(): void
    {
        $this->administrator();
        $this->get('/admin/opportunities')->assertOk()->assertSee('Opportunities')->assertSee('Save draft');
    }

    public function test_draft_is_validated_then_explicitly_published_with_committed_date(): void
    {
        $this->administrator();
        $page = Livewire::test(Opportunities::class)->call('save')->assertHasErrors(['title', 'category', 'description', 'source', 'occurs_at', 'external_link']);
        $this->assertDatabaseCount('opportunities', 0);
        $page->set('form', $this->fields())->call('save')->assertHasNoErrors()->assertSee('Draft')->assertSee('Draft saved');
        $record = Opportunity::sole();
        $this->assertNull($record->published_at);
        $page->call('confirmPublish')->assertSee('Confirm publication')->call('publish')->assertHasNoErrors()->assertSee('Published')->assertSee('Published on');
        $this->assertNotNull($record->fresh()->published_at);
        $this->assertDatabaseCount('admin_action_logs', 2);
    }

    public function test_access_requires_fresh_active_administrator_and_current_session(): void
    {
        $this->get('/admin/opportunities')->assertRedirect('/admin/login');
        foreach (['student', 'startup', 'mentor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->withSession(['credential_version' => 1]);
            $this->get('/admin/opportunities')->assertForbidden();
        }
        $admin = $this->administrator();
        $page = Livewire::test(Opportunities::class)->set('form', $this->fields());
        $admin->forceFill(['credential_version' => 2])->save();
        $page->call('save')->assertForbidden();
        $this->withSession(['credential_version' => 2]);
        $admin->forceFill(['status' => 'inactive'])->save();
        $this->get('/admin/opportunities')->assertForbidden();
        $this->assertDatabaseCount('opportunities', 0);
    }
}
