<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MentorshipRequests\AdminMentorshipRequestProjection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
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
}
