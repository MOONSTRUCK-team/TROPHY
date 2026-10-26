<?php

namespace Tests\Feature;

use App\Enums\OpportunityStatus;
use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OpportunityLifecycleTest extends TestCase
{
    use DatabaseMigrations;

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
}
