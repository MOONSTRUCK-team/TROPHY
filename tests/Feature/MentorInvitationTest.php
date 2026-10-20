<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Filament\Pages\MentorInvitations;
use App\Jobs\SendMentorMail;
use App\Mail\MentorInvitationMail;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\User;
use App\Services\Accounts\ChangeLoginEmail;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\MentorMailDelivery;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\ReviewMentorProfile;
use App\Support\MentorInvitationDestination;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorInvitationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    protected function tearDown(): void
    {
        try {
            // These committed fixtures exercise after-commit queue dispatch. Remove only
            // disposable test history before DatabaseMigrations restores the historical
            // account-only NOT NULL contract; production rollback must refuse data loss.
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('mentor_mail_attempts')->delete();
                // Delete dependent disposable fixture events before their issuance rows.
                foreach (DB::table('admin_action_logs')->whereNotNull('invitation_id')->orderByDesc('id')->pluck('id') as $auditId) {
                    DB::table('admin_action_logs')->where('id', $auditId)->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function invitation(array $attributes = []): array
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $token = bin2hex(random_bytes(32));
        $invitation = new MentorInvitation;
        $invitation->forceFill(array_merge([
            'purpose' => 'invitation', 'email' => fake()->unique()->safeEmail(),
            'full_name' => '<script>Invited mentor</script>', 'internal_notes' => 'INTERNAL INVITATION SECRET',
            'authorizing_admin_id' => $admin->id, 'token_hash' => hash('sha256', $token),
            'generation' => 1, 'expires_at' => now()->addDays(14),
        ], $attributes))->save();

        return [$invitation, $token];
    }

    private function landingUrl(MentorInvitation $invitation, string $token, int $generation = 1): string
    {
        return '/mentor-invitations/'.$invitation->id.'?'.http_build_query([
            'token' => $token, 'generation' => $generation,
        ]);
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => $admin->credential_version]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    private function issue(?string $email = null): MentorInvitation
    {
        return app(ManageMentorInvitation::class)->issue($this->administrator(), $email ?? fake()->unique()->safeEmail(),
            '<script>Invited mentor</script>', 1, 'INTERNAL INVITATION SECRET');
    }

    private function queuedJob(): SendMentorMail
    {
        $payload = json_decode(DB::table('jobs')->orderByDesc('id')->first()->payload, true, flags: JSON_THROW_ON_ERROR);

        return unserialize(Crypt::decrypt($payload['data']['command']));
    }

    public function test_new_recipient_accepts_once_into_a_fixed_identity_hidden_partial_mentor_draft(): void
    {
        [$invitation, $token] = $this->invitation(['email' => 'new.mentor@example.test', 'full_name' => 'Invited Mentor']);
        $password = 'New-mentor-password-123';
        $data = ['token' => $token, 'generation' => 1, 'password' => $password,
            'password_confirmation' => $password, 'privacy' => '1',
            // Request identity and privileged profile state cannot override the invitation.
            'email' => 'attacker@example.test', 'role' => 'administrator', 'approval_status' => 'approved'];

        $this->post('/mentor-invitations/'.$invitation->id, $data)
            ->assertRedirect(route('account.mentor'))->assertSessionHasNoErrors();

        $mentor = User::where('email', $invitation->email)->sole();
        $this->assertSame('mentor', $mentor->role->value);
        $this->assertTrue($mentor->isActive());
        $this->assertTrue(Hash::check($password, $mentor->password));
        $this->assertTrue($mentor->hasVerifiedEmail());
        $this->assertNotNull($mentor->privacy_accepted_at);
        $this->assertAuthenticatedAs($mentor);
        $profile = $mentor->mentorProfile()->sole();
        $this->assertSame('invitation', $profile->joining_path);
        $this->assertSame($invitation->authorizing_admin_id, $profile->authorizing_admin_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->approved_at);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertSame($mentor->id, $invitation->fresh()->target_user_id);
        $this->assertSame($profile->id, $invitation->fresh()->mentor_profile_id);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.test']);
        $this->assertStringNotContainsString($token, serialize(session()->all()));

        $before = $mentor->fresh()->getRawOriginal();
        $this->post('/mentor-invitations/'.$invitation->id, $data)->assertStatus(410);
        $this->assertSame($before, $mentor->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
    }

    public function test_existing_mentor_acceptance_preserves_password_role_credentials_and_approved_history(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'accepted.existing@example.test', 'password' => 'Existing-password-123']);
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $profile = $mentor->mentorProfile;
        $profile->forceFill(['approval_status' => 'approved', 'approved_at' => now(), 'hidden_at' => now()])->save();
        [$invitation, $token] = $this->invitation(['email' => $mentor->email, 'target_user_id' => $mentor->id, 'mentor_profile_id' => $profile->id]);
        $before = $mentor->fresh()->getRawOriginal();
        $approvedAt = $profile->approved_at->toISOString();
        $hiddenAt = $profile->hidden_at->toISOString();

        $this->actingAs($mentor)->withSession(['credential_version' => $mentor->credential_version])
            ->post('/mentor-invitations/'.$invitation->id, ['token' => $token, 'generation' => 1,
                'password' => 'Injected-reset-password-123', 'role' => 'administrator'])
            ->assertRedirect(route('account.mentor'))->assertSessionHasNoErrors();

        $this->assertSame($before, $mentor->fresh()->getRawOriginal());
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertSame($approvedAt, $profile->fresh()->approved_at->toISOString());
        $this->assertSame($hiddenAt, $profile->fresh()->hidden_at->toISOString());
        $this->assertNull($profile->fresh()->public_consent_at);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_existing_mentor_login_resumes_only_the_validated_invitation_without_storing_bearer_secret(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'resume@example.test', 'password' => 'Existing-password-123']);
        [$invitation, $token] = $this->invitation(['email' => $mentor->email, 'target_user_id' => $mentor->id]);
        $landing = $this->get($this->landingUrl($invitation, $token))->assertOk();
        $this->withCookie(MentorInvitationDestination::COOKIE, $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue());
        $this->assertStringNotContainsString($token, serialize(session()->all()));

        $this->post(route('login.store'), ['email' => strtoupper($mentor->email), 'password' => 'Existing-password-123',
            'redirect' => 'https://attacker.example.test', 'invitation_id' => 999999])
            ->assertRedirect('/mentor-invitations/'.$invitation->id);

        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->get('/mentor-invitations/'.$invitation->id)->assertOk()->assertSee('Accept invitation')
            ->assertDontSee('type="password"', false);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertFalse($mentor->fresh()->hasVerifiedEmail());
    }

    private function acceptanceData(string $token, int $generation = 1): array
    {
        return ['token' => $token, 'generation' => $generation, 'password' => 'New-mentor-password-123',
            'password_confirmation' => 'New-mentor-password-123', 'privacy' => '1'];
    }

    private function completeInvitationData(): array
    {
        $data = ['full_name' => 'Completed invited mentor', 'organization' => 'Research lab',
            'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products.',
            'contact_email' => 'private.contact@example.test', 'availability' => 'available'];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId(['name' => 'Invitation '.$table,
                'active' => true, 'created_at' => now(), 'updated_at' => now()])];
        }

        return $data;
    }

    public function test_consumed_invitation_authorization_survives_verified_login_email_correction(): void
    {
        $invitation = $this->issue('original.invitation@example.test');
        $token = $this->queuedJob()->invitationToken;
        $creatorId = $invitation->authorizing_admin_id;
        Auth::logout();
        $this->post('/mentor-invitations/'.$invitation->id, $this->acceptanceData($token))->assertRedirect(route('account.mentor'));
        $mentor = User::where('email', $invitation->email)->sole();
        $this->administrator();
        app(ChangeLoginEmail::class)->execute($mentor, 'corrected.invitation@example.test', true, 'Identity checked correction');
        $mentor->refresh();
        Auth::logout();
        $this->post('/login', ['email' => $mentor->email, 'password' => 'New-mentor-password-123'])->assertRedirect(route('account'));
        $this->put(route('account.mentor.save'), $this->completeInvitationData() + ['public_display_consent' => true])->assertSessionHasNoErrors();
        $profile = $mentor->mentorProfile()->sole();
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $mentor->id, 'hash' => sha1($mentor->email)]))
            ->assertRedirect(route('verification.notice'));
        $this->put(route('account.mentor.save'), [])->assertSessionHasNoErrors();
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertSame($creatorId, $profile->fresh()->approved_by);
        $this->assertTrue(app(MentorPublication::class)->isPublic($profile));
        $this->assertSame('original.invitation@example.test', $invitation->fresh()->email);
        $approval = AdminActionLog::where('action', 'mentor_invitation_approved')->sole();
        $this->assertSame($creatorId, $approval->actor_id);
        $this->assertSame($mentor->id, $approval->performed_by);
        $this->assertSame($invitation->id, $approval->invitation_id);
        $this->assertSame(AdminActionLog::where('action', 'mentor_invitation_issued')->sole()->id, $approval->issuance_id);
    }

    public function test_wrong_account_signout_preserves_invitation_proof_through_actual_recipient_login_and_acceptance(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'continuation.mentor@example.test', 'password' => 'Existing-password-123']);
        $invitation = $this->issue($mentor->email);
        $token = $this->queuedJob()->invitationToken;
        $wrong = User::factory()->create();
        $this->actingAs($wrong)->withSession(['credential_version' => $wrong->credential_version]);
        $landing = $this->get($this->landingUrl($invitation, $token))->assertOk()->assertSee('Sign out');
        $this->withCookie(MentorInvitationDestination::COOKIE, $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue());
        $this->from('/mentor-invitations/'.$invitation->id)->post('/logout')->assertRedirect('/mentor-invitations/'.$invitation->id);
        $this->assertGuest();
        $this->assertSame($invitation->id, session(MentorInvitationDestination::SESSION));
        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->get('/mentor-invitations/'.$invitation->id)->assertOk()->assertSee('Log in to accept invitation');
        $this->post('/login', ['email' => $mentor->email, 'password' => 'Existing-password-123'])->assertRedirect('/mentor-invitations/'.$invitation->id);
        $this->get('/mentor-invitations/'.$invitation->id)->assertOk()->assertSee('Accept invitation');
        $this->post('/mentor-invitations/'.$invitation->id)->assertRedirect(route('account.mentor'));
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertAuthenticatedAs($mentor);
    }

    public function test_invitation_signout_discards_tampered_expired_stale_and_purpose_mismatched_proof(): void
    {
        foreach (['tampered', 'expired', 'generation', 'cancelled', 'purpose', 'session_id'] as $invalid) {
            $invitation = $this->issue();
            $token = $this->queuedJob()->invitationToken;
            $wrong = User::factory()->create();
            $this->actingAs($wrong)->withSession(['credential_version' => $wrong->credential_version]);
            $landing = $this->get($this->landingUrl($invitation, $token))->assertOk();
            $this->withCookie(MentorInvitationDestination::COOKIE, $invalid === 'tampered' ? 'tampered-proof' : $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue());
            match ($invalid) {
                'expired' => $this->travel(61)->minutes(),
                'generation' => $invitation->forceFill(['generation' => 2])->save(),
                'cancelled' => $invitation->forceFill(['cancelled_at' => now()])->save(),
                'purpose' => DB::table('mentor_invitations')->where('id', $invitation->id)->update(['purpose' => 'activation']),
                'session_id' => $this->withSession([MentorInvitationDestination::SESSION => 999999]),
                default => null,
            };
            $this->post('/logout', ['return' => 'https://attacker.example/collect', 'invitation_id' => $invitation->id])->assertRedirect(route('home'));
            $this->assertGuest();
            $this->assertNull(session(MentorInvitationDestination::SESSION), $invalid);
            $this->assertNull(session('credential_version'));
            $this->assertStringNotContainsString($token, serialize(session()->all()));
            $this->assertNull($invitation->fresh()->accepted_at);
            $this->get('/mentor-invitations/'.$invitation->id)->assertStatus(410);
        }
    }

    public function test_consumed_invitation_completion_refuses_missing_consumption_issuance_link(): void
    {
        $invitation = $this->issue();
        $token = $this->queuedJob()->invitationToken;
        Auth::logout();
        $this->post('/mentor-invitations/'.$invitation->id, $this->acceptanceData($token))->assertRedirect(route('account.mentor'));
        $mentor = User::where('email', $invitation->email)->sole();
        DB::table('admin_action_logs')->where('action', 'mentor_invitation_accepted')->update(['issuance_id' => null]);
        $this->put(route('account.mentor.save'), $this->completeInvitationData() + ['public_display_consent' => true])->assertSessionHasNoErrors();
        $profile = $mentor->mentorProfile()->sole();
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->assertNull($profile->approved_by);
    }

    public function test_partial_acceptance_can_finish_after_login_with_original_inviter_and_mentor_performer_once(): void
    {
        $invitation = $this->issue('finish.later@example.test');
        $token = $this->queuedJob()->invitationToken;
        $originalAdmin = $invitation->authorizing_admin_id;
        $issuance = AdminActionLog::where('action', 'mentor_invitation_issued')->sole();
        auth()->logout();
        $this->post('/mentor-invitations/'.$invitation->id, $this->acceptanceData($token))->assertRedirect(route('account.mentor'));
        $mentor = User::where('email', $invitation->email)->sole();
        $this->put(route('account.mentor.save'), ['organization' => 'Saved progress'])->assertSessionHasNoErrors();
        $profile = $mentor->mentorProfile()->sole();
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame($originalAdmin, $profile->authorizing_admin_id);
        $this->assertDatabaseMissing('admin_action_logs', ['action' => 'mentor_invitation_approved']);

        $this->post(route('logout'))->assertRedirect();
        $this->post(route('login.store'), ['email' => $mentor->email, 'password' => 'New-mentor-password-123'])->assertRedirect(route('account'));
        $data = $this->completeInvitationData();
        // Completeness alone never supplies public consent or approval.
        $this->put(route('account.mentor.save'), $data)->assertSessionHasNoErrors();
        $this->assertSame(MentorApprovalStatus::Draft, $profile->fresh()->approval_status);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->put(route('account.mentor.save'), ['public_display_consent' => '1'])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame(MentorApprovalStatus::Approved, $profile->approval_status);
        $this->assertSame($originalAdmin, $profile->approved_by);
        $this->assertNotNull($profile->mentor_checked_at);
        $this->assertTrue(app(MentorPublication::class)->isPublic($profile));
        $approval = AdminActionLog::where('action', 'mentor_invitation_approved')->sole();
        $this->assertSame($originalAdmin, $approval->actor_id);
        $this->assertSame($mentor->id, $approval->performed_by);
        $this->assertSame($invitation->id, $approval->invitation_id);
        $this->assertSame($issuance->id, $approval->issuance_id);
        $this->assertSame($profile->content_version, $approval->reviewed_content_version);
        $approvedAt = $profile->approved_at->toISOString();
        $this->put(route('account.mentor.save'), ['biography' => 'Updated approved biography.'])->assertSessionHasNoErrors();
        $this->assertSame($approvedAt, $profile->fresh()->approved_at->toISOString());
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_invitation_approved')->count());
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
    }

    public function test_acceptance_rechecks_token_generation_purpose_expiry_and_terminal_state_without_identity_writes(): void
    {
        foreach (['wrong_token', 'generation', 'expired', 'cancelled', 'accepted', 'activated', 'purpose', 'missing_token'] as $case) {
            [$invitation, $token] = $this->invitation(match ($case) {
                'generation' => ['generation' => 2], 'expired' => ['expires_at' => now()],
                'cancelled' => ['cancelled_at' => now()], 'accepted' => ['accepted_at' => now()],
                'activated' => ['activated_at' => now()], 'purpose' => ['purpose' => 'activation'], default => [],
            });
            $before = $invitation->fresh()->getRawOriginal();
            $data = $this->acceptanceData($case === 'wrong_token' ? str_repeat('0', 64) : $token);
            if ($case === 'missing_token') {
                unset($data['token']);
            }
            $this->post('/mentor-invitations/'.$invitation->id, $data)->assertStatus(410)
                ->assertSee('This link is unavailable')->assertDontSee($invitation->email)->assertDontSee($token);
            $this->assertSame($before, $invitation->fresh()->getRawOriginal(), $case);
            $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
        }
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
    }

    public function test_new_acceptance_requires_confirmed_long_password_and_separate_privacy_without_flashing_secrets(): void
    {
        [$invitation, $token] = $this->invitation();
        foreach ([['password' => 'short', 'password_confirmation' => 'short'],
            ['password_confirmation' => 'different'], ['privacy' => '0']] as $invalid) {
            $this->from('/mentor-invitations/'.$invitation->id)->post('/mentor-invitations/'.$invitation->id,
                array_replace($this->acceptanceData($token), $invalid))->assertSessionHasErrors();
            $this->assertNull($invitation->fresh()->accepted_at);
            $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
            foreach (['token', 'password', 'password_confirmation'] as $secret) {
                $this->assertArrayNotHasKey($secret, session()->getOldInput());
            }
            $this->assertStringNotContainsString($token, serialize(session()->all()));
        }
    }

    public function test_existing_acceptance_denies_guest_wrong_identity_role_inactive_rejected_and_stale_credentials(): void
    {
        foreach (['guest', 'wrong_identity', 'student', 'inactive', 'suspended', 'rejected', 'credentials', 'email'] as $case) {
            $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => fake()->unique()->safeEmail(), 'password' => 'Existing-password-123']);
            $mentor->forceFill(['email_verified_at' => null])->save();
            [$invitation, $token] = $this->invitation(['email' => $mentor->email, 'target_user_id' => $mentor->id,
                'mentor_profile_id' => $mentor->mentorProfile->id]);
            $this->actingAs($mentor)->withSession(['credential_version' => 1]);
            match ($case) {
                'guest' => auth()->logout(),
                'wrong_identity' => $this->actingAs(User::factory()->create(['role' => 'mentor'])),
                'student' => $mentor->forceFill(['role' => 'student'])->save(),
                'inactive', 'suspended' => $mentor->forceFill(['status' => $case])->save(),
                'rejected' => $mentor->mentorProfile->forceFill(['approval_status' => 'rejected'])->save(),
                'credentials' => $mentor->forceFill(['credential_version' => 2])->save(),
                'email' => $mentor->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
            };
            $before = $mentor->fresh()->getRawOriginal();
            $profileBefore = $mentor->mentorProfile->fresh()->getRawOriginal();
            $this->post('/mentor-invitations/'.$invitation->id, $this->acceptanceData($token))->assertStatus(410);
            $this->assertNull($invitation->fresh()->accepted_at, $case);
            $this->assertSame($before, $mentor->fresh()->getRawOriginal(), $case);
            $this->assertSame($profileBefore, $mentor->mentorProfile->fresh()->getRawOriginal(), $case);
        }
        $this->assertSame(0, AdminActionLog::where('action', 'mentor_invitation_accepted')->count());
    }

    public function test_rejected_mentor_must_be_explicitly_reopened_after_issue_before_acceptance(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'rejected.after.issue@example.test', 'password' => 'Existing-password-123']);
        $invitation = $this->issue($mentor->email);
        $token = $this->queuedJob()->invitationToken;
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        $profile = $mentor->mentorProfile;
        $profile->forceFill(['approval_status' => 'rejected'])->save();
        $this->actingAs($mentor)->withSession(['credential_version' => 1]);
        $this->post('/mentor-invitations/'.$invitation->id, ['token' => $token, 'generation' => 1])->assertStatus(410);
        $this->assertSame(MentorApprovalStatus::Rejected, $profile->fresh()->approval_status);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        app(ReviewMentorProfile::class)->reopen($admin, $profile, $profile->content_version, 1);
        $this->actingAs($mentor)->withSession(['credential_version' => 1]);
        $this->post('/mentor-invitations/'.$invitation->id, ['token' => $token, 'generation' => 1])->assertRedirect(route('account.mentor'));
        $this->assertSame(MentorApprovalStatus::Draft, $profile->fresh()->approval_status);
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_existing_acceptance_only_verifies_fixed_login_email_and_ignores_password_setup(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'fixed.login@example.test', 'password' => 'Existing-password-123']);
        $profile = $mentor->mentorProfile;
        $profile->update(['contact_email' => 'private.contact@example.test']);
        [$invitation, $token] = $this->invitation(['email' => $mentor->email]);
        $hash = $mentor->password;
        $this->actingAs($mentor)->withSession(['credential_version' => 1]);
        $this->post('/mentor-invitations/'.$invitation->id, ['token' => $token, 'generation' => 1,
            'password' => ['invalid', 'ignored'], 'email' => 'attacker@example.test'])->assertRedirect(route('account.mentor'));
        $this->assertSame($hash, $mentor->fresh()->password);
        $this->assertSame('fixed.login@example.test', $mentor->fresh()->email);
        $this->assertTrue($mentor->fresh()->hasVerifiedEmail());
        $this->assertSame('private.contact@example.test', $profile->fresh()->contact_email);
        $this->assertSame(1, $mentor->fresh()->credential_version);
        $this->assertSame('mentor', $mentor->fresh()->role->value);
    }

    public function test_new_acceptance_uses_encrypted_http_only_proof_cookie_and_rotates_authenticated_session(): void
    {
        [$invitation, $token] = $this->invitation();
        $landing = $this->get($this->landingUrl($invitation, $token))->assertOk()->assertDontSee($token);
        $cookie = $landing->getCookie(MentorInvitationDestination::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertStringNotContainsString($token, $cookie->getValue());
        $this->assertSame($invitation->id, session(MentorInvitationDestination::SESSION));
        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->withCookie(MentorInvitationDestination::COOKIE, $cookie->getValue());
        $sessionId = session()->getId();
        $csrf = session()->token();
        $data = $this->acceptanceData($token);
        unset($data['token'], $data['generation']);
        $this->post('/mentor-invitations/'.$invitation->id, $data)->assertRedirect(route('account.mentor'))
            ->assertCookieExpired(MentorInvitationDestination::COOKIE);
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrf, session()->token());
        $this->assertNull(session(MentorInvitationDestination::SESSION));
        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_safe_invitation_id_alone_and_untrusted_login_parameters_cannot_create_redemption_proof(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'no.proof@example.test', 'password' => 'Existing-password-123']);
        [$invitation] = $this->invitation(['email' => $mentor->email]);
        $this->withSession([MentorInvitationDestination::SESSION => $invitation->id]);
        $this->post(route('login.store'), ['email' => $mentor->email, 'password' => 'Existing-password-123',
            'invitation_id' => $invitation->id, 'redirect' => 'https://attacker.example.test'])->assertRedirect(route('account'));
        $this->post('/mentor-invitations/'.$invitation->id, [])->assertStatus(410);
        $this->get('/mentor-invitations/'.$invitation->id)->assertStatus(410);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertFalse($mentor->fresh()->hasVerifiedEmail());
    }

    public function test_existing_login_continuation_still_requires_original_proof_at_redemption(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'proof.redeem@example.test', 'password' => 'Existing-password-123']);
        [$invitation, $token] = $this->invitation(['email' => $mentor->email]);
        $landing = $this->get($this->landingUrl($invitation, $token))->assertOk();
        $proof = $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue();
        $this->withCookie(MentorInvitationDestination::COOKIE, $proof);
        $this->post(route('login.store'), ['email' => $mentor->email, 'password' => 'Existing-password-123'])
            ->assertRedirect('/mentor-invitations/'.$invitation->id);
        // A tampered or missing cookie cannot be replaced by the server-side destination ID.
        $this->withCookie(MentorInvitationDestination::COOKIE, 'tampered');
        $this->post('/mentor-invitations/'.$invitation->id, [])->assertStatus(410);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertFalse($mentor->fresh()->hasVerifiedEmail());
        $this->withSession([MentorInvitationDestination::SESSION => $invitation->id])
            ->withCookie(MentorInvitationDestination::COOKIE, $proof);
        $this->post('/mentor-invitations/'.$invitation->id, [])->assertRedirect(route('account.mentor'));
        $this->assertTrue($mentor->fresh()->hasVerifiedEmail());
    }

    public function test_regenerated_invitation_invalidates_previously_valid_login_continuation_and_mail(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'stale.proof@example.test', 'password' => 'Existing-password-123']);
        $invitation = $this->issue($mentor->email);
        $oldJob = $this->queuedJob();
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        auth()->logout();
        $landing = $this->get($this->landingUrl($invitation, $oldJob->invitationToken))->assertOk();
        $proof = $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue();
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        app(ManageMentorInvitation::class)->regenerate($admin, $invitation, 1, 1, true);
        auth()->logout();
        $this->withCookie(MentorInvitationDestination::COOKIE, $proof);
        $this->post(route('login.store'), ['email' => $mentor->email, 'password' => 'Existing-password-123'])->assertRedirect(route('account'));
        $this->post('/mentor-invitations/'.$invitation->id, [])->assertStatus(410);
        $this->assertFalse($mentor->fresh()->hasVerifiedEmail());
        $this->assertNull($invitation->fresh()->accepted_at);
        Mail::fake();
        $oldJob->handle();
        Mail::assertNothingSent();
        $this->assertSame('cancelled', MentorMailAttempt::where('generation', 1)->sole()->status);
    }

    public function test_newly_registered_mentor_must_login_before_accepting_and_keeps_existing_credentials(): void
    {
        [$invitation, $token] = $this->invitation(['email' => 'registered.since.issue@example.test']);
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => strtoupper($invitation->email), 'password' => 'Existing-password-123']);
        $hash = $mentor->password;
        $this->post('/mentor-invitations/'.$invitation->id, $this->acceptanceData($token))->assertStatus(410);
        $this->assertSame($hash, $mentor->fresh()->password);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->post(route('login.store'), ['email' => $mentor->email, 'password' => 'Existing-password-123'])->assertRedirect(route('account'));
        $this->post('/mentor-invitations/'.$invitation->id, ['token' => $token, 'generation' => 1])->assertRedirect(route('account.mentor'));
        $this->assertSame($hash, $mentor->fresh()->password);
        $this->assertSame($mentor->id, $invitation->fresh()->target_user_id);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_regenerate_and_resend_expired_invitation_rotate_digest_generation_and_fourteen_day_lifetime(): void
    {
        $this->travelTo(now()->startOfSecond());
        $invitation = $this->issue('resend.expired@example.test');
        $oldJob = $this->queuedJob();
        $originalAuthorizer = $invitation->authorizing_admin_id;
        $invitation->forceFill(['expires_at' => now()->subSecond()])->save();
        $admin = $this->administrator();
        $current = app(ManageMentorInvitation::class)->resend($admin, $invitation, 1, 1, true);
        $newJob = $this->queuedJob();
        $this->assertSame(2, $current->generation);
        $this->assertSame($originalAuthorizer, $current->authorizing_admin_id);
        $this->assertNotSame($oldJob->invitationToken, $newJob->invitationToken);
        $this->assertSame(hash('sha256', $newJob->invitationToken), $current->token_hash);
        $this->assertTrue(now()->addDays(14)->equalTo($current->expires_at));
        $this->assertSame('cancelled', MentorMailAttempt::where('generation', 1)->sole()->status);
        $this->assertSame('queued', MentorMailAttempt::where('generation', 2)->sole()->status);
        $audit = AdminActionLog::where('action', 'mentor_invitation_resent')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $oldJob->handle();
        Mail::assertNothingSent();
        $newJob->handle();
        Mail::assertSentCount(1);
        $this->assertSame('submitted', MentorMailAttempt::where('generation', 2)->sole()->status);
        auth()->logout();
        $this->get($this->landingUrl($current, $oldJob->invitationToken))->assertStatus(410);
        $this->get($this->landingUrl($current, $newJob->invitationToken, 2))->assertOk();
        $this->post('/mentor-invitations/'.$current->id, $this->acceptanceData($newJob->invitationToken, 2))->assertRedirect(route('account.mentor'));
        $this->assertNotNull($current->fresh()->accepted_at);
    }

    public function test_cancel_blocks_landing_acceptance_and_queued_mail_but_preserves_existing_identity(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'cancel.existing@example.test', 'password' => 'Existing-password-123']);
        $before = $mentor->fresh()->getRawOriginal();
        $invitation = $this->issue($mentor->email);
        $job = $this->queuedJob();
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        app(ManageMentorInvitation::class)->cancel($admin, $invitation, 1, 1, true);
        Mail::fake();
        $job->handle();
        Mail::assertNothingSent();
        $this->assertSame('cancelled', MentorMailAttempt::sole()->status);
        $this->assertSame($before, $mentor->fresh()->getRawOriginal());
        $this->assertSame(1, AdminActionLog::where('action', 'mentor_invitation_cancelled')->count());
        $this->actingAs($mentor)->withSession(['credential_version' => 1]);
        $this->get($this->landingUrl($invitation, $job->invitationToken))->assertStatus(410);
        $this->post('/mentor-invitations/'.$invitation->id, ['token' => $job->invitationToken, 'generation' => 1])->assertStatus(410);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertNotNull($invitation->fresh()->cancelled_at);
    }

    public function test_lifecycle_actions_require_fresh_admin_matching_generation_explicit_confirmation_and_open_state(): void
    {
        $invitation = $this->issue();
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        foreach (['resend', 'regenerate', 'cancel'] as $action) {
            foreach (['confirmation', 'generation', 'accepted', 'cancelled', 'purpose'] as $barrier) {
                $snapshot = $invitation->fresh()->getRawOriginal();
                match ($barrier) {
                    'accepted' => $invitation->forceFill(['accepted_at' => now()])->save(),
                    'cancelled' => $invitation->forceFill(['cancelled_at' => now()])->save(),
                    'purpose' => DB::table('mentor_invitations')->where('id', $invitation->id)->update(['purpose' => 'activation']),
                    default => null,
                };
                try {
                    app(ManageMentorInvitation::class)->$action($admin, $invitation, $barrier === 'generation' ? 99 : 1, 1, $barrier !== 'confirmation');
                    $this->fail('Lifecycle barrier must hold: '.$action.' '.$barrier);
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('invitation', $exception->errors());
                }
                DB::table('mentor_invitations')->where('id', $invitation->id)->update($snapshot);
                $invitation->refresh();
            }
        }
        $admin->forceFill(['credential_version' => 2])->save();
        foreach (['resend', 'regenerate', 'cancel'] as $action) {
            try {
                app(ManageMentorInvitation::class)->$action($admin, $invitation, 1, 1, true);
                $this->fail('Stale administrator credentials must fail.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame(1, $invitation->fresh()->generation);
        $this->assertNull($invitation->fresh()->cancelled_at);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('admin_action_logs', 1);
    }

    public function test_admin_resend_regenerate_and_cancel_controls_are_reachable_confirmed_and_generation_bound(): void
    {
        $invitation = $this->issue();
        $this->get('/admin/mentor-invitations')->assertOk()->assertSee('Resend invitation')
            ->assertSee('Regenerate invitation link')->assertSee('Cancel invitation')->assertSee('wire:confirm', false);
        Livewire::test(MentorInvitations::class)->call('resend', $invitation->id, 1, false)->assertHasErrors('invitation');
        Livewire::test(MentorInvitations::class)->call('resend', $invitation->id, 1, true)->assertHasNoErrors()->assertSee('Every previous link is invalid');
        Livewire::test(MentorInvitations::class)->call('regenerate', $invitation->id, 1, true)->assertHasErrors('invitation');
        Livewire::test(MentorInvitations::class)->call('regenerate', $invitation->id, 2, true)->assertHasNoErrors();
        Livewire::test(MentorInvitations::class)->call('cancel', $invitation->id, 3, true)->assertHasNoErrors()->assertSee('cancelled');
        $this->assertSame(3, $invitation->fresh()->generation);
        $this->assertNotNull($invitation->fresh()->cancelled_at);
        $this->assertDatabaseCount('mentor_mail_attempts', 3);
        $this->assertSame(0, MentorMailAttempt::where('status', 'queued')->count());
    }

    public function test_valid_fixed_recipient_landing_gives_new_account_guidance_without_mutation(): void
    {
        [$invitation, $token] = $this->invitation();
        $baseline = $invitation->fresh()->getRawOriginal();
        $users = User::count();
        $response = $this->get($this->landingUrl($invitation, $token));

        $response->assertOk()->assertSee($invitation->email)->assertSee('Create mentor account')
            ->assertSee(e($invitation->full_name), false)->assertDontSee($invitation->full_name, false)
            ->assertDontSee('INTERNAL INVITATION SECRET')->assertDontSee($token);
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame($baseline, $invitation->fresh()->getRawOriginal());
        $this->assertSame($users, User::count());
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertStringNotContainsString($token, serialize(session()->all()));
    }

    public function test_existing_mentor_landing_gives_login_guidance_without_reset_verification_or_consent(): void
    {
        $mentor = User::factory()->create(['role' => 'mentor', 'email_verified_at' => null]);
        [$invitation, $token] = $this->invitation(['email' => $mentor->email, 'target_user_id' => $mentor->id]);
        $baseline = $mentor->fresh()->getRawOriginal();

        $this->get($this->landingUrl($invitation, $token))->assertOk()
            ->assertSee($mentor->email)->assertSee('Log in to accept invitation')
            ->assertDontSee('Create mentor account')->assertDontSee('type="password"', false);
        $this->assertSame($baseline, $mentor->fresh()->getRawOriginal());
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_terminal_wrong_generation_purpose_and_invalid_landing_responses_are_generic_and_private(): void
    {
        foreach (['expired', 'cancelled', 'accepted', 'activation', 'wrong_token', 'wrong_generation'] as $invalid) {
            $attributes = match ($invalid) {
                'expired' => ['expires_at' => now()],
                'cancelled' => ['cancelled_at' => now()],
                'accepted' => ['accepted_at' => now()],
                'activation' => ['purpose' => 'activation'],
                default => [],
            };
            [$invitation, $token] = $this->invitation($attributes);
            $response = $this->get($this->landingUrl($invitation, $invalid === 'wrong_token' ? 'incorrect-secret' : $token, $invalid === 'wrong_generation' ? 2 : 1));
            $response->assertStatus(410)->assertSee('This link is unavailable')
                ->assertDontSee($invitation->email)->assertDontSee('INTERNAL INVITATION SECRET')->assertDontSee($token);
            $response->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $invalid);
        }
    }

    public function test_administrator_invitation_page_separates_lifecycle_from_mail_transport(): void
    {
        [$invitation] = $this->invitation();
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        $this->actingAs($admin)->withSession(['credential_version' => $admin->credential_version])
            ->get('/admin/mentor-invitations')->assertOk()->assertSee('Send invitation')
            ->assertSee('Lifecycle')->assertSee('Email transport')->assertSee('Awaiting acceptance')
            ->assertSee($invitation->email)->assertSee(e($invitation->full_name), false)
            ->assertDontSee($invitation->full_name, false)->assertDontSee('Delivered');
    }

    public function test_issue_stores_normalized_fixed_identity_digest_fourteen_day_expiry_and_one_dedicated_encrypted_mail(): void
    {
        $this->travelTo(now()->startOfSecond());
        $admin = $this->administrator();
        $before = $admin->fresh()->getRawOriginal();
        $invitation = app(ManageMentorInvitation::class)->issue($admin, '  Fixed.Recipient@Example.TEST ', '  Željka Mentor  ', 1, '  Internal note  ')->fresh();
        $job = $this->queuedJob();
        $this->assertSame('fixed.recipient@example.test', $invitation->email);
        $this->assertSame('Željka Mentor', $invitation->full_name);
        $this->assertSame('Internal note', $invitation->internal_notes);
        $this->assertSame('invitation', $invitation->purpose);
        $this->assertSame($admin->id, $invitation->authorizing_admin_id);
        $this->assertSame(1, $invitation->generation);
        $this->assertTrue($invitation->expires_at->equalTo($invitation->created_at->copy()->addDays(14)));
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $job->invitationToken);
        $this->assertSame(hash('sha256', $job->invitationToken), $invitation->token_hash);
        $this->assertNotSame($job->invitationToken, $invitation->token_hash);
        $this->assertNull($invitation->target_user_id);
        $this->assertNull($invitation->mentor_profile_id);
        $this->assertNull($invitation->accepted_at);
        $this->assertNull($invitation->activated_at);
        $audit = AdminActionLog::sole();
        $this->assertSame('mentor_invitation_issued', $audit->action);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertSame($invitation->id, $audit->invitation_id);
        $attempt = MentorMailAttempt::sole();
        $this->assertSame($invitation->id, $attempt->invitation_id);
        $this->assertSame($audit->id, $attempt->audit_id);
        $this->assertSame('invitation', $attempt->event_type);
        $this->assertSame($invitation->email, $attempt->recipient);
        $this->assertSame(1, $attempt->generation);
        $this->assertSame('queued', $attempt->status);
        $this->assertSame($before, $admin->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('account-mail', DB::table('jobs')->sole()->queue);
        foreach (['mentor_invitations', 'mentor_mail_attempts', 'admin_action_logs', 'jobs'] as $table) {
            $this->assertStringNotContainsString($job->invitationToken, json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR));
        }
        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
        $this->assertTrue($job->afterCommit);
        $this->assertSame(3, $job->tries);
        $this->assertSame(30, $job->timeout);
        $this->assertSame([10, 30], $job->backoff);
        $this->expectException(\LogicException::class);
        $audit->update(['note' => 'rewrite history']);
    }

    public function test_issue_existing_mentor_preserves_account_profile_verification_consent_and_approval_history(): void
    {
        $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => 'existing@example.test', 'password' => 'existing-long-password']);
        $profile = $mentor->mentorProfile;
        $profile->forceFill(['full_name' => 'Saved name', 'approval_status' => 'approved', 'approved_at' => now(), 'hidden_at' => now()])->save();
        $userBefore = $mentor->fresh()->getRawOriginal();
        $profileBefore = $profile->fresh()->getRawOriginal();
        $invitation = $this->issue(strtoupper($mentor->email))->fresh();
        $this->assertSame($mentor->id, $invitation->target_user_id);
        $this->assertSame($profile->id, $invitation->mentor_profile_id);
        $this->assertSame($userBefore, $mentor->fresh()->getRawOriginal());
        $this->assertSame($profileBefore, $profile->fresh()->getRawOriginal());
        $this->assertSame(1, MentorMailAttempt::sole()->credential_version);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_issue_requires_fresh_active_administrator_matching_authenticated_actor_and_credentials(): void
    {
        foreach (['role', 'inactive', 'suspended', 'credentials', 'different_actor', 'guest'] as $stale) {
            $admin = $this->administrator();
            match ($stale) {
                'role' => User::whereKey($admin->id)->update(['role' => 'mentor']),
                'inactive' => User::whereKey($admin->id)->update(['status' => 'inactive']),
                'suspended' => User::whereKey($admin->id)->update(['status' => 'suspended']),
                'credentials' => User::whereKey($admin->id)->update(['credential_version' => 2]),
                'different_actor' => $this->actingAs(User::factory()->create(['role' => 'administrator'])),
                'guest' => auth()->logout(),
            };
            try {
                app(ManageMentorInvitation::class)->issue($admin, fake()->unique()->safeEmail(), 'Mentor', 1);
                $this->fail('Stale administrator must be denied: '.$stale);
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode(), $stale);
            }
        }
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_issue_refuses_wrong_role_inactive_suspended_invited_and_rejected_identity_without_reopen(): void
    {
        foreach (['student', 'startup', 'administrator', 'inactive', 'suspended', 'invited', 'rejected'] as $barrier) {
            $target = User::factory()->create([
                'role' => in_array($barrier, ['student', 'startup', 'administrator'], true) ? $barrier : 'mentor',
                'status' => in_array($barrier, ['inactive', 'suspended', 'invited'], true) ? $barrier : 'active',
            ]);
            if ($barrier === 'rejected') {
                $target->mentorProfile()->create(['full_name' => 'Rejected mentor', 'contact_email' => $target->email])
                    ->forceFill(['approval_status' => 'rejected'])->save();
            }
            $before = $target->fresh()->getRawOriginal();
            $admin = $this->administrator();
            try {
                app(ManageMentorInvitation::class)->issue($admin, $target->email, 'Invitation name', 1);
                $this->fail('Identity barrier must hold: '.$barrier);
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
                if ($barrier === 'rejected') {
                    $this->assertStringContainsString('Reopen review', $exception->errors()['email'][0]);
                    $this->assertSame(MentorApprovalStatus::Rejected, $target->mentorProfile->fresh()->approval_status);
                }
            }
            $this->assertSame($before, $target->fresh()->getRawOriginal());
        }
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_issue_duplicate_open_normalized_recipient_points_to_existing_even_after_expiry(): void
    {
        $invitation = $this->issue('duplicate@example.test');
        $admin = User::findOrFail($invitation->authorizing_admin_id);
        foreach ([false, true] as $expired) {
            if ($expired) {
                $invitation->forceFill(['expires_at' => now()->subSecond()])->save();
            }
            try {
                app(ManageMentorInvitation::class)->issue($admin, ' DUPLICATE@EXAMPLE.TEST ', 'Second name', 1);
                $this->fail('Duplicate open invitation must require explicit resend.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('#'.$invitation->id, $exception->errors()['email'][0]);
                $this->assertStringContainsString('resend', $exception->errors()['email'][0]);
            }
        }
        $this->assertDatabaseCount('mentor_invitations', 1);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_issue_keeps_terminal_history_and_does_not_collide_with_activation_purpose(): void
    {
        [$activation] = $this->invitation(['purpose' => 'activation', 'email' => 'history@example.test']);
        [$accepted] = $this->invitation(['email' => $activation->email, 'accepted_at' => now()]);
        [$cancelled] = $this->invitation(['email' => $activation->email, 'cancelled_at' => now()]);
        $before = [$activation->fresh()->getRawOriginal(), $accepted->fresh()->getRawOriginal(), $cancelled->fresh()->getRawOriginal()];
        $current = $this->issue('HISTORY@EXAMPLE.TEST');
        $this->assertNotContains($current->id, [$activation->id, $accepted->id, $cancelled->id]);
        $this->assertSame($before, [$activation->fresh()->getRawOriginal(), $accepted->fresh()->getRawOriginal(), $cancelled->fresh()->getRawOriginal()]);
        $this->assertDatabaseCount('mentor_invitations', 4);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
    }

    public function test_issue_validates_email_name_and_private_note_without_partial_writes(): void
    {
        $admin = $this->administrator();
        foreach ([['invalid', 'Mentor', null, 'email'], ['valid@example.test', ' ', null, 'full_name'],
            ['valid@example.test', str_repeat('n', 256), null, 'full_name'],
            ['valid@example.test', 'Mentor', str_repeat('n', 1001), 'note']] as [$email, $name, $note, $field]) {
            try {
                app(ManageMentorInvitation::class)->issue($admin, $email, $name, 1, $note);
                $this->fail('Invalid invitation input must be refused.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_invitation_mail_queues_only_after_commit_and_rollback_removes_all_new_state(): void
    {
        $admin = $this->administrator();
        DB::beginTransaction();
        app(ManageMentorInvitation::class)->issue($admin, 'rollback@example.test', 'Mentor', 1);
        $this->assertDatabaseCount('mentor_invitations', 1);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_invitation_mail_event_is_deduplicated_and_worker_submits_typed_escaped_fixed_recipient_message_once(): void
    {
        $invitation = $this->issue();
        $job = $this->queuedJob();
        $attempt = MentorMailAttempt::sole();
        $again = app(MentorMailDelivery::class)->invitation($invitation, AdminActionLog::sole(), $job->invitationToken);
        $this->assertSame($attempt->id, $again->id);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseCount('jobs', 1);
        $before = $invitation->fresh()->getRawOriginal();
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true, '--sleep' => 0]));
        $this->assertSame('submitted', $attempt->fresh()->status);
        Mail::assertSent(MentorInvitationMail::class, function ($mail) use ($invitation, $job) {
            $this->assertTrue($mail->hasTo($invitation->email));
            $html = $mail->render();
            $this->assertStringContainsString(e($invitation->full_name), $html);
            $this->assertStringNotContainsString($invitation->full_name, $html);
            $this->assertStringNotContainsString('INTERNAL INVITATION SECRET', $html);
            $this->assertStringContainsString('14 days', $html);
            parse_str(parse_url($mail->invitationUrl, PHP_URL_QUERY), $query);
            $this->assertSame($job->invitationToken, $query['token']);
            $this->assertSame('1', $query['generation']);
            $this->assertStringContainsString('/mentor-invitations/'.$invitation->id, $mail->invitationUrl);

            return true;
        });
        $job->handle();
        $job->failed(new \RuntimeException('late failure'));
        Mail::assertSentCount(1);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertSame($before, $invitation->fresh()->getRawOriginal());
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_stale_invitation_mail_generation_purpose_expiry_status_recipient_and_token_cancel_without_send(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        foreach (['generation', 'purpose', 'expired', 'cancelled', 'accepted', 'activated', 'recipient', 'event_key', 'audit', 'token', 'missing_token'] as $obsolete) {
            $invitation = $this->issue();
            $attempt = MentorMailAttempt::where('invitation_id', $invitation->id)->sole();
            $job = $this->queuedJob();
            match ($obsolete) {
                'generation' => $invitation->forceFill(['generation' => 2])->save(),
                'purpose' => DB::table('mentor_invitations')->where('id', $invitation->id)->update(['purpose' => 'activation']),
                'expired' => $invitation->forceFill(['expires_at' => now()])->save(),
                'cancelled' => $invitation->forceFill(['cancelled_at' => now()])->save(),
                'accepted' => $invitation->forceFill(['accepted_at' => now()])->save(),
                'activated' => $invitation->forceFill(['activated_at' => now()])->save(),
                'recipient' => $attempt->update(['recipient' => 'different@example.test']),
                'event_key' => $attempt->update(['event_key' => 'forged-event']),
                'audit' => $attempt->update(['audit_id' => null]),
                'token' => $job->invitationToken = str_repeat('0', 64),
                'missing_token' => $job->invitationToken = null,
            };
            $job->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status, $obsolete);
            $this->assertNotNull($attempt->fresh()->cancelled_at, $obsolete);
        }
        Mail::assertNothingSent();
    }

    public function test_invitation_mail_rechecks_existing_account_role_activity_credentials_email_and_rejection(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        foreach (['role', 'inactive', 'suspended', 'credentials', 'email', 'rejected'] as $obsolete) {
            $mentor = app(RegisterAccount::class)->execute(['role' => 'mentor', 'email' => fake()->unique()->safeEmail(), 'password' => 'a-long-password-123']);
            $invitation = $this->issue($mentor->email);
            $job = $this->queuedJob();
            $attempt = MentorMailAttempt::where('invitation_id', $invitation->id)->sole();
            match ($obsolete) {
                'role' => $mentor->forceFill(['role' => 'student'])->save(),
                'inactive' => $mentor->forceFill(['status' => 'inactive'])->save(),
                'suspended' => $mentor->forceFill(['status' => 'suspended'])->save(),
                'credentials' => $mentor->forceFill(['credential_version' => 2])->save(),
                'email' => $mentor->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
                'rejected' => $mentor->mentorProfile->forceFill(['approval_status' => 'rejected'])->save(),
            };
            $job->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status, $obsolete);
        }
        Mail::assertNothingSent();
    }

    public function test_invitation_mail_and_landing_refuse_newly_registered_wrong_role_for_the_fixed_email(): void
    {
        $invitation = $this->issue('collision@example.test');
        $job = $this->queuedJob();
        $student = User::factory()->create(['role' => 'student', 'email' => $invitation->email]);
        Mail::fake();
        $job->handle();
        $this->assertSame('cancelled', MentorMailAttempt::sole()->status);
        Mail::assertNothingSent();
        $this->get($this->landingUrl($invitation, $job->invitationToken))->assertStatus(410)
            ->assertSee('This link is unavailable')->assertDontSee($student->email);
    }

    public function test_invitation_transport_failure_preserves_domain_and_encrypts_failed_payload_without_secret_diagnostics(): void
    {
        $invitation = $this->issue();
        $before = $invitation->fresh()->getRawOriginal();
        $job = $this->queuedJob();
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('smtp://secret-password@provider '.$job->invitationToken));
        try {
            $job->handle();
            $this->fail('Transport failure must remain retryable.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentor email submission failed.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        DB::table('jobs')->update(['attempts' => 2]);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true, '--sleep' => 0]));
        $this->assertSame('failed', MentorMailAttempt::sole()->status);
        $this->assertSame($before, $invitation->fresh()->getRawOriginal());
        $failed = DB::table('failed_jobs')->sole();
        foreach ([$job->invitationToken, $invitation->email, 'secret-password', 'smtp://', 'INTERNAL INVITATION SECRET'] as $secret) {
            $this->assertStringNotContainsString($secret, $failed->payload);
            $this->assertStringNotContainsString($secret, $failed->exception);
        }
        $this->get('/admin/mentor-invitations')->assertOk()->assertSee('Awaiting acceptance')->assertSee('Failed')
            ->assertDontSee($job->invitationToken)->assertDontSee('secret-password');
    }

    public function test_invitation_queue_dispatch_failure_keeps_credential_audit_and_failed_attempt(): void
    {
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into "jobs"')) {
                throw new \RuntimeException('Queue unavailable with private diagnostics');
            }
        });
        $invitation = $this->issue();
        $this->assertNotNull($invitation->fresh());
        $this->assertNull($invitation->fresh()->cancelled_at);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertSame('failed', MentorMailAttempt::sole()->status);
    }

    public function test_invitation_log_transport_cannot_log_bearer_link_or_claim_submitted(): void
    {
        $this->issue();
        $job = $this->queuedJob();
        config(['mail.default' => 'log']);
        Mail::shouldReceive('mailer')->never();
        try {
            $job->handle();
            $this->fail('Log transport must not receive an invitation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentor email submission failed.', $exception->getMessage());
        }
        $this->assertSame('queued', MentorMailAttempt::sole()->status);
    }

    public function test_fourteen_day_landing_boundary_and_malformed_missing_credentials_remain_private(): void
    {
        $this->travelTo(now()->startOfSecond());
        [$invitation, $token] = $this->invitation();
        $this->travelTo($invitation->expires_at->copy()->subSecond());
        $this->get($this->landingUrl($invitation, $token))->assertOk();
        $this->travelTo($invitation->expires_at);
        $this->get($this->landingUrl($invitation, $token))->assertStatus(410)->assertDontSee($invitation->email);
        foreach (['/mentor-invitations/999999', '/mentor-invitations/not-an-id',
            '/mentor-invitations/'.$invitation->id.'?token[]=secret&generation[]=1',
            '/mentor-invitations/'.$invitation->id.'?token='.$token.'&generation=01'] as $url) {
            $response = $this->get($url)->assertStatus(410)->assertSee('This link is unavailable');
            $response->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_landing_wrong_signed_in_identity_receives_signout_guidance_without_mutation(): void
    {
        [$invitation, $token] = $this->invitation();
        $other = User::factory()->create(['role' => 'mentor']);
        $this->actingAs($other)->withSession(['credential_version' => 1]);
        $this->get($this->landingUrl($invitation, $token))->assertOk()->assertSee('Sign out')
            ->assertSee('different account')->assertDontSee('type="password"', false);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_invitation_validation_never_flashes_tokens_urls_or_passwords(): void
    {
        Route::post('/mentor-invitations/probe/validation', function (Request $request) {
            $request->validate(['full_name' => 'required']);
        })->middleware('web');
        $this->from('/mentor-invitations/1')->post('/mentor-invitations/probe/validation', [
            'token' => 'SECRET-TOKEN', 'invitation_token' => 'SECRET-INVITATION',
            'invitation_url' => 'https://example.test/?token=SECRET-URL', 'password' => 'SECRET-PASSWORD',
            'password_confirmation' => 'SECRET-PASSWORD', 'email' => 'retained@example.test',
        ])->assertSessionHasErrors('full_name')->assertSessionHas('_old_input.email', 'retained@example.test');
        foreach (['token', 'invitation_token', 'invitation_url', 'password', 'password_confirmation'] as $secret) {
            $this->assertArrayNotHasKey($secret, session()->getOldInput());
        }
    }

    public function test_admin_invitation_issue_action_shows_separate_transport_and_escaped_private_notes_without_token(): void
    {
        $this->administrator();
        Livewire::test(MentorInvitations::class)->set('fullName', '<script>Admin name</script>')
            ->set('email', ' UI.Mentor@Example.TEST ')->set('internalNote', '<script>Private note</script>')
            ->call('issue')->assertHasNoErrors()->assertSee('Invitation #')->assertSee('Awaiting acceptance')
            ->assertSee('Queued')->assertSee(e('<script>Private note</script>'), false)
            ->assertDontSee('<script>Private note</script>', false);
        $invitation = MentorInvitation::sole();
        $this->assertSame('ui.mentor@example.test', $invitation->email);
        $token = $this->queuedJob()->invitationToken;
        $this->get('/admin/mentor-invitations')->assertOk()->assertDontSee($token)->assertDontSee($invitation->token_hash);
        $this->assertStringNotContainsString($token, serialize(session()->all()));
    }

    public function test_admin_invitation_page_denies_non_admin_and_stale_credential_session(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student)->withSession(['credential_version' => 1])->get('/admin/mentor-invitations')->assertForbidden();
        $admin = $this->administrator();
        $admin->forceFill(['credential_version' => 2])->save();
        $this->get('/admin/mentor-invitations')->assertRedirect(route('login'));
        $this->assertDatabaseCount('mentor_invitations', 0);
    }

    public function test_admin_invitation_lifecycle_expired_accepted_cancelled_remains_distinct_from_submitted_transport(): void
    {
        $this->administrator();
        foreach (['expired', 'accepted', 'cancelled'] as $state) {
            [$invitation] = $this->invitation(match ($state) {
                'expired' => ['expires_at' => now()->subSecond()],
                'accepted' => ['accepted_at' => now()],
                'cancelled' => ['cancelled_at' => now()],
            });
            MentorMailAttempt::create([
                'invitation_id' => $invitation->id, 'event_type' => 'invitation',
                'event_key' => 'invitation:'.$invitation->id.':1', 'generation' => 1,
                'recipient' => $invitation->email, 'status' => 'submitted', 'submitted_at' => now(),
            ]);
        }
        $this->get('/admin/mentor-invitations')->assertOk()->assertSee('Expired')->assertSee('Accepted')
            ->assertSee('Cancelled')->assertSee('Submitted to mail server')->assertDontSee('Delivered');
    }
}
