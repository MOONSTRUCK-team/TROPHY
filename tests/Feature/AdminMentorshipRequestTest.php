<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MentorshipRequests\AdminMentorshipRequestProjection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class AdminMentorshipRequestTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
    }

    private function record(string $status = 'pending'): int
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();

        return DB::table('mentorship_requests')->insertGetId([
            'requester_id' => $requester->id, 'mentor_profile_id' => $mentor->id, 'mentor_user_id' => $mentor->user_id,
            'support_type_id' => $mentor->supportTypes()->value('support_types.id'), 'message' => '<script>private message</script>',
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            'reminder_due_at' => now()->addDays(7), 'expires_at' => now()->addDays(14),
        ]);
    }

    public function test_all_states_filters_search_order_pagination_and_no_read_writes(): void
    {
        $this->freezeTime();
        $ids = [];
        foreach (AdminMentorshipRequestProjection::STATUSES as $status) {
            $ids[$status] = $this->record($status);
        }
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $reader = app(AdminMentorshipRequestProjection::class);
        $before = DB::table('mentorship_requests')->orderBy('id')->get()->toJson();
        foreach ($ids as $status => $id) {
            $rows = $reader->browse($admin, 1, $status)['requests'];
            $this->assertSame([$id], $rows->pluck('id')->all());
            $this->assertSame($status, $rows[0]['status']);
            foreach (['message', 'decline_note', 'email', 'contact_email', 'contact_phone', 'credential_version'] as $field) {
                $this->assertArrayNotHasKey($field, $rows[0]);
            }
        }
        $this->assertSame(array_reverse(array_values($ids)), $reader->browse($admin, 1)['requests']->pluck('id')->all());
        $this->assertSame(0, $reader->browse($admin, 1, 'all', 'absent participant')['requests']->total());
        $this->assertSame(5, $reader->browse($admin, 1, 'all', 'Request Mentor')['requests']->total());
        $this->assertSame(0, $reader->browse($admin, 1, 'all', '%')['requests']->total());
        $this->assertSame(['status' => 'all', 'search' => '', 'page' => 1], $reader::state([], [], []));
        for ($i = 0; $i < 16; $i++) {
            $this->record('expired');
        }
        $this->assertCount(20, $reader->browse($admin, 1)['requests']);
        $this->assertCount(1, $reader->browse($admin, 1, 'all', '', 2)['requests']);
        $this->assertSame($before, DB::table('mentorship_requests')->whereIn('id', $ids)->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('mentorship_request_mail_attempts', 0);
        $this->assertDatabaseCount('jobs', 0);
        Livewire::test(\App\Filament\Pages\MentorshipRequests::class)->assertSee('Request #')->assertDontSee('mentor-private@example.test');
    }

    public function test_service_and_page_reject_nonadministrators_stale_and_inactive_admins(): void
    {
        foreach ([['role' => 'student'], ['role' => 'administrator', 'credential_version' => 2], ['role' => 'administrator', 'status' => 'inactive']] as $attributes) {
            $actor = User::factory()->create($attributes);
            $this->actingAs($actor)->withSession(['credential_version' => 1]);
            $queries = [];
            DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
            try {
                app(AdminMentorshipRequestProjection::class)->browse($actor, 1);
                $this->fail('Unauthorized reader admitted');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertFalse(collect($queries)->contains(fn ($sql) => str_contains($sql, 'mentorship_requests')));
            Livewire::test(\App\Filament\Pages\MentorshipRequests::class)->assertForbidden();
        }
    }

    public function test_administrator_has_a_dedicated_read_only_request_list(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $this->get('/admin/mentorship-requests')->assertOk()->assertSee('Mentorship requests')->assertSee('No requests found');
    }

    public function test_administrator_can_open_a_full_read_only_detail(): void
    {
        $id = $this->record();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $this->get('/admin/mentorship-request-detail/'.$id)->assertOk()
            ->assertSee('Original message')->assertSee('&lt;script&gt;private message&lt;/script&gt;', false)
            ->assertDontSee('<script>private message</script>', false)->assertSee('Timeline')
            ->assertDontSee('mentor-private@example.test')->assertDontSee('requester-private@example.test');
    }

    public function test_detail_all_states_stored_facts_optional_values_and_locked_id(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'administrator']);
        foreach (AdminMentorshipRequestProjection::STATUSES as $status) {
            $id = $this->record($status);
            $identity = DB::table('mentorship_requests')->find($id);
            $updates = match ($status) {
                'accepted', 'declined' => ['responded_at' => now(), 'responded_by' => $identity->mentor_user_id],
                'cancelled' => ['cancelled_at' => now(), 'cancelled_by' => $identity->requester_id],
                'expired' => ['expired_at' => now()],
                default => [],
            };
            if ($updates) {
                DB::table('mentorship_requests')->where('id', $id)->update($updates);
            }
            $this->signIn($admin);
            $before = DB::table('mentorship_requests')->find($id);
            $snapshot = app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
            $this->assertSame($status, $snapshot['status']);
            $this->assertNull($snapshot['decline_note']);
            $events = match ($status) {
                'accepted', 'declined' => ['created_at', 'responded_at'],
                'cancelled' => ['cancelled_at', 'created_at'],
                'expired' => ['created_at', 'expired_at'],
                default => ['created_at'],
            };
            $this->assertSame($events, array_column($snapshot['timeline'], 'event'));
            $serialized = json_encode($snapshot);
            foreach (['contact_email', 'contact_phone', 'credential_version', 'can_decide', 'can_cancel', 'contact_card', 'mentor-private', 'requester-private'] as $private) {
                $this->assertStringNotContainsString($private, $serialized);
            }
            $this->get('/admin/mentorship-request-detail/'.$id.'?status=declined&search=Request&page=2')
                ->assertOk()->assertSee('Not provided')->assertSee('status=declined', false)->assertSee('page=2', false);
            $this->assertEquals($before, DB::table('mentorship_requests')->find($id));
        }
        try {
            Livewire::test(\App\Filament\Pages\MentorshipRequestDetail::class, ['request' => (string) $id])->set('routeRequestId', $id + 1);
            $this->fail('Locked id accepted tampering');
        } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
            $this->assertTrue(true);
        }
        foreach (['accept', 'decline', 'cancel', 'retryMail'] as $method) {
            $this->assertFalse(method_exists(\App\Filament\Pages\MentorshipRequestDetail::class, $method));
            $this->assertFalse(method_exists(\App\Filament\Pages\MentorshipRequests::class, $method));
            $this->assertFalse(method_exists(AdminMentorshipRequestProjection::class, $method));
        }
        foreach (['0', '-1', 'abc', '01', '9999999999999999999', '99999999'] as $invalid) {
            $this->get('/admin/mentorship-request-detail/'.$invalid)->assertNotFound();
        }
        $this->assertDatabaseCount('mentorship_request_mail_attempts', 0);
    }

    public function test_detail_denies_guests_other_roles_spoofed_actor_and_stale_current_admin(): void
    {
        $id = $this->record();
        $this->get('/admin/mentorship-requests')->assertRedirect('/admin/login');
        $this->get('/admin/mentorship-request-detail/'.$id)->assertRedirect('/admin/login');
        foreach (['student', 'startup', 'mentor', 'administrator'] as $role) {
            $actor = User::factory()->create(['role' => $role, 'credential_version' => $role === 'administrator' ? 2 : 1]);
            $this->actingAs($actor)->withSession(['credential_version' => 1]);
            $queries = [];
            DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
            try {
                app(AdminMentorshipRequestProjection::class)->detail($actor, $id, 1);
                $this->fail('Unauthorized detail admitted');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertFalse(collect($queries)->contains(fn ($sql) => str_contains($sql, 'mentorship_requests')));
            Livewire::test(\App\Filament\Pages\MentorshipRequestDetail::class, ['request' => (string) $id])->assertForbidden();
        }
        $admin = User::factory()->create(['role' => 'administrator']);
        try {
            app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
            $this->fail('Spoofed actor admitted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->signIn($admin);
        DB::table('users')->where('id', $admin->id)->update(['status' => 'inactive']);
        try {
            app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
            $this->fail('Inactive cached actor admitted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_reads_at_microsecond_deadline_boundaries_are_idempotent_and_never_reserve_mail(): void
    {
        $this->freezeTime();
        $id = $this->record();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $record = DB::table('mentorship_requests')->find($id);
        $expiry = \Illuminate\Support\Carbon::parse($record->expires_at);
        $before = DB::table('mentorship_requests')->orderBy('id')->get()->toJson();
        $attempts = DB::table('mentorship_request_mail_attempts')->get()->toJson();
        $jobs = DB::table('jobs')->get()->toJson();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        foreach ([-1, 0, 1] as $offset) {
            $this->travelTo($expiry->copy()->addMicroseconds($offset));
            for ($repeat = 0; $repeat < 2; $repeat++) {
                $snapshot = app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
                $this->assertSame('pending', $snapshot['status']);
                $this->assertNull($snapshot['facts']['expired_at']);
                $this->assertNull($snapshot['facts']['responded_at']);
                $this->assertSame(['created_at'], array_column($snapshot['timeline'], 'event'));
                $this->assertSame('pending', app(AdminMentorshipRequestProjection::class)->browse($admin, 1)['requests'][0]['status']);
                $this->get('/admin/mentorship-request-detail/'.$id)->assertOk()->assertSee('Pending')->assertSee('Not recorded');
            }
        }
        $this->assertSame([], $writes);
        $this->assertSame($before, DB::table('mentorship_requests')->orderBy('id')->get()->toJson());
        $this->assertSame($attempts, DB::table('mentorship_request_mail_attempts')->get()->toJson());
        $this->assertSame($jobs, DB::table('jobs')->get()->toJson());
    }

    public function test_read_context_selects_no_private_contact_or_credential_payloads(): void
    {
        $id = $this->record();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/select\s+\*\s+from\s+"(?:users|student_profiles|startup_profiles|mentor_profiles)"/i', $sql, 'Read contexts must select narrow non-contact fields');
            $this->assertDoesNotMatchRegularExpression('/"(?:contact_email|contact_phone|email|password|remember_token)"/i', $sql);
        }
    }

    public function test_optional_profile_context_decline_note_escaping_and_chronological_facts(): void
    {
        $this->freezeTime();
        $id = $this->record('declined');
        $identity = DB::table('mentorship_requests')->find($id);
        DB::table('mentorship_requests')->where('id', $id)->update([
            'responded_at' => now()->addHour(), 'responded_by' => $identity->mentor_user_id,
            'decline_note' => '<img src=x onerror=alert(1)>',
        ]);
        DB::table('student_profiles')->where('user_id', $identity->requester_id)->delete();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $snapshot = app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
        $this->assertSame(['created_at', 'responded_at'], array_column($snapshot['timeline'], 'event'));
        $this->assertLessThan($snapshot['timeline'][1]['at'], $snapshot['timeline'][0]['at']);
        $this->assertNull($snapshot['requester']['organization']);
        $this->get('/admin/mentorship-request-detail/'.$id)->assertOk()
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)->assertDontSee('<img src=x onerror=alert(1)>', false);
        $this->assertSame(1, app(AdminMentorshipRequestProjection::class)->browse($admin, 1)['requests']->total());

        $startup = $this->requester('startup');
        DB::table('mentorship_requests')->where('id', $id)->update(['requester_id' => $startup->id]);
        $snapshot = app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
        $this->assertSame('startup', $snapshot['requester']['role']);
        $this->assertSame('Startup', $snapshot['requester']['organization']);
        $this->get('/admin/mentorship-request-detail/'.$id)->assertOk()->assertSee('Startup');
        $later = $this->record('expired');
        DB::table('mentorship_requests')->where('id', $later)->update(['created_at' => now()->addSecond()]);
        $this->assertSame([$later, $id], app(AdminMentorshipRequestProjection::class)->browse($admin, 1)['requests']->pluck('id')->all());
    }

    public function test_concurrent_admin_snapshot_and_participant_transition_are_bounded_and_consistent(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame(0, DB::transactionLevel());
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'administrator']);
        // Repeat with independent committed fixtures; never reset or access a developer database.
        for ($iteration = 0; $iteration < 3; $iteration++) {
            $id = $this->record();
            $identity = DB::table('mentorship_requests')->find($id);
            $file = tempnam(sys_get_temp_dir(), 'trophy-admin-request-');
            chmod($file, 0600);
            file_put_contents($file, json_encode(['admin_id' => $admin->id, 'mentor_id' => $identity->mentor_user_id,
                'request_id' => $id, 'now' => now()->format('Y-m-d\TH:i:s.uP')], JSON_THROW_ON_ERROR));
            $workers = [];
            try {
                foreach ([1, 2] as $index) {
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/admin-request-race-worker.php'), $file, (string) $index], base_path(),
                        ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'trophy_testing', 'DB_URL' => '',
                            'APP_CONFIG_CACHE' => $file.'.config', 'QUEUE_CONNECTION' => 'database', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4']);
                    $worker->setTimeout(20);
                    $worker->start();
                    $workers[] = $worker;
                }
                $deadline = microtime(true) + 10;
                while (! is_file($file.'.ready1') || ! is_file($file.'.ready2')) {
                    foreach ($workers as $worker) {
                        $this->assertTrue($worker->isRunning(), $worker->getErrorOutput().$worker->getOutput());
                        $worker->checkTimeout();
                    }
                    $this->assertLessThan($deadline, microtime(true), 'Owned workers readiness timed out');
                    usleep(10000);
                }
                file_put_contents($file.'.go', 'go');
                $results = [];
                foreach ($workers as $worker) {
                    $worker->wait();
                    $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                    $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                }
                [$read, $write] = $results;
                $this->assertSame('declined', $write['status']);
                $this->assertContains($read['status'], ['pending', 'declined']);
                $this->assertSame([], $read['writes']);
                $this->assertSame($read['status'] === 'pending', $read['facts']['responded_at'] === null);
                $this->assertSame($read['status'] === 'pending' ? ['created_at'] : ['created_at', 'responded_at'], array_column($read['timeline'], 'event'));
                $this->assertSame('declined', DB::table('mentorship_requests')->where('id', $id)->value('status'));
                $this->assertSame('Race decision', DB::table('mentorship_requests')->where('id', $id)->value('decline_note'));
                // Only the real participant transition may reserve decision mail.
                $this->assertSame(['declined'], DB::table('mentorship_request_mail_attempts')->where('request_id', $id)->distinct()->pluck('event_type')->all());
                $this->signIn($admin);
                $before = DB::table('mentorship_requests')->where('id', $id)->get()->toJson();
                $attempts = DB::table('mentorship_request_mail_attempts')->where('request_id', $id)->get()->toJson();
                $jobs = DB::table('jobs')->get()->toJson();
                for ($repeat = 0; $repeat < 2; $repeat++) {
                    $snapshot = app(AdminMentorshipRequestProjection::class)->detail($admin, $id, 1);
                    $this->assertSame('declined', $snapshot['status']);
                }
                $this->assertSame($before, DB::table('mentorship_requests')->where('id', $id)->get()->toJson());
                $this->assertSame($attempts, DB::table('mentorship_request_mail_attempts')->where('request_id', $id)->get()->toJson());
                $this->assertSame($jobs, DB::table('jobs')->get()->toJson());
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
    }
}
