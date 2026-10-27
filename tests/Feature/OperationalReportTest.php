<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Opportunities\OpportunityLifecycle;
use App\Services\Profiles\ProfileCompleteness;
use App\Services\Reporting\OperationalReport;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class OperationalReportTest extends TestCase
{
    private array $ownedAdmins = [];

    use DatabaseMigrations, MentorshipFixtures {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('Report tests require trophy_testing.');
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
            // Owned test events must be removed before the deliberately lossless rollback guard.
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('admin_action_logs')->whereIn('actor_id', $this->ownedAdmins)->delete();
            }
        } finally {
            Carbon::setTestNow();
            parent::tearDown();
        }
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator', 'created_at' => '2025-01-01']);
        $this->ownedAdmins[] = $admin->id;
        $this->signIn($admin);

        return $admin;
    }

    private function value(array $summary, string $section, string $metric, string $group): mixed
    {
        return collect($summary['rows'])->first(fn ($row) => $row['section'] === $section && $row['metric'] === $metric && $row['group'] === $group)['value'];
    }

    private function csv(Reports $page): array
    {
        ob_start();
        $page->exportCsv()->sendContent();
        $raw = ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $raw);
        $this->assertStringContainsString("\r\n", $raw);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, substr($raw, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    public function test_users_count_each_role_and_enabled_state_within_registration_dates(): void
    {
        $admin = $this->administrator();
        $roles = ['student' => 'Student', 'startup' => 'Startup', 'mentor' => 'Mentor', 'administrator' => 'Administrator'];
        foreach ($roles as $role => $label) {
            foreach (['active', 'inactive', 'suspended', 'invited'] as $status) {
                User::factory()->create(['role' => $role, 'status' => $status, 'created_at' => '2026-10-25 12:00:00']);
            }
            User::factory()->create(['role' => $role, 'status' => 'active', 'created_at' => '2026-10-26 12:00:00']);
        }
        $summary = app(OperationalReport::class)->summarize($admin, 1, 'users', '2026-10-25', '2026-10-25');
        foreach ($roles as $label) {
            $this->assertSame(4, $this->value($summary, 'Accounts by role', 'Registered', $label));
            $this->assertSame(1, $this->value($summary, 'Accounts by role', 'Currently enabled', $label));
        }
        $this->assertSame(16, $this->value($summary, 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(4, $this->value($summary, 'Accounts', 'Currently enabled', 'All roles'));
    }

    public function test_onboarding_uses_account_and_original_issuance_cohorts_with_independent_transport(): void
    {
        Carbon::setTestNow('2026-10-27 12:00:00 UTC');
        $admin = $this->administrator();
        $mentor = $this->requestMentor(['joining_path' => 'invitation', 'approval_status' => 'changes_requested']);
        DB::table('users')->where('id', $mentor->user_id)->update(['created_at' => '2026-10-25 12:00:00']);
        foreach (['accepted', 'cancelled', 'expired', 'open', 'outside', 'activation'] as $index => $state) {
            $id = DB::table('mentor_invitations')->insertGetId([
                'purpose' => $state === 'activation' ? 'activation' : 'invitation',
                'email' => $state.'@example.test', 'full_name' => 'PRIVATE INVITATION CANARY',
                'internal_notes' => 'PRIVATE INVITATION NOTES', 'authorizing_admin_id' => $admin->id,
                'token_hash' => hash('sha256', $state), 'generation' => 3,
                'created_at' => $state === 'outside' ? '2026-10-24 21:59:59' : '2026-10-25 12:00:00',
                'updated_at' => now(), 'expires_at' => in_array($state, ['accepted', 'cancelled', 'expired']) ? now() : now()->addDay(),
                'accepted_at' => $state === 'accepted' ? now() : null,
                'activated_at' => $state === 'activation' ? now() : null,
                'cancelled_at' => in_array($state, ['accepted', 'cancelled']) ? now() : null,
            ]);
            foreach (['queued', 'submitted', 'failed', 'cancelled'] as $generation => $status) {
                DB::table('mentor_mail_attempts')->insert([
                    'id' => (string) Str::uuid(), 'invitation_id' => $id,
                    'event_type' => $state === 'activation' ? 'activation' : 'invitation',
                    'event_key' => $state.$status, 'generation' => $generation + 1,
                    'recipient' => $state.'@example.test', 'status' => $status, 'created_at' => now(),
                ]);
            }
        }
        $before = $this->domainFacts();
        $page = Livewire::test(Reports::class)->call('selectTab', 'mentor-onboarding')->assertOk()
            ->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters')->assertHasNoErrors();
        $summary = $page->get('summary');
        $this->assertSame(1, $this->value($summary, 'Mentor accounts', 'Total', 'All paths'));
        $this->assertSame(1, $this->value($summary, 'Current joining path', 'Accounts', 'Invitation'));
        $this->assertSame(1, $this->value($summary, 'Current approval state', 'Accounts', 'Changes requested'));
        $this->assertSame(4, $this->value($summary, 'Invitations originally issued in period', 'Total', 'All invitations'));
        foreach (['Accepted', 'Cancelled', 'Expired', 'Open'] as $state) {
            $this->assertSame(1, $this->value($summary, 'Invitations originally issued in period', 'Current lifecycle', $state));
        }
        foreach (['Queued', 'Submitted (transport accepted)', 'Failed', 'Cancelled'] as $state) {
            $this->assertSame(4, $this->value($summary, 'Attempts for invitations originally issued in period', 'Transport attempts', $state));
        }
        $this->assertSummaryCsv($page->instance());
        $page->call('applyFilters')->call('exportCsv')->assertFileDownloaded('mentor-onboarding-summary.csv');
        $this->assertSame($before, $this->domainFacts());
        $this->assertStringNotContainsString('PRIVATE INVITATION', json_encode($summary));
        Carbon::setTestNow();
    }

    private function domainFacts(): array
    {
        $facts = [];
        foreach (['users', 'mentor_profiles', 'opportunities', 'mentor_invitations', 'mentor_mail_attempts', 'mentorship_requests', 'mentorship_request_mail_attempts', 'jobs', 'admin_action_logs'] as $table) {
            $facts[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $facts;
    }

    public function test_requests_use_submission_outcomes_precise_response_sample_and_distinct_current_expertise(): void
    {
        Carbon::setTestNow('2026-10-27 12:00:00 UTC');
        $this->administrator();
        $mentor = $this->requestMentor();
        $student = $this->requester();
        $startup = $this->requester('startup');
        $support = $mentor->supportTypes()->value('support_types.id');
        DB::table('support_types')->where('id', $support)->update(['name' => 'Retired support', 'active' => false]);
        $expertise = $mentor->expertiseAreas()->value('expertise_areas.id');
        DB::table('expertise_areas')->where('id', $expertise)->update(['name' => 'Retired expertise', 'active' => false]);
        $second = DB::table('expertise_areas')->insertGetId(['name' => 'Another expertise', 'active' => true]);
        $mentor->expertiseAreas()->attach($second);
        foreach (['accepted', 'declined', 'pending', 'cancelled', 'expired'] as $index => $status) {
            DB::table('mentorship_requests')->insert([
                'requester_id' => $status === 'declined' ? $startup->id : $student->id,
                'mentor_profile_id' => $mentor->id, 'mentor_user_id' => $mentor->user_id, 'support_type_id' => $support,
                'message' => 'PRIVATE REQUEST MESSAGE', 'decline_note' => $status === 'declined' ? 'PRIVATE DECLINE NOTE' : null,
                'status' => $status, 'created_at' => '2026-10-25 21:00:00.000000', 'updated_at' => now(),
                'reminder_due_at' => '2026-10-25 21:01:00', 'expires_at' => '2026-10-25 21:02:00',
                'responded_at' => match ($status) {
                    'accepted' => '2026-10-25 22:15:00.000001',
                    'declined' => '2026-10-26 00:45:00.000003',
                    // A non-decision timestamp must never enter the denominator.
                    'cancelled' => '2026-10-26 20:00:00', default => null,
                },
            ]);
        }
        $before = $this->domainFacts();
        $page = Livewire::test(Reports::class)->call('selectTab', 'requests')->assertOk()
            ->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $summary = $page->get('summary');
        $this->assertSame(5, $this->value($summary, 'Requests', 'Total', 'All requests'));
        foreach (['Pending', 'Accepted', 'Declined', 'Cancelled', 'Expired'] as $status) {
            $this->assertSame(1, $this->value($summary, 'Current outcomes', 'Requests', $status));
        }
        $this->assertSame(2, $this->value($summary, 'Response time', 'Sample count', 'Accepted/declined with response timestamp'));
        $this->assertSame('2.5', $this->value($summary, 'Response time', 'Mean submission to response', 'Accepted/declined with response timestamp'));
        $this->assertSame(4, $this->value($summary, 'Requester type', 'Requests', 'Student'));
        $this->assertSame(1, $this->value($summary, 'Requester type', 'Requests', 'Startup'));
        $this->assertSame(5, $this->value($summary, 'Stored support choice', 'Requests', 'Retired support'));
        foreach (['Another expertise', 'Retired expertise'] as $label) {
            $this->assertSame(5, $this->value($summary, "Requests by mentor's current expertise", 'Distinct requests', $label));
        }
        $csv = $this->csv($page->instance());
        $this->assertSummaryCsv($page->instance());
        $page->call('applyFilters')->call('exportCsv')->assertFileDownloaded('requests-summary.csv');
        $this->assertSame($before, $this->domainFacts());
        DB::table('mentorship_requests')->where('status', 'pending')->update(['status' => 'expired']);
        $this->assertSame($csv, $this->csv($page->instance()));
        $page->call('applyFilters');
        $this->assertSame(2, $this->value($page->get('summary'), 'Current outcomes', 'Requests', 'Expired'));
        $mentor->expertiseAreas()->detach();
        $page->call('applyFilters');
        $this->assertSame(5, $this->value($page->get('summary'), "Requests by mentor's current expertise", 'Distinct requests', 'No current expertise'));
        foreach (['PRIVATE REQUEST MESSAGE', 'PRIVATE DECLINE NOTE'] as $private) {
            $this->assertStringNotContainsString($private, json_encode([$summary, $csv]));
            $page->assertDontSee($private);
        }
        // Empty and single-response cohorts have explicit, honest denominators.
        $page->set('from', '2027-01-01')->set('to', '2027-01-01')->call('applyFilters');
        $this->assertSame('N/A', $this->value($page->get('summary'), 'Response time', 'Mean submission to response', 'Accepted/declined with response timestamp'));
        $this->assertSame(0, $this->value($page->get('summary'), 'Response time', 'Sample count', 'Accepted/declined with response timestamp'));
        DB::table('mentorship_requests')->where('status', 'declined')->update(['responded_at' => null]);
        $page->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $this->assertSame('1.3', $this->value($page->get('summary'), 'Response time', 'Mean submission to response', 'Accepted/declined with response timestamp'));
        $this->assertSame(1, $this->value($page->get('summary'), 'Response time', 'Sample count', 'Accepted/declined with response timestamp'));
        Carbon::setTestNow();
    }

    private function assertSummaryCsv(Reports $page): void
    {
        $summary = $page->summary;
        $csv = $this->csv($page);
        $this->assertSame(['Section', 'Metric', 'Group', 'Value'], $csv[0]);
        $this->assertCount(Reports::visibleRows($summary)->count() + 1, $csv);
        foreach (Reports::visibleRows($summary)->values() as $i => $row) {
            $this->assertSame(array_map('strval', [Reports::SECTION_NAMES[$row['section']] ?? $row['section'], Reports::label($row['metric']), Reports::label($row['group']), $row['value']]), $csv[$i + 1]);
        }
    }

    public function test_opportunities_separate_publication_deadlines_and_deduplicate_deleted_facts_with_action_date_activity(): void
    {
        Carbon::setTestNow('2026-10-25 12:00:00 UTC');
        $admin = $this->administrator();
        $lifecycle = app(OpportunityLifecycle::class);
        $data = ['title' => 'PRIVATE OPPORTUNITY TITLE', 'category' => 'funding', 'description' => 'PRIVATE DESCRIPTION',
            'source' => 'Source', 'external_link' => 'https://example.test', 'occurs_at' => '2026-10-25'];
        $live = $lifecycle->createPublished($admin, $data, 1);
        $archived = $lifecycle->createPublished($admin, array_replace($data, ['category' => 'event']), 1);
        $lifecycle->archive($admin, $archived, 1, 1, 'PRIVATE ARCHIVE NOTE');
        $deleted = $lifecycle->createPublished($admin, array_replace($data, ['category' => 'program']), 1);
        $lifecycle->deletePermanently($admin, $deleted, 1, 1, 'PRIVATE DELETE NOTE', $deleted->title);
        $deletion = (array) DB::table('admin_action_logs')->where('action', 'opportunity_deleted')->first();
        unset($deletion['id']);
        // Same date ties choose the highest event ID, without counting another opportunity.
        DB::table('admin_action_logs')->insert(array_replace($deletion, ['target_snapshot' => json_encode(['category' => 'funding', 'published_at' => $deleted->published_at])]));
        DB::table('admin_action_logs')->insert(array_replace($deletion, ['target_id' => $live->id, 'target_snapshot' => json_encode(['category' => 'program', 'published_at' => $live->published_at])]));
        $draft = $lifecycle->saveDraft($admin, $data, 1);
        $lifecycle->archive($admin, $draft, 1, 1, 'Never published');
        $lifecycle->createPublished($admin, array_replace($data, ['occurs_at' => '2026-10-24']), 1);
        Carbon::setTestNow('2026-10-24 12:00:00 UTC');
        $old = $lifecycle->createPublished($admin, array_replace($data, ['occurs_at' => '2026-10-25']), 1);
        Carbon::setTestNow('2026-10-25 12:00:00 UTC');
        foreach (['mentor_approved', 'mentor_invitation_approved', 'mentor_activation_approved', 'mentor_invitation_issued', 'mentor_invitation_resent', 'mentor_invitation_regenerated', 'mentor_invitation_cancelled', 'mentor_activation_issued', 'mentor_activation_resent', 'mentor_activation_regenerated', 'mentor_activation_cancelled', 'mentor_invitation_accepted', 'account_deactivated', 'unknown_recorded_action'] as $action) {
            DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'target_user_id' => $admin->id,
                'action' => $action, 'note' => 'PRIVATE AUDIT NOTE', 'created_at' => now()]);
        }
        $before = $this->domainFacts();
        $page = Livewire::test(Reports::class)->call('selectTab', 'opportunities')->assertOk()
            ->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $summary = $page->get('summary');
        $this->assertSame(4, $this->value($summary, 'Publication cohort', 'Total', 'All categories'));
        $this->assertSame(2, $this->value($summary, 'Current publication state', 'Opportunities', 'Published'));
        $this->assertSame(1, $this->value($summary, 'Current publication state', 'Opportunities', 'Archived'));
        $this->assertSame(1, $this->value($summary, 'Current publication state', 'Opportunities', 'Deleted'));
        foreach (['Funding' => 3, 'Event' => 1, 'Program' => 0] as $category => $count) {
            $this->assertSame($count, $this->value($summary, 'Publication category', 'Opportunities', $category));
        }
        // Includes an old publication; excludes archived, deleted and past deadlines.
        $this->assertSame(2, $this->value($summary, 'Upcoming deadlines', '2026-10-25', 'Funding'));
        $this->assertSummaryCsv($page->instance());
        $page->call('selectTab', 'admin-activity')->assertOk();
        $activity = $page->get('summary');
        $this->assertSame(3, $this->value($activity, 'Administrative activity', 'Events', 'Approvals'));
        $this->assertSame(8, $this->value($activity, 'Administrative activity', 'Events', 'Invitation/activation management'));
        $this->assertSame(1, $this->value($activity, 'Administrative activity', 'Events', 'Invitation acceptance'));
        $this->assertSame(1, $this->value($activity, 'Administrative activity', 'Events', 'Deactivation'));
        $this->assertSame(1, $this->value($activity, 'Administrative activity', 'Events', 'Other recorded actions'));
        $this->assertSame(3, $this->value($activity, 'Opportunity actions', 'Events', 'opportunity_deleted'));
        $this->assertSame(4, $this->value($activity, 'Opportunity actions', 'Events', 'opportunity_published'));
        $this->assertSummaryCsv($page->instance());
        $this->assertSame($before, $this->domainFacts());
        foreach (['PRIVATE OPPORTUNITY TITLE', 'PRIVATE DESCRIPTION', 'PRIVATE ARCHIVE NOTE', 'PRIVATE DELETE NOTE', 'PRIVATE AUDIT NOTE', $admin->email] as $private) {
            $this->assertStringNotContainsString($private, json_encode([$summary, $activity, $this->csv($page->instance())]));
        }
        // No upper date includes future deadlines; a later lower date excludes today.
        DB::table('opportunities')->where('id', $old->id)->update(['occurs_at' => '2027-01-01 00:00:00']);
        $page->call('selectTab', 'opportunities')->set('from', '2026-10-26')->set('to', '')->call('applyFilters');
        $this->assertSame(1, $this->value($page->get('summary'), 'Upcoming deadlines', '2027-01-01', 'Funding'));
        Carbon::setTestNow();
    }

    public function test_all_five_tabs_share_applied_dates_csv_privacy_and_current_export_authorization(): void
    {
        $admin = $this->administrator();
        foreach (['users', 'mentor-onboarding', 'requests', 'opportunities', 'admin-activity'] as $tab) {
            $page = Livewire::test(Reports::class)->call('selectTab', $tab)->assertOk()
                ->set('from', '2027-01-01')->set('to', '2027-01-01')->call('applyFilters')->assertHasNoErrors();
            $summary = $page->get('summary');
            $this->assertSame('2027-01-01', $summary['from']);
            $this->assertSame('2027-01-01', $summary['to']);
            $this->assertSummaryCsv($page->instance());
            $page->set('from', '2020-01-01');
            $this->assertSame($summary, $page->get('summary'));
            foreach (['inactive', 'suspended', 'credential'] as $change) {
                $page = Livewire::test(Reports::class)->call('selectTab', $tab);
                DB::table('users')->where('id', $admin->id)->update($change === 'credential' ? ['credential_version' => 2] : ['status' => $change]);
                $page->call('exportCsv')->assertForbidden();
                DB::table('users')->where('id', $admin->id)->update(['credential_version' => 1, 'status' => 'active']);
            }
        }
    }

    public function test_each_added_cohort_uses_inclusive_local_day_and_exclusive_next_midnight(): void
    {
        Carbon::setTestNow('2026-10-25 12:00:00 UTC');
        $admin = $this->administrator();
        $student = $this->requester();
        // The autumn DST day has 25 hours; exact edges are stored, not inferred from UTC +24h.
        foreach (['2026-10-24 21:59:59', '2026-10-24 22:00:00', '2026-10-25 22:59:59', '2026-10-25 23:00:00'] as $index => $time) {
            $mentor = $this->requestMentor(['joining_path' => ['self_registration', 'invitation', 'admin_created', 'self_registration'][$index],
                'approval_status' => ['draft', 'pending', 'approved', 'rejected'][$index]]);
            DB::table('users')->where('id', $mentor->user_id)->update(['created_at' => $time]);
            DB::table('mentor_invitations')->insert(['purpose' => 'invitation', 'email' => 'boundary'.$index.'@example.test',
                'full_name' => 'PRIVATE BOUNDARY INVITE', 'authorizing_admin_id' => $admin->id,
                'token_hash' => hash('sha256', $time), 'generation' => 1, 'created_at' => $time, 'expires_at' => now()->addDays(14)]);
            DB::table('mentorship_requests')->insert(['requester_id' => $student->id, 'mentor_profile_id' => $mentor->id,
                'mentor_user_id' => $mentor->user_id, 'support_type_id' => $mentor->supportTypes()->value('support_types.id'),
                'message' => 'PRIVATE BOUNDARY MESSAGE', 'status' => 'pending', 'created_at' => $time,
                'reminder_due_at' => '2026-11-01', 'expires_at' => '2026-11-08']);
            DB::table('opportunities')->insert(['title' => 'PRIVATE BOUNDARY TITLE', 'category' => 'event',
                'description' => 'Private', 'source' => 'Private', 'external_link' => 'https://example.test',
                'created_by' => $admin->id, 'status' => 'published', 'published_at' => $time, 'occurs_at' => $time]);
            DB::table('admin_action_logs')->insert(['actor_id' => $admin->id, 'target_user_id' => $admin->id,
                'action' => 'mentor_approved', 'created_at' => $time]);
        }
        $page = Livewire::test(Reports::class)->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $before = $this->domainFacts();
        foreach (['mentor-onboarding' => ['Mentor accounts', 'Total', 'All paths'],
            'requests' => ['Requests', 'Total', 'All requests'],
            'opportunities' => ['Publication cohort', 'Total', 'All categories'],
            'admin-activity' => ['Administrative activity', 'Total', 'All recorded actions']] as $tab => $keys) {
            $page->call('selectTab', $tab)->assertOk();
            $this->assertSame(2, $this->value($page->get('summary'), ...$keys));
            $this->assertSummaryCsv($page->instance());
            $this->assertSame($page->get('summary')['rows'], app(OperationalReport::class)->summarize($admin, 1, $tab, '2026-10-25', '2026-10-25')['rows']);
        }
        $page->call('selectTab', 'mentor-onboarding');
        $this->assertSame(2, $this->value($page->get('summary'), 'Invitations originally issued in period', 'Total', 'All invitations'));
        foreach (['Invitation', 'Administrator created'] as $path) {
            $this->assertSame(1, $this->value($page->get('summary'), 'Current joining path', 'Accounts', $path));
        }
        // A changed current path is reflected on explicit refresh, without changing the cohort.
        DB::table('mentor_profiles')->where('joining_path', 'admin_created')->update(['joining_path' => 'self_registration']);
        $page->call('applyFilters');
        $this->assertSame(1, $this->value($page->get('summary'), 'Current joining path', 'Accounts', 'Self registration'));
        $page->call('selectTab', 'opportunities');
        $this->assertSame(2, $this->value($page->get('summary'), 'Upcoming deadlines', '2026-10-25', 'Event'));
        // Only the explicit test write above changes persisted facts.
        $after = $this->domainFacts();
        unset($before['mentor_profiles'], $after['mentor_profiles']);
        $this->assertSame($before, $after);
    }

    public function test_zero_date_is_rejected_without_widening(): void
    {
        $this->administrator();
        $page = Livewire::test(Reports::class)->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters');
        $summary = $page->get('summary');
        $page->set('from', '0')->call('applyFilters')->assertHasErrors(['from']);
        $this->assertSame($summary, $page->get('summary'));
    }

    public function test_both_dst_days_use_independent_local_midnights_and_one_sided_bounds(): void
    {
        $admin = $this->administrator();
        foreach ([['2026-10-25', '2026-10-24 22:00:00', '2026-10-25 23:00:00'], ['2026-03-29', '2026-03-28 23:00:00', '2026-03-29 22:00:00']] as [$day, $start, $end]) {
            // users.created_at has second precision: PostgreSQL rounds fractional seconds.
            foreach ([Carbon::parse($start)->subSecond(), Carbon::parse($start), Carbon::parse($end)->subSecond(), Carbon::parse($end)] as $date) {
                DB::table('users')->insert(['name' => 'Boundary', 'email' => uniqid().'@example.test', 'password' => 'unused', 'role' => 'student', 'status' => 'active', 'created_at' => $date->format('Y-m-d H:i:s.u')]);
            }
            $service = app(OperationalReport::class);
            $summary = $service->summarize($admin, 1, 'users', $day, $day);
            $this->assertSame(2, $this->value($summary, 'Accounts', 'Registered', 'All roles'));
            $this->assertSame($summary['rows'], $service->summarize($admin, 1, 'users', $day, $day)['rows']);
        }
        $service = app(OperationalReport::class);
        $this->assertSame(3, $this->value($service->summarize($admin, 1, 'users', '2026-10-25', null), 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(4, $this->value($service->summarize($admin, 1, 'users', null, '2026-03-29'), 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(9, $this->value($service->summarize($admin, 1, 'users', null, null), 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(0, $this->value($service->summarize($admin, 1, 'users', '2027-01-01', null), 'Accounts', 'Registered', 'All roles'));
    }

    public function test_drafts_and_database_changes_preserve_snapshot_invalid_search_blocks_download_until_valid_search(): void
    {
        $this->administrator();
        $page = Livewire::test(Reports::class);
        $summary = $page->get('summary');
        $csv = $this->csv($page->instance());
        User::factory()->create();
        $page->set('from', '2027-01-01');
        $this->assertSame($summary, $page->get('summary'));
        $this->assertSame($csv, $this->csv($page->instance()));
        foreach (['2026-02-30', '2026-1-01', '1899-01-01', '10000-01-01', 'bad', ['bad'], []] as $bad) {
            $page->set('from', $bad)->call('applyFilters')->assertHasErrors(['from']);
            $this->assertSame($summary, $page->get('summary'));
            $page->call('exportCsv')->assertStatus(422);
            // A new request retains the last good cohort; recovery requires a valid Search.
            $page = Livewire::test(Reports::class)->set('from', '2027-01-01')->call('applyFilters');
            $summary = $page->get('summary');
        }
        $page->set('from', '2026-10-26')->set('to', '2026-10-25')->call('applyFilters')->assertHasErrors(['to']);
        $page->call('exportCsv')->assertStatus(422);
        $page = Livewire::test(Reports::class)->set('from', '2027-01-01')->call('applyFilters')->assertHasNoErrors();
        $page->set('from', '2026-02-30')->call('applyFilters')->assertHasErrors(['from']);
        $page->set('from', '2027-01-01')->call('applyFilters')->assertHasNoErrors();
        $page->call('exportCsv')->assertFileDownloaded('users-summary.csv');
        $this->assertSame(0, $this->value($page->get('summary'), 'Accounts', 'Registered', 'All roles'));
        $page->set('from', '2025-01-01')->set('to', '2025-01-01')->call('applyFilters');
        $this->assertSame(1, $this->value($page->get('summary'), 'Accounts', 'Registered', 'All roles'));
    }

    public function test_current_completeness_and_minimized_projection_across_roles(): void
    {
        $admin = $this->administrator();
        $student = $this->requester();
        $startup = $this->requester('startup');
        $mentor = $this->requestMentor(['full_name' => 'PRIVATE NAME CANARY', 'contact_phone' => 'PRIVATE PHONE CANARY', 'biography' => 'PRIVATE BIO CANARY']);
        $this->assertTrue(app(ProfileCompleteness::class)->isComplete($student->studentProfile));
        $this->assertTrue(app(ProfileCompleteness::class)->isComplete($startup->startupProfile));
        $this->assertTrue(app(MentorProfileCompleteness::class)->isComplete($mentor));
        $page = Livewire::test(Reports::class);
        foreach (['Student', 'Startup', 'Mentor'] as $role) {
            $this->assertSame(1, $this->value($page->get('summary'), 'Current profile completeness', 'Complete', $role));
        }
        $this->assertSame(1, $this->value($page->get('summary'), 'Current profile completeness', 'N/A', 'Administrator'));
        $student->studentProfile->update(['goals' => null, 'completed_at' => now()]);
        DB::table('expertise_areas')->whereIn('id', $mentor->expertiseAreas()->pluck('expertise_areas.id'))->update(['active' => false]);
        $page->call('applyFilters');
        foreach (['Student', 'Mentor'] as $role) {
            $this->assertSame(1, $this->value($page->get('summary'), 'Current profile completeness', 'Incomplete', $role));
        }
        $serialized = json_encode([$page->get('summary'), $this->csv($page->instance())]);
        foreach (['PRIVATE NAME CANARY', 'PRIVATE PHONE CANARY', 'PRIVATE BIO CANARY', $admin->email, $admin->password, 'requester-private@example.test', 'mentor-private@example.test'] as $private) {
            $this->assertStringNotContainsString($private, $serialized);
            $page->assertDontSee($private);
        }
        foreach ($page->get('summary')['rows'] as $row) {
            $this->assertSame(['section', 'metric', 'group', 'value', 'unit'], array_keys($row));
        }
    }

    public function test_guest_roles_actor_forgery_and_stale_access_are_denied_before_profile_reads(): void
    {
        $this->get('/admin/reports')->assertRedirect('/admin/login');
        $admin = $this->administrator();
        foreach (['student', 'startup', 'mentor'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->signIn($user);
            $this->get('/admin/reports')->assertForbidden();
            Livewire::test(Reports::class)->assertForbidden();
            foreach ([$admin, $user] as $actor) {
                try {
                    app(OperationalReport::class)->summarize($actor, 1, 'users', null, null);
                    $this->fail('Unauthorized service read');
                } catch (HttpException $e) {
                    $this->assertSame(403, $e->getStatusCode());
                }
            }
        }
        foreach ([['status', 'inactive'], ['status', 'suspended'], ['role', 'student'], ['credential_version', 2]] as [$field, $value]) {
            foreach (['$refresh', 'applyFilters', 'selectTab', 'exportCsv'] as $action) {
                $this->signIn($admin->fresh());
                $page = Livewire::test(Reports::class);
                DB::table('users')->where('id', $admin->id)->update([$field => $value]);
                DB::enableQueryLog();
                DB::flushQueryLog();
                $page->call($action, ...($action === 'selectTab' ? ['users'] : []))->assertForbidden();
                $this->assertStringNotContainsString('profiles', collect(DB::getQueryLog())->pluck('query')->implode('\n'));
                DB::disableQueryLog();
                try {
                    app(OperationalReport::class)->assertAuthorized($admin, 1);
                    $this->fail('Stale direct service access');
                } catch (HttpException $e) {
                    $this->assertSame(403, $e->getStatusCode());
                }
                DB::table('users')->where('id', $admin->id)->update(['status' => 'active', 'role' => 'administrator', 'credential_version' => 1]);
            }
        }
    }

    public function test_applied_state_is_locked_and_invalid_tab_cannot_dispatch(): void
    {
        $this->administrator();
        foreach (['summary' => [], 'appliedFrom' => '2020-01-01', 'appliedTo' => '2027-01-01', 'tab' => 'users;drop'] as $property => $value) {
            try {
                Livewire::test(Reports::class)->set($property, $value);
                $this->fail('Client changed locked '.$property);
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
        Livewire::test(Reports::class)->call('selectTab', 'assertAuthorized')->assertStatus(422);
    }

    public function test_csv_writer_round_trips_unicode_and_neutralizes_formula_and_control_prefixes(): void
    {
        $this->administrator();
        $page = Livewire::test(Reports::class)->instance();
        $labels = ["Čačak, \"science\"\r\nnext", '=1+1', '+cmd', '-cmd', '@cmd', '＝1', '＋1', '－1', '＠1', "\u{200B}\u{00A0}=1", "\tplain", "\nplain", "\rplain", 'Plain text'];
        // Trusted server-side summary injection exercises the writer future taxonomy tabs share.
        $page->summary['rows'] = array_map(fn ($group) => ['section' => 'Taxonomy', 'metric' => 'Count', 'group' => $group, 'value' => 2, 'unit' => 'accounts'], $labels);
        $rows = $this->csv($page);
        foreach ($labels as $index => $label) {
            $this->assertSame(in_array($index, [0, 13]) ? $label : "'".$label, $rows[$index + 1][2]);
            $this->assertSame('2', $rows[$index + 1][3]);
        }
    }

    public function test_administrator_opens_filters_and_exports_users(): void
    {
        $this->administrator();
        $student = $this->requester();
        $student->forceFill(['created_at' => '2026-10-25 12:00:00'])->save();
        foreach (['inactive', 'suspended', 'invited'] as $status) {
            User::factory()->create(['role' => 'student', 'status' => $status, 'created_at' => '2026-10-25 12:00:00']);
        }
        $this->get('/admin/reports')->assertOk()->assertSee('Reports');
        $page = Livewire::test(Reports::class)->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters')->assertHasNoErrors();
        $summary = $page->get('summary');
        $this->assertSame(4, $this->value($summary, 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(1, $this->value($summary, 'Accounts', 'Currently enabled', 'All roles'));
        $this->assertSame(1, $this->value($summary, 'Current profile completeness', 'Complete', 'Student'));
        $this->assertSame(3, $this->value($summary, 'Current profile completeness', 'Incomplete', 'Student'));
        $response = $page->instance()->exportCsv();
        $stream = fopen('php://temp', 'w+');
        ob_start();
        $response->sendContent();
        fwrite($stream, substr(ob_get_clean(), 3));
        rewind($stream);
        $header = fgetcsv($stream, escape: '');
        $this->assertSame(['Section', 'Metric', 'Group', 'Value'], $header);
        foreach (Reports::visibleRows($summary) as $row) {
            $this->assertSame(array_map('strval', [Reports::SECTION_NAMES[$row['section']] ?? $row['section'], Reports::label($row['metric']), Reports::label($row['group']), $row['value']]), fgetcsv($stream, escape: ''));
        }
        $this->assertFalse(fgetcsv($stream, escape: ''));
        $csv = $this->csv($page->instance());
        $this->assertContains(['Overview', 'Active', 'All roles', '1'], $csv);
        $this->assertNotContains('N/A', array_column($csv, 1));
        $this->assertNotContains('Administrator', array_column(array_filter($csv, fn ($row) => $row[0] === 'Profiles'), 2));
        fclose($stream);
    }
}
