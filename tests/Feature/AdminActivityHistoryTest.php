<?php

namespace Tests\Feature;

use App\Filament\Pages\ActivityHistory;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use App\Services\Opportunities\OpportunityLifecycle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class AdminActivityHistoryTest extends TestCase
{
    private array $ownedAdmins = [];

    use DatabaseMigrations, MentorshipFixtures {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('Activity history tests require trophy_testing.');
        }
        $this->migrateTestingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('admin_action_logs')->whereIn('actor_id', $this->ownedAdmins)->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator', 'name' => 'History Operator', 'email' => 'history-operator@example.test']);
        $this->ownedAdmins[] = $admin->id;
        $this->signIn($admin);

        return $admin;
    }

    private function event(User $actor, User $target, array $attributes = []): AdminActionLog
    {
        return AdminActionLog::create(array_replace(['actor_id' => $actor->id, 'target_user_id' => $target->id,
            'action' => 'mentor_approved', 'created_at' => now()], $attributes));
    }

    public function test_active_administrator_can_open_searchable_history(): void
    {
        $admin = $this->administrator();
        $this->event($admin, User::factory()->create(['name' => 'Legacy Mentor']));
        $this->get('/admin/activity-history')->assertOk()->assertSee('Activity history')->assertSee('Legacy Mentor');
    }

    public function test_mixed_legacy_and_opportunity_events_have_searchable_actor_action_target_and_exact_time(): void
    {
        $this->travelTo('2026-10-26 11:15:32 UTC');
        $admin = $this->administrator();
        $target = User::factory()->create(['name' => 'Legacy Mentor']);
        $approval = $this->event($admin, $target, ['note' => 'Hidden internal snippet']);
        $invitation = DB::table('mentor_invitations')->insertGetId(['purpose' => 'invitation', 'email' => 'invited@example.test',
            'full_name' => 'Invited Scientist', 'authorizing_admin_id' => $admin->id,
            'token_hash' => hash('sha256', 'never-render-this-token'), 'generation' => 1, 'expires_at' => now()->addDays(14)]);
        $issued = AdminActionLog::create(['actor_id' => $admin->id, 'invitation_id' => $invitation,
            'action' => 'mentor_invitation_issued', 'created_at' => now()]);
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, ['title' => 'Durable research call', 'category' => 'funding',
            'description' => 'Never project the opportunity body', 'source' => 'Consortium', 'occurs_at' => '2026-12-01',
            'external_link' => 'https://example.test'], 1);
        $service->publish($admin, $draft, 1, 1);
        $page = Livewire::test(ActivityHistory::class)->assertSee('Legacy Mentor')->assertSee('Invited Scientist')
            ->assertSee('Durable research call')->assertSee('Mentor approved')->assertSee('Opportunity published')
            ->assertSee('History Operator')->assertSee('2026-10-26 12:15:32 +01:00')
            ->assertDontSee('never-render-this-token')->assertDontSee('Never project the opportunity body')->assertDontSee('Hidden internal snippet');
        foreach (['History Operator' => 4, 'HISTORY-OPERATOR@EXAMPLE.TEST' => 4, 'Mentor approved' => 1,
            'mentor_approved' => 1, 'Legacy Mentor' => 1, 'Invited Scientist' => 1, 'Durable research call' => 2] as $search => $count) {
            $page->set('search', $search)->call('applyFilters');
            $this->assertSame($count, $page->instance()->activityCards()['entries']->total());
        }
        $page->set('search', '')->set('action', 'mentor_invitation_issued')->call('applyFilters');
        $this->assertSame([$issued->id], $page->instance()->activityCards()['entries']->pluck('id')->all());
        $page->set('search', 'no match')->call('applyFilters')->assertSee('No activity found');
        $this->assertSame('Hidden internal snippet', $approval->fresh()->note);
    }

    public function test_dates_are_inclusive_belgrade_days_with_stable_twenty_row_pages(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        $this->event($admin, $target, ['created_at' => '2026-10-24 21:59:59+00']);
        $first = $this->event($admin, $target, ['created_at' => '2026-10-24 22:00:00+00']);
        $ids = [];
        for ($i = 0; $i < 21; $i++) {
            $ids[] = $this->event($admin, $target, ['created_at' => '2026-10-25 22:59:59+00'])->id;
        }
        $this->event($admin, $target, ['created_at' => '2026-10-25 23:00:00+00']);
        $page = Livewire::test(ActivityHistory::class)->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $entries = $page->instance()->activityCards()['entries'];
        $this->assertSame(22, $entries->total());
        $this->assertSame(array_slice(array_reverse($ids), 0, 20), $entries->pluck('id')->all());
        $this->assertStringContainsString('from=2026-10-25', $entries->url(2));
        $this->assertStringContainsString('#activity-results', $entries->url(2));
        $page->set('page', 2);
        $this->assertSame([$ids[0], $first->id], $page->instance()->activityCards()['entries']->pluck('id')->all());
        $page->call('applyFilters')->assertSet('page', 1);
        $page->set('page', 99)->assertSee('No activity found')->assertSee('Return to the first page');
    }

    public function test_untrusted_url_filters_are_bounded_and_normalized(): void
    {
        $this->administrator();
        $page = Livewire::test(ActivityHistory::class)->set('search', ['bad'])->set('action', ['bad'])
            ->set('from', ['bad'])->set('to', '2026-02-30')->set('page', ['bad'])
            ->assertSet('search', '')->assertSet('action', 'all')->assertSet('from', '')->assertSet('to', '')->assertSet('page', 1);
        $page->set('search', str_repeat('x', 250))->assertSet('search', str_repeat('x', 200));
        $page->set('from', '2026-10-26')->set('to', '2026-10-25')->call('applyFilters')->assertHasErrors(['to']);
    }

    public function test_history_authorizes_guests_roles_and_fresh_status_role_and_credentials(): void
    {
        $this->get('/admin/activity-history')->assertRedirect('/admin/login');
        foreach (['student', 'startup', 'mentor'] as $role) {
            $this->signIn(User::factory()->create(['role' => $role]));
            Livewire::test(ActivityHistory::class)->assertForbidden();
            $this->get('/admin/activity-history')->assertForbidden();
        }
        foreach (['status' => 'inactive', 'role' => 'student', 'credential_version' => 2] as $field => $value) {
            $admin = $this->administrator();
            $page = Livewire::test(ActivityHistory::class);
            DB::table('users')->where('id', $admin->id)->update([$field => $value]);
            $page->call('applyFilters')->assertForbidden();
            $response = $this->get('/admin/activity-history');
            $field === 'credential_version' ? $response->assertRedirect('/login') : $response->assertForbidden();
            // Keep the unique operator identity available for the next scenario.
            DB::table('users')->where('id', $admin->id)->update(['email' => 'former-'.$admin->id.'@example.test']);
        }
    }

    public function test_private_event_details_distinguish_reasons_notes_and_mentor_explanations(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        $reason = $this->event($admin, $target, ['action' => 'account_deactivated', 'note' => 'PRIVATE REASON']);
        $routine = $this->event($admin, $target, ['note' => '<script>PRIVATE NOTE</script>', 'mentor_message' => 'Explanation shared with mentor']);
        $page = Livewire::test(ActivityHistory::class)->assertSee('Activity Mentor approved')
            ->assertDontSee('PRIVATE REASON')->assertDontSee('PRIVATE NOTE')->assertDontSee('Explanation shared with mentor');
        $page->call('selectEvent', $reason->id)->assertSee('Internal reason (administrators only)')->assertSee('PRIVATE REASON')
            ->assertDontSee('Optional internal note')->assertDontSee('PRIVATE NOTE');
        $page->call('selectEvent', $routine->id)->assertSee('Optional internal note (administrators only)')
            ->assertSee('<script>PRIVATE NOTE</script>')->assertDontSee('<script>PRIVATE NOTE</script>', false)
            ->assertSee('Mentor-facing explanation')->assertSee('Explanation shared with mentor')->assertDontSee('PRIVATE REASON');
        $this->assertSame(['note' => '<script>PRIVATE NOTE</script>', 'mentor_message' => 'Explanation shared with mentor'],
            $routine->fresh()->only(['note', 'mentor_message']));
        $page->call('closeEvent')->assertDontSee('PRIVATE NOTE');
        DB::table('users')->where('id', $admin->id)->update(['credential_version' => 2]);
        $page->call('selectEvent', $reason->id)->assertForbidden()->assertDontSee('PRIVATE REASON');
    }

    public function test_cards_toggle_switch_and_reset_without_writes_or_eager_private_hydration(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        $first = $this->event($admin, $target, ['note' => 'FIRST PRIVATE NOTE']);
        $second = $this->event($admin, $target, ['note' => 'SECOND PRIVATE NOTE']);
        $before = DB::table('admin_action_logs')->orderBy('id')->get()->toJson();
        $page = Livewire::test(ActivityHistory::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $cards = $page->instance()->activityCards();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();
        $this->assertSame(['entries', 'selected'], array_keys($cards));
        $this->assertNull($cards['selected']);
        $this->assertSame(['id', 'actor', 'actor_email', 'action', 'target', 'time', 'datetime'], array_keys($cards['entries']->first()));
        $this->assertStringNotContainsString('"note"', $queries);
        $this->assertStringNotContainsString('"target_snapshot"', $queries);
        $page->call('selectEvent', $first->id)->assertSet('selectedId', $first->id)
            ->assertSee('FIRST PRIVATE NOTE')->assertDontSee('SECOND PRIVATE NOTE');
        $page->call('selectEvent', $first->id)->assertSet('selectedId', null)->assertDontSee('FIRST PRIVATE NOTE');
        $page->call('selectEvent', $first->id)->call('selectEvent', $second->id)->assertSet('selectedId', $second->id)
            ->assertSee('SECOND PRIVATE NOTE')->assertDontSee('FIRST PRIVATE NOTE');
        $page->call('closeEvent')->assertSet('selectedId', null)->assertDontSee('SECOND PRIVATE NOTE')
            ->assertDispatched('activity-focus', id: 'activity-event-'.$second->id);
        $page->call('selectEvent', $second->id)->set('search', 'missing actor')->call('applyFilters')
            ->assertSet('selectedId', null)->assertSet('page', 1)->assertSee('No activity found');
        $this->assertSame($before, DB::table('admin_action_logs')->orderBy('id')->get()->toJson());
    }

    public function test_hard_deleted_identity_is_exact_searchable_and_details_allowlist_retained_facts(): void
    {
        $this->freezeTime();
        $admin = $this->administrator();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, ['title' => 'Exact %_ retained <title>', 'category' => 'program',
            'description' => 'PRIVATE BODY', 'source' => 'Retained Consortium', 'occurs_at' => '2026-12-01T11:00:00Z',
            'external_link' => 'https://example.test'], 1, note: 'Routine draft note');
        $live = Livewire::test(ActivityHistory::class)->assertSee('Opportunity: '.$draft->title);
        $archived = $service->archive($admin, $draft, 1, 1, 'PRIVATE ARCHIVE REASON');
        $service->deletePermanently($admin, $archived, 2, 1, 'PRIVATE DELETE REASON', $draft->title);
        $deleted = AdminActionLog::where('action', 'opportunity_deleted')->sole();
        $before = DB::table('admin_action_logs')->orderBy('id')->get()->toJson();
        $page = Livewire::test(ActivityHistory::class)->set('search', '%_')->call('applyFilters')
            ->assertSee('Deleted opportunity: '.$draft->title)->assertDontSee('PRIVATE DELETE REASON');
        $this->assertSame(3, $page->instance()->activityCards()['entries']->total());
        foreach ($page->instance()->activityCards()['entries'] as $entry) {
            $this->assertSame('Deleted opportunity: '.$draft->title, $entry['target']);
        }
        $page->call('selectEvent', $deleted->id)->assertSee('PRIVATE DELETE REASON')->assertSee('Retained Consortium')
            ->assertSee('program')->assertSee('2026-12-01T11:00:00.000000Z')->assertDontSee('PRIVATE BODY')->assertDontSee('PRIVATE ARCHIVE REASON');
        $this->assertSame(['id', 'title', 'source', 'category', 'occurs_at', 'published_at'], array_keys($page->instance()->activityCards()['selected']['snapshot']));
        $this->assertNull($draft->fresh());
        $this->assertSame($before, DB::table('admin_action_logs')->orderBy('id')->get()->toJson());
        foreach (AdminActionLog::all() as $event) {
            foreach ([fn () => $event->update(['note' => 'rewrite']), fn () => $event->delete()] as $operation) {
                try {
                    $operation();
                    $this->fail('Audit mutation accepted');
                } catch (\LogicException $exception) {
                    $this->assertSame('Audit records are immutable.', $exception->getMessage());
                }
            }
        }
        $this->assertSame($before, DB::table('admin_action_logs')->orderBy('id')->get()->toJson());
        foreach (['save', 'delete', 'update', 'archive', 'restore', 'deactivate'] as $method) {
            $this->assertFalse(method_exists(ActivityHistory::class, $method));
        }
    }

    public function test_details_authorization_precedes_private_hydration_and_selection_is_locked(): void
    {
        $admin = $this->administrator();
        $event = $this->event($admin, User::factory()->create(), ['note' => 'SECRET']);
        $page = Livewire::test(ActivityHistory::class)->call('selectEvent', $event->id);
        try {
            $page->set('selectedId', $event->id + 1);
            $this->fail('Selected identity is writable');
        } catch (CannotUpdateLockedPropertyException) {
            $this->assertTrue(true);
        }
        $page = Livewire::test(ActivityHistory::class);
        $cardsPage = Livewire::test(ActivityHistory::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        DB::table('users')->where('id', $admin->id)->update(['role' => 'student']);
        $page->call('selectEvent', $event->id)->assertForbidden();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();
        $this->assertStringNotContainsString('"note"', $queries);
        $this->assertStringNotContainsString('"target_snapshot"', $queries);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $cardsPage->call('activityCards')->assertForbidden();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();
        $this->assertStringNotContainsString('"note"', $queries);
        $this->assertStringNotContainsString('"target_snapshot"', $queries);
    }

    public function test_every_lifecycle_and_moderation_action_is_attributable_and_searchable_once_per_command(): void
    {
        $this->travelTo(now()->startOfSecond());
        $admin = $this->administrator();
        $target = User::factory()->create(['name' => 'Moderated Member']);
        $moderation = app(ManageAccountStatus::class);
        $moderation->deactivate($admin, $target, 1, 'REASON NEVER SEARCHED');
        $moderation->restore($admin, $target, 1);
        $service = app(OpportunityLifecycle::class);
        $data = ['title' => 'Historical grant', 'category' => 'funding', 'description' => 'Description excluded',
            'source' => 'Consortium', 'occurs_at' => '2026-12-01', 'external_link' => 'https://example.test'];
        $draft = $service->saveDraft($admin, $data, 1);
        $published = $service->publish($admin, $draft, 1, 1, 'NOTE NEVER SEARCHED');
        $edited = $service->savePublished($admin, $published, array_replace($data, ['title' => 'Renamed grant']), 2, 1);
        $archived = $service->archive($admin, $edited, 3, 1, 'Archive reason');
        $restored = $service->restore($admin, $archived, 4, 1);
        $archived = $service->archive($admin, $restored, 5, 1, 'Second archive');
        $service->deletePermanently($admin, $archived, 6, 1, 'Delete reason', $archived->title);
        $expected = ['account_deactivated' => 1, 'account_restored' => 1, 'opportunity_created' => 1,
            'opportunity_published' => 1, 'opportunity_updated' => 1, 'opportunity_archived' => 2,
            'opportunity_restored' => 1, 'opportunity_deleted' => 1];
        $this->assertSame(9, AdminActionLog::count());
        $page = Livewire::test(ActivityHistory::class);
        foreach ($expected as $action => $count) {
            $events = AdminActionLog::where('action', $action)->get();
            $this->assertCount($count, $events);
            foreach ($events as $event) {
                $this->assertSame($admin->id, $event->actor_id);
                $this->assertSame($admin->id, $event->performed_by);
                $this->assertTrue($event->created_at->equalTo(now()));
            }
            $page->set('search', ucfirst(str_replace('_', ' ', $action)))->call('applyFilters');
            $this->assertSame($count, $page->instance()->activityCards()['entries']->total());
        }
        $page->set('search', 'Historical grant')->call('applyFilters');
        $this->assertSame(2, $page->instance()->activityCards()['entries']->total());
        $page->set('search', 'Renamed grant')->call('applyFilters');
        $this->assertSame(5, $page->instance()->activityCards()['entries']->total());
        foreach (['REASON NEVER SEARCHED', 'NOTE NEVER SEARCHED', 'Description excluded'] as $private) {
            $page->set('search', $private)->call('applyFilters')->assertSee('No activity found');
        }
        $this->assertSame(9, AdminActionLog::count());
    }
}
