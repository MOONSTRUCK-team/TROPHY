<?php

namespace Tests\Feature;

use App\Filament\Pages\Users;
use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class AdministrationUserTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase {
        refreshDatabase as private refreshTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('User administration tests require trophy_testing.');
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
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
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
        $record = \App\Models\MentorshipRequest::latest('id')->firstOrFail();
        $this->signIn($mentor->user);
        $this->post('/mentorship-requests/'.$record->id.'/accept')->assertRedirect();
        foreach (['pending', 'declined', 'cancelled', 'expired'] as $status) {
            $copy = $record->replicate();
            $copy->forceFill(['status' => $status, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()])->save();
        }
        $before = DB::table('mentorship_requests')->orderBy('id')->get()->toJson();
        $profile = $mentor->fresh()->getRawOriginal();
        $admin = $this->administrator();
        app(ManageAccountStatus::class)->deactivate($admin, $mentor->user, 1, 'Private reason');
        $this->assertSame($before, DB::table('mentorship_requests')->orderBy('id')->get()->toJson());
        $this->assertSame($profile, $mentor->fresh()->getRawOriginal());
    }
}
