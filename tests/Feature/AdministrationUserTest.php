<?php

namespace Tests\Feature;

use App\Filament\Pages\Users;
use App\Models\AdminActionLog;
use App\Models\MentorshipRequest;
use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use App\Services\Mentors\MentorPublication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class AdministrationUserTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('User administration tests require trophy_testing.');
        }
        $this->migrateTestingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);

        return $admin;
    }

    public function test_administrator_can_open_users_workspace(): void
    {
        $this->administrator();
        $this->get('/admin/users')->assertOk()->assertSee('Users');
    }

    public function test_deactivation_revokes_two_sessions_and_both_recovery_channels_atomically(): void
    {
        $target = User::factory()->create();
        foreach (['target-browser-one', 'target-browser-two'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        }
        $ordinary = Password::broker('users')->createToken($target);
        $manual = Password::broker('manual')->createToken($target);
        $admin = $this->administrator();
        Livewire::test(Users::class)->call('selectUser', $target->id)->set('reason', 'Private moderation reason')
            ->call('deactivate')->assertHasNoErrors()->assertSee('Account deactivated');
        $this->assertSame('inactive', $target->fresh()->status->value);
        $this->assertSame(2, $target->fresh()->credential_version);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertFalse(Password::broker('users')->tokenExists($target, $ordinary));
        $this->assertFalse(Password::broker('manual')->tokenExists($target, $manual));
        $this->assertDatabaseHas('admin_action_logs', ['actor_id' => $admin->id, 'target_user_id' => $target->id,
            'action' => 'account_deactivated', 'note' => 'Private moderation reason']);
        // An independent authenticated context still holding the old user/version is denied on its next request.
        $this->signIn($target);
        $this->get('/account')->assertForbidden()->assertDontSee('Private moderation reason');
    }

    public function test_reason_self_and_nonactive_guards_leave_no_mutation(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        $service = app(ManageAccountStatus::class);
        foreach ([[$target, '  '], [$target, str_repeat('x', 2001)], [$admin, 'Self']] as [$user, $reason]) {
            try {
                $service->deactivate($admin, $user, 1, $reason);
                $this->fail('Unsafe transition accepted');
            } catch (ValidationException) {
                $this->assertSame('active', $user->fresh()->status->value);
            }
        }
        foreach (['invited', 'suspended', 'inactive'] as $status) {
            $target->forceFill(['status' => $status])->save();
            try {
                $service->deactivate($admin, $target, 1, 'Reason');
                $this->fail('Nonactive transition accepted');
            } catch (ValidationException) {
                $this->assertSame($status, $target->fresh()->status->value);
            }
        }
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertSame(1, User::where('role', 'administrator')->where('status', 'active')->count());
    }

    public function test_administrator_targets_and_fresh_authorization_preserve_an_active_operator(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create(['role' => 'administrator']);
        app(ManageAccountStatus::class)->deactivate($admin, $other, 1, 'Operator access removed');
        $this->assertSame(1, User::where('role', 'administrator')->where('status', 'active')->count());
        $this->signIn($other);
        try {
            app(ManageAccountStatus::class)->deactivate($other, $admin, 2, 'Remove last operator');
            $this->fail('Inactive actor accepted');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertTrue($admin->fresh()->isAdministrator());
        $this->signIn($admin);
        $page = Livewire::test(Users::class);
        $admin->forceFill(['credential_version' => 2])->save();
        $page->call('selectUser', $other->id)->assertForbidden();
        $this->assertDatabaseCount('admin_action_logs', 1);
    }

    public function test_deactivation_preserves_every_request_byte_and_profile(): void
    {
        $mentor = $this->requestMentor();
        $requester = $this->requester();
        $this->signIn($requester);
        $this->post('/mentors/'.$mentor->id.'/requests', $this->requestData($mentor))->assertOk();
        $record = MentorshipRequest::latest('id')->firstOrFail();
        $this->signIn($mentor->user);
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertRedirect();
        foreach (['pending', 'declined', 'cancelled', 'expired'] as $status) {
            $copy = $record->replicate();
            $copy->forceFill(['status' => $status])->save();
        }
        $before = DB::table('mentorship_requests')->orderBy('id')->get()->toJson();
        $profile = $mentor->fresh()->getRawOriginal();
        $admin = $this->administrator();
        app(ManageAccountStatus::class)->deactivate($admin, $mentor->user, 1, 'Private reason');
        $this->assertSame($before, DB::table('mentorship_requests')->orderBy('id')->get()->toJson());
        $this->assertSame($profile, $mentor->fresh()->getRawOriginal());
    }

    public function test_audit_failure_rolls_back_status_sessions_and_recovery(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        $token = Password::broker('users')->createToken($target);
        DB::table('sessions')->insert(['id' => 'rollback-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        Event::listen('eloquent.creating: App\\Models\\AdminActionLog', function ($entry) {
            if ($entry->action === 'account_deactivated') {
                throw new \RuntimeException('Owned audit failure');
            }
        });
        try {
            app(ManageAccountStatus::class)->deactivate($admin, $target, 1, 'Reason');
            $this->fail('Expected audit failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Owned audit failure', $e->getMessage());
        }
        $this->assertTrue($target->fresh()->isActive());
        $this->assertSame(1, $target->fresh()->credential_version);
        $this->assertDatabaseHas('sessions', ['id' => 'rollback-session']);
        $this->assertTrue(Password::broker('users')->tokenExists($target, $token));
    }

    public function test_competing_administrators_cannot_deactivate_the_last_active_operator(): void
    {
        $a = $this->administrator();
        $b = User::factory()->create(['role' => 'administrator']);
        $this->assertSame(0, DB::transactionLevel());
        $file = tempnam(sys_get_temp_dir(), 'trophy-account-race-');
        chmod($file, 0600);
        file_put_contents($file, json_encode(['actors' => [$a->id, $b->id], 'targets' => [$b->id, $a->id]]));
        $workers = [];
        try {
            foreach ([0, 1] as $index) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/account-status-race-worker.php'), $file, (string) $index], base_path(),
                    ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'trophy_testing', 'DB_URL' => '',
                        'APP_CONFIG_CACHE' => $file.'.config', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (! is_file($file.'.ready0') || ! is_file($file.'.ready1')) {
                foreach ($workers as $worker) {
                    $worker->checkTimeout();
                    $this->assertTrue($worker->isRunning(), $worker->getErrorOutput());
                }
                $this->assertLessThan($deadline, microtime(true));
                usleep(10000);
            }
            file_put_contents($file.'.go', 'go');
            $outcomes = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $outcomes[] = trim($worker->getOutput());
            }
            sort($outcomes);
            $this->assertSame(['denied', 'success'], $outcomes);
            $this->assertSame(1, User::where('role', 'administrator')->where('status', 'active')->count());
            $this->assertDatabaseCount('admin_action_logs', 1);
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            foreach ([$file, $file.'.ready0', $file.'.ready1', $file.'.go'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_users_workspace_projects_honest_current_completeness_for_every_role(): void
    {
        $student = $this->requester();
        $startup = $this->requester('startup');
        $mentor = $this->requestMentor();
        $missing = User::factory()->create(['role' => 'mentor', 'name' => 'Missing profile']);
        $admin = $this->administrator();
        $page = Livewire::test(Users::class)->assertSee('Profile completeness');
        $rows = $page->viewData('users')->items();
        $byId = collect($rows)->keyBy('id');
        foreach ([$student->id, $startup->id, $mentor->user_id] as $id) {
            $this->assertSame('Complete', $byId[$id]['completeness']);
        }
        $this->assertSame('N/A', $byId[$admin->id]['completeness']);
        $this->assertSame('Incomplete', $byId[$missing->id]['completeness']);
        $this->assertSame($student->studentProfile->full_name, $byId[$student->id]['name']);
        $this->assertSame(['id', 'name', 'email', 'role', 'status', 'institution', 'completeness'], array_keys($byId[$student->id]));
        foreach (['requester-private@example.test', 'mentor-private@example.test', '+381 1111', '+381 2222', 'Helping founders'] as $private) {
            $page->assertDontSee($private);
        }
        $student->studentProfile->forceFill(['goals' => null, 'completed_at' => now()])->save();
        DB::table('industry_domains')->where('id', $startup->startupProfile->industry_domain_id)->update(['active' => false]);
        DB::table('support_types')->whereIn('id', $mentor->supportTypes()->pluck('support_types.id'))->update(['active' => false]);
        $byId = collect(Livewire::test(Users::class)->viewData('users')->items())->keyBy('id');
        foreach ([$student->id, $startup->id, $mentor->user_id] as $id) {
            $this->assertSame('Incomplete', $byId[$id]['completeness']);
        }
    }

    public function test_role_status_literal_search_and_stable_bounded_pages(): void
    {
        $this->administrator();
        foreach (['student', 'startup', 'mentor', 'administrator'] as $role) {
            foreach (['active', 'inactive', 'invited', 'suspended'] as $status) {
                $user = User::factory()->create(['name' => 'Filter '.$role.' '.$status, 'role' => $role, 'status' => $status]);
                $page = Livewire::test(Users::class)->set('role', $role)->set('status', $status)->call('applyFilters');
                $ids = collect($page->viewData('users')->items())->pluck('id')->all();
                $this->assertContains($user->id, $ids);
                foreach ($page->viewData('users') as $row) {
                    $this->assertSame($role, $row['role']);
                    $this->assertSame($status, $row['status']);
                }
            }
        }
        $student = $this->requester();
        $student->studentProfile->update(['full_name' => 'Literal %_ Display']);
        $page = Livewire::test(Users::class)->set('search', '%_')->call('applyFilters');
        $this->assertSame([$student->id], collect($page->viewData('users')->items())->pluck('id')->all());
        $page->set('search', 'DISPLAY')->call('applyFilters');
        $this->assertSame([$student->id], collect($page->viewData('users')->items())->pluck('id')->all());
        $page->set('search', strtoupper($student->email))->call('applyFilters');
        $this->assertSame([$student->id], collect($page->viewData('users')->items())->pluck('id')->all());
        $ids = User::factory()->count(23)->create(['name' => 'Equal page name'])->pluck('id')->all();
        $page->set('search', 'Equal page name')->call('applyFilters');
        $this->assertSame(array_slice($ids, 0, 20), collect($page->viewData('users')->items())->pluck('id')->all());
        $page->set('page', 2);
        $this->assertSame(array_slice($ids, 20), collect($page->viewData('users')->items())->pluck('id')->all());
        $this->assertStringContainsString('search=Equal', $page->viewData('users')->url(1));
        $page->set('search', 'Nobody matches')->call('applyFilters')->assertSet('page', 1)->assertSee('No users found');
        $page->set('role', ['bad'])->set('status', ['bad'])->set('search', ['bad'])->set('page', -1)
            ->assertSet('role', 'all')->assertSet('status', 'all')->assertSet('search', '')->assertSet('page', 1);
    }

    public function test_user_workspace_is_denied_to_guests_and_every_nonadmin_role(): void
    {
        $this->get('/admin/users')->assertRedirect('/admin/login');
        foreach (['student', 'startup', 'mentor'] as $role) {
            $this->signIn(User::factory()->create(['role' => $role]));
            $this->get('/admin/users')->assertForbidden();
        }
    }

    public function test_restore_changes_only_status_and_requires_fresh_login(): void
    {
        $target = User::factory()->create(['password' => 'Known-password-123!']);
        $admin = $this->administrator();
        app(ManageAccountStatus::class)->deactivate($admin, $target, 1, 'PRIVATE RESTORE REASON');
        $page = Livewire::test(Users::class)->assertSee('Restore access');
        $before = $target->fresh()->getRawOriginal();
        $page->call('selectUser', $target->id)->call('restore')->assertHasNoErrors()->assertSee('Account restored');
        $after = $target->fresh()->getRawOriginal();
        unset($before['status'], $before['updated_at'], $after['status'], $after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame(2, $target->fresh()->credential_version);
        $this->assertDatabaseHas('admin_action_logs', ['action' => 'account_restored', 'target_user_id' => $target->id, 'actor_id' => $admin->id]);
        $events = AdminActionLog::where('target_user_id', $target->id)->orderBy('id')->get();
        $this->assertSame(['account_deactivated', 'account_restored'], $events->pluck('action')->all());
        foreach ($events as $event) {
            $this->assertSame($admin->id, $event->actor_id);
            $this->assertSame($admin->id, $event->performed_by);
            $this->assertNotNull($event->created_at);
        }
        $this->assertSame('PRIVATE RESTORE REASON', $events[0]->note);
        $this->assertNull($events[1]->note);
        $this->signIn($target); // Still carries pre-deactivation version 1.
        $this->get('/account')->assertRedirect(route('login'));
        auth()->logout();
        $this->post('/login', ['email' => $target->email, 'password' => 'Known-password-123!'])->assertRedirect('/account');
        $this->assertAuthenticatedAs($target);
        $this->assertSame(2, session('credential_version'));
    }

    public function test_two_live_database_cookie_sessions_lose_access_and_stay_revoked_after_restore(): void
    {
        config(['session.driver' => 'database', 'session.serialization' => 'json']);
        $target = User::factory()->create();
        $devices = [];
        $switch = function ($id) {
            Auth::forgetGuards();
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            $this->withCookie(config('session.cookie'), $id);
        };
        foreach ([1, 2] as $device) {
            $id = Str::random(40);
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $target->id,
                'payload' => base64_encode(json_encode(['_token' => Str::random(40),
                    Auth::guard()->getName() => $target->id, 'credential_version' => 1])), 'last_activity' => time()]);
            $devices[] = $id;
            $switch($id);
            $this->get('/account/settings')->assertOk();
        }
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin);
        $service = app(ManageAccountStatus::class);
        $service->deactivate($admin, $target, 1, 'Private multi-device reason');
        foreach ($devices as $id) {
            $this->assertDatabaseMissing('sessions', ['id' => $id, 'user_id' => $target->id]);
            $switch($id);
            $this->get('/account/settings')->assertRedirect('/login');
        }
        $this->actingAs($admin);
        $service->restore($admin, $target, 1);
        foreach ($devices as $id) {
            $switch($id);
            $this->get('/account/settings')->assertRedirect('/login');
        }
    }

    public function test_restore_never_repairs_independent_mentor_publication_conditions(): void
    {
        foreach ([[], ['approval_status' => 'pending'], ['public_consent_at' => null], ['consent_withdrawn_at' => now()],
            ['hidden_at' => now(), 'hide_reason' => 'Prior hiding'], ['biography' => null], ['availability' => 'not_accepting_requests']] as $facts) {
            $mentor = $this->requestMentor($facts);
            $publication = app(MentorPublication::class);
            $wasPublic = $publication->isPublic($mentor);
            $before = $mentor->fresh()->getRawOriginal();
            $admin = $this->administrator();
            app(ManageAccountStatus::class)->deactivate($admin, $mentor->user, 1, 'Private publication reason');
            $this->assertFalse($publication->isPublic($mentor));
            app(ManageAccountStatus::class)->restore($admin, $mentor->user, 1);
            $this->assertSame($before, $mentor->fresh()->getRawOriginal());
            $this->assertSame($wasPublic, $publication->isPublic($mentor));
        }
        $mentor = $this->requestMentor();
        $mentor->user->forceFill(['email_verified_at' => null])->save();
        $admin = $this->administrator();
        app(ManageAccountStatus::class)->deactivate($admin, $mentor->user, 1, 'Reason');
        app(ManageAccountStatus::class)->restore($admin, $mentor->user, 1);
        $this->assertFalse(app(MentorPublication::class)->isPublic($mentor));
    }

    public function test_disabled_guidance_uses_safe_support_contact_and_never_internal_reason(): void
    {
        $target = User::factory()->create();
        $admin = $this->administrator();
        app(ManageAccountStatus::class)->deactivate($admin, $target, 1, 'INTERNAL REASON SENTINEL');
        foreach (['support@example.test', '<script>bad</script>', null] as $support) {
            config(['trophy.support_email' => $support]);
            $this->signIn($target->fresh());
            $response = $this->get('/account')->assertForbidden()->assertSee('Your account is not available')
                ->assertDontSee('INTERNAL REASON SENTINEL')->assertDontSee('<script>bad</script>', false);
            if ($support === 'support@example.test') {
                $response->assertSee($support);
            }
        }
    }

    public function test_restore_rejects_active_invited_suspended_targets_and_stale_or_nonadmin_actors(): void
    {
        $admin = $this->administrator();
        $target = User::factory()->create();
        foreach (['active', 'invited', 'suspended'] as $status) {
            $target->forceFill(['status' => $status])->save();
            try {
                app(ManageAccountStatus::class)->restore($admin, $target, 1);
                $this->fail('Invalid restore accepted');
            } catch (ValidationException) {
                $this->assertSame($status, $target->fresh()->status->value);
            }
        }
        $target->forceFill(['status' => 'inactive'])->save();
        foreach (['version', 'role', 'status', 'identity'] as $change) {
            $actor = $this->administrator();
            if ($change === 'identity') {
                $this->signIn($target);
            } else {
                $actor->forceFill(match ($change) {
                    'version' => ['credential_version' => 2], 'role' => ['role' => 'student'], 'status' => ['status' => 'inactive'],
                })->save();
            }
            try {
                app(ManageAccountStatus::class)->restore($actor, $target, 1);
                $this->fail('Unauthorized restore accepted');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('admin_action_logs', 0);
    }
}
