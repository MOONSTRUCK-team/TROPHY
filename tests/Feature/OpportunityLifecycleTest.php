<?php

namespace Tests\Feature;

use App\Enums\OpportunityStatus;
use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OpportunityLifecycleTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('Opportunity tests require trophy_testing before any migration.');
        }
        $this->migrateTestingDatabase();
    }

    private array $ownedAdmins = [];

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

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'administrator'])->save();
        $this->ownedAdmins[] = $admin->id;
        $this->actingAs($admin);

        return $admin;
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['title' => 'Research funding', 'category' => 'funding',
            'description' => '<b>Plain text</b> opportunity', 'source' => 'Consortium',
            'occurs_at' => '2026-11-20T12:30:00+01:00', 'external_link' => 'https://example.test/call'], $overrides);
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation rejection for '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_opportunities_have_durable_lifecycle_and_activity_storage(): void
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasTable('opportunities'), 'Opportunities must have persisted lifecycle storage.');
        $this->assertTrue(Schema::hasColumns('opportunities', ['status', 'occurs_at', 'published_at', 'archived_from_status', 'content_version']));
        $this->assertTrue(Schema::hasColumns('admin_action_logs', ['target_type', 'target_id', 'target_label', 'target_snapshot']));
    }

    public function test_direct_creation_publishes_atomically_at_the_validated_belgrade_day(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $this->assertTrue(method_exists($service, 'createPublished'), 'Published creation must be one lifecycle command.');
        foreach (['2026-02-30', '2026-12-01T12:00', 'tomorrow', '', ['2026-12-01']] as $date) {
            $this->invalid(fn () => $service->createPublished($admin, $this->data(['occurs_at' => $date]), 1), 'occurs_at');
        }
        $this->assertSame(0, Opportunity::count());
        $record = $service->createPublished($admin, $this->data(['occurs_at' => '2026-12-01']), 1, ' Publish immediately ');
        $this->assertSame(OpportunityStatus::Published, $record->status);
        $this->assertNotNull($record->published_at);
        $this->assertSame('2026-11-30 23:00:00', $record->occurs_at->utc()->format('Y-m-d H:i:s'));
        $events = AdminActionLog::where('target_id', $record->id)->orderBy('id')->get();
        $this->assertSame(['opportunity_created', 'opportunity_published'], $events->pluck('action')->all());
        $this->assertSame(['published', 'published'], $events->pluck('target_snapshot.status')->all());
        $this->assertSame(['Publish immediately', 'Publish immediately'], $events->pluck('note')->all());
        Event::listen('eloquent.creating: '.AdminActionLog::class, function ($event) {
            if ($event->action === 'opportunity_published') {
                throw new \RuntimeException('Publication audit unavailable');
            }
        });
        try {
            $service->createPublished($admin, $this->data(['occurs_at' => '2026-12-02']), 1);
            $this->fail('Expected publication audit rollback.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Publication audit unavailable', $exception->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.AdminActionLog::class);
        }
        $this->assertSame(1, Opportunity::count());
        $this->assertSame(2, AdminActionLog::count());
    }

    public function test_complete_private_draft_publishes_explicitly_and_published_edits_retain_first_publication(): void
    {
        $this->freezeTime();
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(['status' => 'published', 'created_by' => 999]), 1, note: '  Initial note  ');
        $this->assertSame(OpportunityStatus::Draft, $draft->status);
        $this->assertNull($draft->published_at);
        $this->assertSame($admin->id, $draft->created_by);
        $this->assertSame('2026-11-20 11:30:00', $draft->occurs_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('<b>Plain text</b> opportunity', $draft->description);
        $this->assertSame('Initial note', AdminActionLog::sole()->note);
        $draft = $service->saveDraft($admin, $this->data(['title' => 'Updated draft']), 1, $draft, 1);
        $this->assertSame(2, $draft->content_version);
        $this->assertSame(OpportunityStatus::Draft, $draft->status);
        $published = $service->publish($admin, $draft, 2, 1, ' Publish note ');
        $first = $published->published_at;
        $this->assertTrue($first->equalTo(now()));
        $this->assertSame(OpportunityStatus::Published, $published->status);
        $this->travel(1)->hour();
        $edited = $service->savePublished($admin, $published, $this->data(['title' => 'Visible edit', 'published_at' => now()]), 3, 1);
        $this->assertSame(OpportunityStatus::Published, $edited->status);
        $this->assertSame('Visible edit', $edited->fresh()->title);
        $this->assertTrue($first->equalTo($edited->published_at));
        $this->assertSame(4, $edited->content_version);
        $this->assertSame(['opportunity_created', 'opportunity_draft_saved', 'opportunity_published', 'opportunity_updated'], AdminActionLog::orderBy('id')->pluck('action')->all());
        foreach (AdminActionLog::all() as $record) {
            $this->assertSame($admin->id, $record->actor_id);
            $this->assertSame($admin->id, $record->performed_by);
            $this->assertSame($draft->id, $record->target_id);
            $this->assertNotNull($record->created_at);
            $this->assertSame(1, AdminActionLog::where('action', $record->action)->count());
        }
        $event = AdminActionLog::orderByDesc('id')->first();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($edited->id, $event->target_id);
        $this->assertSame('published', $event->target_snapshot['status']);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $event->created_at->format('Y-m-d H:i:s'));
        $this->invalid(fn () => $service->publish($admin, $edited, 4, 1), 'opportunity');
        $this->invalid(fn () => $service->savePublished($admin, $published, $this->data(), 3, 1), 'opportunity');
        $this->assertSame(4, AdminActionLog::count());
    }

    public function test_invalid_mandatory_fields_bounds_links_and_notes_leave_no_content_or_activity(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        foreach (['title', 'category', 'description', 'source', 'occurs_at', 'external_link'] as $field) {
            $this->invalid(fn () => $service->saveDraft($admin, $this->data([$field => '   ']), 1), $field);
        }
        foreach (['title' => str_repeat('a', 201), 'category' => 'other', 'description' => str_repeat('a', 10001),
            'source' => str_repeat('a', 256), 'occurs_at' => 'not-a-date', 'external_link' => 'https://example.test/'.str_repeat('a', 2048)] as $field => $value) {
            $this->invalid(fn () => $service->saveDraft($admin, $this->data([$field => $value]), 1), $field);
        }
        foreach (['javascript:alert(1)', 'data:text/html,test', 'ftp://example.test/file', '//example.test'] as $url) {
            $this->invalid(fn () => $service->saveDraft($admin, $this->data(['external_link' => $url]), 1), 'external_link');
        }
        $this->invalid(fn () => $service->saveDraft($admin, $this->data(), 1, note: str_repeat('a', 1001)), 'note');
        $this->assertSame(0, Opportunity::count());
        $this->assertSame(0, AdminActionLog::count());
        foreach (['funding', 'event', 'program'] as $category) {
            $this->assertSame($category, $service->saveDraft($admin, $this->data(['category' => $category, 'external_link' => 'http://example.test']), 1)->category);
        }
    }

    public function test_every_initial_command_freshly_authorizes_actor_status_role_credentials_and_identity(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(), 1);
        $published = $service->publish($admin, $service->saveDraft($admin, $this->data(), 1), 1, 1);
        foreach ([['status' => 'inactive'], ['role' => 'student'], ['credential_version' => 2], []] as $changes) {
            DB::table('users')->where('id', $admin->id)->update(['status' => 'active', 'role' => 'administrator', 'credential_version' => 1]);
            DB::table('users')->where('id', $admin->id)->update($changes ?: ['status' => 'active']);
            if ($changes === []) {
                $this->actingAs(User::factory()->create());
            } else {
                $this->actingAs($admin);
            }
            foreach ([fn () => $service->saveDraft($admin, $this->data(), 1),
                fn () => $service->saveDraft($admin, $this->data(), 1, $draft, 1),
                fn () => $service->publish($admin, $draft, 1, 1),
                fn () => $service->savePublished($admin, $published, $this->data(), 2, 1)] as $operation) {
                try {
                    $operation();
                    $this->fail('Expected forbidden lifecycle command.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
            $this->assertSame(2, Opportunity::count());
            $this->assertSame(3, AdminActionLog::count());
        }
    }

    public function test_failed_audit_insert_rolls_back_both_draft_creation_and_publication(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(), 1);
        Event::listen('eloquent.creating: '.AdminActionLog::class, fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            foreach ([fn () => $service->saveDraft($admin, $this->data(), 1), fn () => $service->publish($admin, $draft, 1, 1)] as $operation) {
                try {
                    $operation();
                    $this->fail('Expected audit failure.');
                } catch (\RuntimeException $exception) {
                    $this->assertSame('Audit unavailable', $exception->getMessage());
                }
            }
        } finally {
            Event::forget('eloquent.creating: '.AdminActionLog::class);
        }
        $this->assertSame(1, Opportunity::count());
        $this->assertSame(OpportunityStatus::Draft, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->published_at);
        $this->assertSame(1, AdminActionLog::count());
    }

    public function test_legacy_user_recovery_review_and_invitation_subjects_remain_valid_and_audit_is_immutable(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        foreach (['account_deactivated', 'recovery_issued', 'mentor_approved'] as $action) {
            $log = AdminActionLog::create(['actor_id' => $admin->id, 'target_user_id' => $target->id, 'action' => $action]);
            $this->assertSame($target->id, $log->fresh()->target_user_id);
        }
        $invitation = DB::table('mentor_invitations')->insertGetId(['purpose' => 'invitation', 'email' => 'invite@example.test',
            'full_name' => 'Invited Mentor', 'authorizing_admin_id' => $admin->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDays(14)]);
        $event = AdminActionLog::create(['actor_id' => $admin->id, 'invitation_id' => $invitation, 'action' => 'mentor_invited']);
        $this->assertSame($invitation, $event->fresh()->invitation_id);
        foreach ([fn () => $event->update(['note' => 'rewrite']), fn () => $event->delete()] as $operation) {
            try {
                $operation();
                $this->fail('Audit must be immutable.');
            } catch (\LogicException $exception) {
                $this->assertSame('Audit records are immutable.', $exception->getMessage());
            }
        }
        $this->assertSame(4, AdminActionLog::count());
    }

    public function test_additive_migration_preserves_preexisting_account_recovery_review_and_invitation_rows(): void
    {
        $migration = require database_path('migrations/2026_10_26_090000_create_opportunities_and_extend_admin_action_logs.php');
        $reviewMigration = require database_path('migrations/2026_11_23_090000_add_opportunity_review_and_administrator_institution.php');
        $reviewMigration->down();
        $migration->down();
        $admin = $this->admin();
        $target = User::factory()->create();
        $issuance = DB::table('admin_action_logs')->insertGetId(['actor_id' => $admin->id, 'target_user_id' => $target->id, 'action' => 'recovery_issued']);
        DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'target_user_id' => $target->id, 'action' => 'recovery_redeemed', 'issuance_id' => $issuance]);
        DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'target_user_id' => $target->id, 'action' => 'mentor_approved', 'reviewed_content_version' => 7]);
        $invitation = DB::table('mentor_invitations')->insertGetId(['purpose' => 'invitation', 'email' => 'historic@example.test',
            'full_name' => 'Historic Mentor', 'authorizing_admin_id' => $admin->id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addDays(14)]);
        DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'invitation_id' => $invitation, 'action' => 'mentor_invited']);
        $before = DB::table('admin_action_logs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $migration->up();
        (require database_path('migrations/2026_11_05_110000_add_start_date_to_opportunities.php'))->up();
        $reviewMigration->up();
        foreach ($before as $row) {
            $this->assertEquals($row, array_intersect_key((array) DB::table('admin_action_logs')->find($row['id']), $row));
        }
        $this->assertSame(4, AdminActionLog::count());
        $this->assertSame($issuance, AdminActionLog::where('action', 'recovery_redeemed')->sole()->issuance_id);
    }

    public function test_database_rejects_malformed_lifecycle_states_and_incomplete_durable_subjects(): void
    {
        $admin = $this->admin();
        $draft = app(OpportunityLifecycle::class)->saveDraft($admin, $this->data(), 1);
        foreach ([['status' => 'scheduled'], ['category' => 'invalid'], ['content_version' => 0],
            ['status' => 'published'], ['status' => 'archived'], ['archived_from_status' => 'published']] as $changes) {
            try {
                DB::transaction(fn () => DB::table('opportunities')->where('id', $draft->id)->update($changes));
                $this->fail('Expected database lifecycle constraint.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->errorInfo[0]);
            }
        }
        foreach ([[], ['target_type' => 'opportunity'], ['target_type' => 'opportunity', 'target_id' => 1, 'target_label' => 'Target'],
            ['target_type' => 'other', 'target_id' => 1, 'target_label' => 'Target', 'target_snapshot' => '{}'],
            ['target_type' => 'opportunity', 'target_id' => 0, 'target_label' => 'Target', 'target_snapshot' => '{}'],
            ['target_type' => 'opportunity', 'target_id' => 1, 'target_label' => ' ', 'target_snapshot' => '{}']] as $subject) {
            try {
                DB::transaction(fn () => DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'action' => 'opportunity_deleted'] + $subject));
                $this->fail('Expected database subject constraint.');
            } catch (QueryException $exception) {
                $this->assertSame('23514', $exception->errorInfo[0]);
            }
        }
        $this->assertSame(OpportunityStatus::Draft, $draft->fresh()->status);
        $this->assertSame(1, AdminActionLog::count());
    }

    public function test_archive_transition_is_available_to_remove_content_reversibly(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(), 1);
        $this->assertIsCallable([$service, 'archive'], 'An administrator must be able to archive persisted content.');
        $archived = $service->archive($admin, $draft, 1, 1, '  No longer relevant  ');
        $this->assertSame(OpportunityStatus::Archived, $archived->fresh()->status);
        $this->assertSame('draft', $archived->archived_from_status);
        $this->assertSame('No longer relevant', $archived->archive_reason);
        $this->assertSame($admin->id, $archived->archived_by);
        $this->assertNotNull($archived->archived_at);
        $this->assertSame('No longer relevant', AdminActionLog::orderByDesc('id')->first()->note);
    }

    public function test_restore_preserves_draft_and_published_origins_and_rejects_repeated_commands(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        foreach ([false, true] as $publish) {
            $draft = $service->saveDraft($admin, $this->data(), 1);
            $original = $publish ? $service->publish($admin, $draft, 1, 1) : $draft;
            $firstPublished = $original->published_at;
            $archived = $service->archive($admin, $original, $original->content_version, 1, 'Archive reason');
            $this->invalid(fn () => $service->archive($admin, $archived, $archived->content_version, 1, 'Again'), 'opportunity');
            $this->invalid(fn () => $service->publish($admin, $archived, $archived->content_version, 1), 'opportunity');
            $this->invalid(fn () => $service->saveDraft($admin, $this->data(), 1, $archived, $archived->content_version), 'opportunity');
            $this->invalid(fn () => $service->savePublished($admin, $archived, $this->data(), $archived->content_version, 1), 'opportunity');
            $restored = $service->restore($admin, $archived, $archived->content_version, 1, ' Back in service ');
            $this->assertSame($original->status, $restored->fresh()->status);
            $this->assertSame($firstPublished?->toISOString(), $restored->published_at?->toISOString());
            $this->assertNull($restored->archived_at);
            $this->assertNull($restored->archived_from_status);
            $this->assertNull($restored->archived_by);
            $this->assertNull($restored->archive_reason);
            $events = AdminActionLog::count();
            $this->invalid(fn () => $service->restore($admin, $restored, $restored->content_version, 1), 'opportunity');
            $this->invalid(fn () => $service->restore($admin, $archived, $archived->content_version, 1), 'opportunity');
            $this->assertSame($events, AdminActionLog::count());
            $event = AdminActionLog::orderByDesc('id')->first();
            $this->assertSame('opportunity_restored', $event->action);
            $this->assertSame('Back in service', $event->note);
            $this->assertSame($admin->id, $event->actor_id);
            $this->assertSame($original->id, $event->target_id);
            $this->assertNotNull($event->created_at);
            $this->assertSame(1, AdminActionLog::where('target_id', $original->id)->where('action', 'opportunity_archived')->count());
            $this->assertSame(1, AdminActionLog::where('target_id', $original->id)->where('action', 'opportunity_restored')->count());
        }
    }

    public function test_delete_requires_new_reason_and_exact_title_and_retains_immutable_snapshot(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(), 1);
        $published = $service->publish($admin, $draft, 1, 1);
        foreach ([' ', str_repeat('a', 2001)] as $reason) {
            $this->invalid(fn () => $service->archive($admin, $published, 2, 1, $reason), 'reason');
        }
        $archived = $service->archive($admin, $published, 2, 1, 'Archive reason');
        $count = AdminActionLog::count();
        foreach ([' ', str_repeat('a', 2001)] as $reason) {
            $this->invalid(fn () => $service->deletePermanently($admin, $archived, 3, 1, $reason, $archived->title), 'reason');
        }
        foreach (['', 'research funding', 'Research funding ', 'Some other title'] as $confirmation) {
            $this->invalid(fn () => $service->deletePermanently($admin, $archived, 3, 1, 'Delete reason', $confirmation), 'confirmation');
        }
        $this->assertSame($count, AdminActionLog::count());
        $service->deletePermanently($admin, $archived, 3, 1, '  Delete reason  ', $archived->title);
        $this->assertNull($archived->fresh());
        $event = AdminActionLog::where('action', 'opportunity_deleted')->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($archived->id, $event->target_id);
        $this->assertSame($archived->title, $event->target_label);
        $this->assertSame('Delete reason', $event->note);
        $this->assertSame('archived', $event->target_snapshot['status']);
        $this->assertSame('published', $event->target_snapshot['archived_from_status']);
        $this->assertSame('Consortium', $event->target_snapshot['source']);
        $this->assertSame('funding', $event->target_snapshot['category']);
        $this->assertSame($archived->occurs_at->toISOString(), $event->target_snapshot['occurs_at']);
        $this->assertNotNull($event->created_at);
        $this->invalid(fn () => $service->deletePermanently($admin, $archived, 3, 1, 'Retry reason', $archived->title), 'opportunity');
        $this->assertSame(1, AdminActionLog::where('action', 'opportunity_deleted')->count());
        foreach ([fn () => $event->update(['target_label' => 'rewrite']), fn () => $event->delete()] as $operation) {
            try {
                $operation();
                $this->fail('Deleted subject history must be immutable.');
            } catch (\LogicException $exception) {
                $this->assertSame('Audit records are immutable.', $exception->getMessage());
            }
        }
    }

    public function test_archive_restore_delete_fresh_auth_notes_and_audit_failures_are_atomic(): void
    {
        $admin = $this->admin();
        $service = app(OpportunityLifecycle::class);
        $draft = $service->saveDraft($admin, $this->data(), 1);
        $archived = $service->archive($admin, $service->saveDraft($admin, $this->data(), 1), 1, 1, 'Archive');
        $operations = [fn (int $version) => $service->archive($admin, $draft, 1, $version, 'Archive'),
            fn (int $version) => $service->restore($admin, $archived, 2, $version),
            fn (int $version) => $service->deletePermanently($admin, $archived, 2, $version, 'Delete', $archived->title)];
        foreach ([['status' => 'inactive'], ['role' => 'student'], ['credential_version' => 2], []] as $changes) {
            DB::table('users')->where('id', $admin->id)->update(['status' => 'active', 'role' => 'administrator', 'credential_version' => 1]);
            DB::table('users')->where('id', $admin->id)->update($changes ?: ['status' => 'active']);
            $this->actingAs($changes === [] ? User::factory()->create() : $admin);
            foreach ($operations as $operation) {
                try {
                    $operation(1);
                    $this->fail('Expected forbidden transition.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }
        DB::table('users')->where('id', $admin->id)->update(['credential_version' => 1]);
        $this->actingAs($admin);
        $this->invalid(fn () => $service->restore($admin, $archived, 2, 1, str_repeat('a', 1001)), 'note');
        Event::listen('eloquent.creating: '.AdminActionLog::class, fn () => throw new \RuntimeException('Audit unavailable'));
        try {
            foreach ($operations as $operation) {
                try {
                    $operation(1);
                    $this->fail('Expected audit failure.');
                } catch (\RuntimeException $exception) {
                    $this->assertSame('Audit unavailable', $exception->getMessage());
                }
            }
        } finally {
            Event::forget('eloquent.creating: '.AdminActionLog::class);
        }
        $this->assertSame(OpportunityStatus::Draft, $draft->fresh()->status);
        $this->assertSame(OpportunityStatus::Archived, $archived->fresh()->status);
        $this->assertSame(3, AdminActionLog::count());
        Event::listen('eloquent.deleting: '.Opportunity::class, fn () => throw new \RuntimeException('Delete failed'));
        try {
            $service->deletePermanently($admin, $archived, 2, 1, 'Delete', $archived->title);
            $this->fail('Expected deletion failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Delete failed', $exception->getMessage());
        } finally {
            Event::forget('eloquent.deleting: '.Opportunity::class);
        }
        $this->assertNotNull($archived->fresh());
        $this->assertSame(3, AdminActionLog::count());
    }

    private function race(Opportunity $opportunity, array $actors, array $operations): array
    {
        $this->assertSame(0, DB::transactionLevel(), 'Race fixtures must be committed.');
        $file = tempnam(sys_get_temp_dir(), 'trophy-opportunity-race-');
        chmod($file, 0600);
        file_put_contents($file, json_encode(['opportunity_id' => $opportunity->id, 'expected_version' => $opportunity->content_version,
            'title' => $opportunity->title, 'actors' => $actors, 'operations' => $operations], JSON_THROW_ON_ERROR));
        $workers = [];
        try {
            foreach ([1, 2] as $index) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/opportunity-race-worker.php'), $file, (string) $index], base_path(),
                    ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'trophy_testing', 'DB_URL' => '',
                        'APP_CONFIG_CACHE' => $file.'.config', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (! is_file($file.'.ready1') || ! is_file($file.'.ready2')) {
                foreach ($workers as $worker) {
                    $worker->checkTimeout();
                    $this->assertTrue($worker->isRunning(), 'Owned worker stopped: '.$worker->getOutput().$worker->getErrorOutput());
                }
                $this->assertLessThan($deadline, microtime(true), 'Race ready timeout.');
                usleep(10000);
            }
            file_put_contents($file.'.go', 'go');
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), 'Owned worker failed: '.$worker->getOutput().$worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            foreach ([$file, $file.'.ready1', $file.'.ready2', $file.'.go'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_parallel_publish_archive_restore_and_delete_commit_one_transition_and_event(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $this->actingAs($admin);
        $service = app(OpportunityLifecycle::class);
        foreach ([['publish', 'publish'], ['archive', 'archive'], ['publish', 'archive'], ['restore', 'restore'], ['delete', 'delete'], ['restore', 'delete']] as $operations) {
            $opportunity = $service->saveDraft($admin, $this->data(), 1);
            if (in_array('restore', $operations, true) || in_array('delete', $operations, true)) {
                $opportunity = $service->publish($admin, $opportunity, 1, 1);
                $opportunity = $service->archive($admin, $opportunity, 2, 1, 'Prepare race');
            }
            $events = AdminActionLog::where('target_id', $opportunity->id)->count();
            $results = $this->race($opportunity, [$admin->id, $other->id], $operations);
            $this->assertSame(['denied', 'success'], collect($results)->pluck('outcome')->sort()->values()->all());
            $this->assertSame($events + 1, AdminActionLog::where('target_id', $opportunity->id)->count());
            $winner = collect($results)->firstWhere('outcome', 'success');
            $event = AdminActionLog::where('target_id', $opportunity->id)->orderByDesc('id')->first();
            $this->assertSame($winner['action'], $event->action);
            if ($winner['action'] === 'opportunity_deleted') {
                $this->assertNull($opportunity->fresh());
            } else {
                $this->assertSame($opportunity->content_version + 1, $opportunity->fresh()->content_version);
                $this->assertSame($event->target_snapshot['status'], $opportunity->fresh()->status->value);
            }
        }
    }
}
