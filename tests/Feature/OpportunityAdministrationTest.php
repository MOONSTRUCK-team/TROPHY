<?php

namespace Tests\Feature;

use App\Filament\Pages\Opportunities;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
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

    public function test_published_editor_saves_immediately_without_republishing(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->fields(), 1);
        $record = $service->publish($admin, $draft, $draft->content_version, 1);
        $published = $record->published_at;
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)
            ->assertSee('Save published changes')->set('form.title', 'Updated grant')
            ->set('internalNote', 'Private editorial note')->call('save')->assertHasNoErrors()->assertSee('Published changes saved');
        $this->assertSame('published', $record->fresh()->status->value);
        $this->assertTrue($published->equalTo($record->fresh()->published_at));
        $this->get('/opportunities/'.$record->id)->assertOk()->assertSee('Updated grant')->assertDontSee('Private editorial note');
        $this->assertDatabaseHas('admin_action_logs', ['action' => 'opportunity_updated', 'note' => 'Private editorial note']);
    }

    public function test_archive_requires_reason_and_restore_displays_exact_origin(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        foreach (['draft', 'published'] as $origin) {
            $record = $service->saveDraft($admin, $this->fields(), 1);
            if ($origin === 'published') {
                $record = $service->publish($admin, $record, $record->content_version, 1);
            }
            $page = Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)
                ->call('confirmArchive')->assertSee('Confirm archive')->call('archive')->assertHasErrors('reason');
            $this->assertSame($origin, $record->fresh()->status->value);
            $page->set('reason', 'Internal archive reason')->call('archive')->assertHasNoErrors()
                ->assertSee('Archived from '.ucfirst($origin))->assertSee('Restore to '.ucfirst($origin))
                ->call('confirmRestore')->assertSee($origin === 'published' ? 'public immediately' : 'private draft')
                ->set('internalNote', 'Restoration note')->call('restore')->assertHasNoErrors()->assertSee('Restored to '.ucfirst($origin));
            $this->assertSame($origin, $record->fresh()->status->value);
            $this->assertDatabaseHas('admin_action_logs', ['target_id' => $record->id, 'action' => 'opportunity_archived', 'note' => 'Internal archive reason']);
        }
    }

    public function test_stale_actions_and_changed_selection_never_duplicate_history(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $record = $service->saveDraft($admin, $this->fields(), 1);
        $page = Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->call('confirmPublish');
        $service->saveDraft($admin, $this->fields(), 1, $record, $record->content_version);
        $count = DB::table('admin_action_logs')->count();
        $page->call('publish')->assertHasErrors('opportunity')->assertSee(OpportunityLifecycle::STALE_MESSAGE);
        $page->call('publish')->assertHasErrors('opportunity');
        $this->assertDatabaseCount('admin_action_logs', $count);
        $page->call('selectOpportunity', $record->id)->call('confirmArchive')->set('reason', 'Reason')
            ->call('newOpportunity')->assertSet('confirmingAction', null)->assertSet('selectedId', null);
        $this->assertSame('draft', $record->fresh()->status->value);
    }
}
