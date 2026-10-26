<?php

namespace Tests\Feature;

use App\Filament\Pages\Opportunities;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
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
            'source' => 'Consortium', 'occurs_at' => '2026-12-01', 'external_link' => 'https://example.test/grant'];
    }

    public function test_administrator_opens_real_opportunities_workspace(): void
    {
        $this->administrator();
        $this->get('/admin/opportunities')->assertOk()->assertSee('Opportunities')->assertSee('Create and publish');
    }

    public function test_modal_creation_validates_and_publishes_in_one_submission(): void
    {
        $this->administrator();
        $page = Livewire::test(Opportunities::class)->call('newOpportunity')->assertSet('editorOpen', true)
            ->call('save')->assertHasErrors(['title', 'category', 'description', 'source', 'occurs_at', 'external_link']);
        $this->assertDatabaseCount('opportunities', 0);
        $page->assertSet('editorOpen', true)->set('form', $this->fields())->call('save')->assertHasNoErrors()
            ->assertSet('editorOpen', false)->assertSee('Opportunity created and published');
        $record = Opportunity::sole();
        $this->assertSame('published', $record->status->value);
        $this->assertNotNull($record->published_at);
        $this->assertSame('2026-11-30 23:00', $record->occurs_at->utc()->format('Y-m-d H:i'));
        $this->assertDatabaseCount('admin_action_logs', 2);
        $this->get('/opportunities/'.$record->id)->assertOk();
        $page->call('newOpportunity')->assertSet('form.occurs_at', '')->call('closeEditor')->assertSet('editorOpen', false);
        $this->assertDatabaseCount('opportunities', 1);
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
            ->set('internalNote', 'Private editorial note')->call('save')->assertHasNoErrors()->assertSee('Opportunity changes saved');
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

    public function test_archived_item_offers_independent_exact_title_deletion_and_retains_history(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->fields(), 1);
        $record = $service->archive($admin, $draft, $draft->content_version, 1, 'Old archive reason');
        $page = Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)
            ->assertSee('Delete permanently')->call('confirmDelete')->assertSee('Confirm permanent deletion')
            ->assertSet('reason', '')->call('deletePermanently')->assertHasErrors('reason')
            ->set('reason', 'New private deletion reason')->set('confirmation', 'research funding')
            ->call('deletePermanently')->assertHasErrors('confirmation');
        $this->assertDatabaseHas('opportunities', ['id' => $record->id]);
        $page->set('confirmation', $record->title)->call('deletePermanently')->assertHasNoErrors()
            ->assertSet('selectedId', null)->assertSet('confirmingAction', null)
            ->assertSee('Deleted opportunity: Research funding')->assertSee('View retained history');
        $this->assertDatabaseMissing('opportunities', ['id' => $record->id]);
        $this->assertDatabaseHas('admin_action_logs', ['target_id' => $record->id, 'action' => 'opportunity_deleted', 'note' => 'New private deletion reason']);
        $this->assertDatabaseCount('admin_action_logs', 3);
    }

    public function test_live_states_offer_direct_confirmed_deletion_but_unconfirmed_calls_are_rejected(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        foreach (['draft', 'published'] as $state) {
            $record = $service->saveDraft($admin, $this->fields(), 1);
            if ($state === 'published') {
                $record = $service->publish($admin, $record, $record->content_version, 1);
            }
            Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)
                ->assertSee('Delete permanently')->call('deletePermanently')->assertStatus(422);
            Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->call('confirmDelete')
                ->set('reason', 'Delete directly')->set('confirmation', $record->title)->call('deletePermanently')->assertHasNoErrors();
            $this->assertDatabaseMissing('opportunities', ['id' => $record->id]);
            $this->assertDatabaseHas('admin_action_logs', ['target_id' => $record->id, 'action' => 'opportunity_deleted']);
        }
    }

    public function test_delete_rechecks_current_credentials_and_stale_target_before_mutation(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->fields(), 1);
        $record = $service->archive($admin, $draft, $draft->content_version, 1, 'Archive reason');
        $page = Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->call('confirmDelete')
            ->set('reason', 'Delete reason')->set('confirmation', $record->title);
        $service->restore($admin, $record, $record->content_version, 1);
        $page->call('deletePermanently')->assertHasErrors('opportunity');
        $this->assertDatabaseHas('opportunities', ['id' => $record->id, 'status' => 'draft']);
        $admin->forceFill(['credential_version' => 2])->save();
        $page->call('deletePermanently')->assertForbidden();
        $this->assertDatabaseCount('admin_action_logs', 3);
    }

    public function test_locked_selection_cannot_be_replaced_by_client(): void
    {
        $this->administrator();
        foreach (['selectedId' => 123, 'selectedVersion' => 999, 'snapshot' => ['status' => 'archived'], 'confirmingAction' => 'delete', 'historyTargetId' => 123] as $field => $value) {
            try {
                Livewire::test(Opportunities::class)->set($field, $value);
                $this->fail('Client replaced locked '.$field);
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true, $field.' is locked');
            }
        }
        $this->assertDatabaseCount('opportunities', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
    }

    public function test_all_mutations_recheck_changed_role_or_inactive_account(): void
    {
        foreach (['publish', 'archive', 'restore', 'deletePermanently', 'save'] as $action) {
            foreach (['status' => 'inactive', 'role' => 'student'] as $field => $value) {
                $admin = $this->administrator();
                $page = Livewire::test(Opportunities::class);
                $admin->forceFill([$field => $value])->save();
                $page->call($action)->assertForbidden();
            }
        }
        $this->assertDatabaseCount('opportunities', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
    }

    public function test_invalid_published_changes_and_stale_deleted_selection_leave_history_unchanged(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->fields(), 1);
        $record = $service->publish($admin, $draft, $draft->content_version, 1);
        $page = Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)
            ->set('form.external_link', 'javascript:alert(1)')->call('save')->assertHasErrors('external_link');
        $this->assertSame('https://example.test/grant', $record->fresh()->external_link);
        $this->assertDatabaseCount('admin_action_logs', 2);
        $archived = $service->archive($admin, $record, $record->content_version, 1, 'Archive reason');
        $page->call('selectOpportunity', $record->id)->call('confirmDelete');
        $service->deletePermanently($admin, $archived, $archived->content_version, 1, 'Other administrator', $record->title);
        $page->set('reason', 'Delete reason')->set('confirmation', $record->title)->call('deletePermanently')->assertHasErrors('opportunity')
            ->call('selectOpportunity', $record->id)->assertHasErrors('opportunity')->assertSet('confirmingAction', null);
        $this->assertDatabaseCount('admin_action_logs', 4);
        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_filters_normalize_untrusted_values_bound_pages_and_never_write_content_or_history(): void
    {
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        for ($i = 1; $i <= 22; $i++) {
            $service->saveDraft($admin, array_replace($this->fields(), ['title' => sprintf('Bounded grant %02d', $i)]), 1);
        }
        $record = $service->saveDraft($admin, array_replace($this->fields(), ['title' => 'Unrelated record']), 1);
        $service->publish($admin, $record, $record->content_version, 1);
        $before = DB::table('admin_action_logs')->count();
        $page = Livewire::withQueryParams(['status' => ['bad'], 'search' => ['bad'], 'page' => '-1'])->test(Opportunities::class)
            ->assertSet('status', 'all')->assertSet('search', '')->assertSet('page', 1)
            ->set('status', 'draft')->set('search', 'Bounded grant')->call('applyFilters')
            ->assertViewHas('opportunities', fn ($rows) => $rows->count() === 20 && $rows->total() === 22 && $rows->first()->title === 'Bounded grant 22')
            ->set('page', 2)->assertViewHas('opportunities', fn ($rows) => $rows->count() === 2 && str_contains($rows->url(1), 'status=draft') && str_contains($rows->url(1), '#opportunity-results'))
            ->set('search', 'Missing')->call('applyFilters')->assertSet('page', 1)->assertSee('No opportunities on this page');
        $page->set('search', '%')->call('applyFilters')->assertViewHas('opportunities', fn ($rows) => $rows->total() === 0);
        $this->assertDatabaseCount('opportunities', 23);
        $this->assertDatabaseCount('admin_action_logs', $before);
    }
}
