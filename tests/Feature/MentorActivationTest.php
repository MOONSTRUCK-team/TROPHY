<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Filament\Pages\CreateMentor;
use App\Jobs\SendMentorMail;
use App\Mail\MentorActivationMail;
use App\Mail\MentorInvitationMail;
use App\Models\AdminActionLog;
use App\Models\ExpertiseArea;
use App\Models\IndustryDomain;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\SupportType;
use App\Models\User;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\MentorMailDelivery;
use App\Services\Mentors\MentorPublication;
use App\Support\MentorActivationDestination;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorActivationTest extends TestCase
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
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('mentor_mail_attempts')->delete();
                foreach (DB::table('admin_action_logs')->whereNotNull('invitation_id')->orderByDesc('id')->pluck('id') as $auditId) {
                    DB::table('admin_action_logs')->where('id', $auditId)->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_fresh_admin_can_find_the_create_mentor_entry_without_completing_a_profile(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // The existing panel must expose the third onboarding path to administrators.
        // This request deliberately exercises an existing HTTP route before the
        // creation page exists, so RED is a missing navigation assertion.
        $this->actingAs($admin)->withSession(['credential_version' => $admin->credential_version])
            ->get('/admin')
            ->assertOk()
            ->assertSee('href="'.url('/admin/create-mentor').'"', false);
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => $admin->credential_version]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    private function createMentor(array $data = []): MentorInvitation
    {
        return app(CreateMentorAccount::class)->execute($this->administrator(), array_replace([
            'full_name' => '<script>Created mentor</script>', 'email' => fake()->unique()->safeEmail(),
            'internal_notes' => 'PRIVATE CREATOR NOTE',
        ], $data), 1)->fresh();
    }

    private function queuedJob(): SendMentorMail
    {
        $payload = json_decode(DB::table('jobs')->orderByDesc('id')->first()->payload, true, flags: JSON_THROW_ON_ERROR);

        return unserialize(Crypt::decrypt($payload['data']['command']));
    }

    private function landingUrl(MentorInvitation $invitation, string $token, int $generation = 1): string
    {
        return '/mentor-activations/'.$invitation->id.'?'.http_build_query(['token' => $token, 'generation' => $generation]);
    }

    public function test_recipient_can_activate_once_with_first_password_without_check_consent_or_approval(): void
    {
        $this->travelTo(now()->startOfSecond());
        $invitation = $this->createMentor(['email' => 'activation.recipient@example.test']);
        $token = $this->queuedJob()->invitationToken;
        $mentor = User::findOrFail($invitation->target_user_id);
        $creatorBefore = User::findOrFail($invitation->authorizing_admin_id)->getRawOriginal();
        Auth::logout();
        $landing = $this->get($this->landingUrl($invitation, $token))->assertOk();
        $this->withCookie(MentorActivationDestination::COOKIE, $landing->getCookie(MentorActivationDestination::COOKIE)->getValue());
        $password = 'Mentor-chosen-first-password-123';

        // The existing landing URL currently supports GET only. The intended RED
        // is HTTP 405 versus this successful submission redirect, not a missing class.
        $this->post('/mentor-activations/'.$invitation->id, [
            'password' => $password, 'password_confirmation' => $password, 'privacy' => '1',
            'email' => 'attacker@example.test', 'role' => 'administrator', 'status' => 'suspended',
            'public_display_consent' => true, 'mentor_checked' => true, 'approval_status' => 'approved',
        ])->assertRedirect(route('account.mentor'))->assertSessionHasNoErrors()
            ->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');

        $mentor->refresh();
        $profile = $mentor->mentorProfile()->sole();
        $this->assertAuthenticatedAs($mentor);
        $this->assertSame(AccountStatus::Active, $mentor->status);
        $this->assertSame('mentor', $mentor->role->value);
        $this->assertSame('activation.recipient@example.test', $mentor->email);
        $this->assertTrue(Hash::check($password, $mentor->password));
        $this->assertTrue($mentor->hasVerifiedEmail());
        $this->assertNotNull($mentor->privacy_accepted_at);
        $this->assertNotNull($mentor->privacy_terms_version);
        $this->assertSame($mentor->credential_version, session('credential_version'));
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        foreach (['mentor_checked_at', 'public_consent_at', 'consent_text_version', 'approved_at', 'approved_by'] as $field) {
            $this->assertNull($profile->$field, $field);
        }
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->assertNotNull($invitation->fresh()->activated_at);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertSame($creatorBefore, User::findOrFail($invitation->authorizing_admin_id)->getRawOriginal());
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.test']);
        $this->assertStringNotContainsString($token, serialize(session()->all()));
        $this->assertStringNotContainsString($password, serialize(session()->all()));

        $before = $mentor->getRawOriginal();
        $this->post('/mentor-activations/'.$invitation->id, [
            'token' => $token, 'generation' => 1, 'password' => 'Replacement-password-123',
            'password_confirmation' => 'Replacement-password-123', 'privacy' => '1',
        ])->assertStatus(410);
        $this->assertSame($before, $mentor->fresh()->getRawOriginal());
    }

    public function test_name_email_only_create_saves_one_invited_hidden_mentor_and_digest_bound_fourteen_day_activation(): void
    {
        $this->travelTo(now()->startOfSecond());
        $admin = $this->administrator();
        $before = $admin->fresh()->getRawOriginal();
        $invitation = app(CreateMentorAccount::class)->execute($admin, [
            'full_name' => '  Željka Mentor  ', 'email' => '  Fixed.Mentor@Example.TEST  ',
        ], 1)->fresh();
        $mentor = User::where('email', 'fixed.mentor@example.test')->sole();
        $profile = $mentor->mentorProfile()->sole();
        $job = $this->queuedJob();

        $this->assertSame('Željka Mentor', $mentor->name);
        $this->assertSame('mentor', $mentor->role->value);
        $this->assertSame(AccountStatus::Invited, $mentor->status);
        $this->assertFalse($mentor->isActive());
        $this->assertFalse($mentor->hasVerifiedEmail());
        $this->assertNull($mentor->privacy_accepted_at);
        $this->assertNull($mentor->privacy_terms_version);
        $this->assertNotEmpty($mentor->password);
        $this->assertFalse(Hash::check('password', $mentor->password));
        $this->assertSame('Željka Mentor', $profile->full_name);
        $this->assertSame($mentor->email, $profile->contact_email);
        $this->assertSame('available', $profile->availability->value);
        $this->assertSame('admin_created', $profile->joining_path);
        $this->assertSame($admin->id, $profile->authorizing_admin_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        foreach (['completed_at', 'submitted_at', 'approved_at', 'approved_by', 'mentor_checked_at', 'public_consent_at', 'consent_text_version'] as $field) {
            $this->assertNull($profile->$field, $field);
        }
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->assertSame('activation', $invitation->purpose);
        $this->assertSame($mentor->id, $invitation->target_user_id);
        $this->assertSame($profile->id, $invitation->mentor_profile_id);
        $this->assertSame($admin->id, $invitation->authorizing_admin_id);
        $this->assertSame($mentor->email, $invitation->email);
        $this->assertSame(1, $invitation->generation);
        $this->assertTrue($invitation->expires_at->equalTo($invitation->created_at->copy()->addDays(14)));
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $job->invitationToken);
        $this->assertSame(hash('sha256', $job->invitationToken), $invitation->token_hash);
        $this->assertNull($invitation->accepted_at);
        $this->assertNull($invitation->activated_at);
        $audit = AdminActionLog::sole();
        $this->assertSame('mentor_activation_issued', $audit->action);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertSame($mentor->id, $audit->target_user_id);
        $this->assertSame($invitation->id, $audit->invitation_id);
        $attempt = MentorMailAttempt::sole();
        $this->assertSame('activation', $attempt->event_type);
        $this->assertSame('activation:'.$invitation->id.':1', $attempt->event_key);
        $this->assertSame($audit->id, $attempt->audit_id);
        $this->assertSame($mentor->id, $attempt->user_id);
        $this->assertSame($profile->id, $attempt->mentor_profile_id);
        $this->assertSame(1, $attempt->credential_version);
        $this->assertNull($attempt->review_cycle);
        $this->assertSame('queued', $attempt->status);
        $this->assertSame($before, $admin->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('mentor_invitations', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('account-mail', DB::table('jobs')->sole()->queue);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
        $this->assertTrue($job->afterCommit);
        foreach (['users', 'mentor_profiles', 'mentor_invitations', 'mentor_mail_attempts', 'admin_action_logs', 'jobs'] as $table) {
            $this->assertStringNotContainsString($job->invitationToken, json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR));
        }
    }

    public function test_optional_valid_prefill_stays_hidden_without_admin_password_or_invented_mentor_proof(): void
    {
        $expertise = ExpertiseArea::create(['name' => 'Creation expertise', 'active' => true]);
        $industry = IndustryDomain::create(['name' => 'Creation industry', 'active' => true]);
        $support = SupportType::create(['name' => 'Creation support', 'active' => true]);
        $invitation = $this->createMentor([
            'organization' => '  Private organization  ', 'job_title' => 'Mentor', 'biography' => 'Professional biography',
            'contact_email' => 'private@example.test', 'contact_phone' => '+381 123', 'availability' => 'limited',
            'expertise_areas' => [$expertise->id], 'industry_domains' => [$industry->id], 'support_types' => [$support->id],
            'password' => 'Admin-selected-password-123', 'role' => 'administrator', 'status' => 'active',
            'email_verified_at' => now(), 'privacy_accepted_at' => now(), 'public_display_consent' => true,
            'public_consent_at' => now(), 'mentor_checked_at' => now(), 'approved_at' => now(),
            'approval_status' => 'approved', 'authorizing_admin_id' => 999999, 'joining_path' => 'invitation',
        ]);
        $mentor = User::findOrFail($invitation->target_user_id);
        $profile = $mentor->mentorProfile;
        $this->assertSame('Private organization', $profile->organization);
        $this->assertSame('Mentor', $profile->job_title);
        $this->assertSame('Professional biography', $profile->biography);
        $this->assertSame('private@example.test', $profile->contact_email);
        $this->assertSame('+381 123', $profile->contact_phone);
        $this->assertSame('limited', $profile->availability->value);
        $this->assertSame([$expertise->id], $profile->expertiseAreas()->pluck('expertise_areas.id')->all());
        $this->assertSame([$industry->id], $profile->industryDomains()->pluck('industry_domains.id')->all());
        $this->assertSame([$support->id], $profile->supportTypes()->pluck('support_types.id')->all());
        $this->assertFalse(Hash::check('Admin-selected-password-123', $mentor->password));
        $this->assertSame(AccountStatus::Invited, $mentor->status);
        $this->assertSame('mentor', $mentor->role->value);
        $this->assertFalse($mentor->hasVerifiedEmail());
        $this->assertNull($mentor->privacy_accepted_at);
        $this->assertNull($profile->mentor_checked_at);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->approved_at);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame('admin_created', $profile->joining_path);
        $this->assertSame($invitation->authorizing_admin_id, $profile->authorizing_admin_id);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
    }

    public function test_create_requires_fresh_active_admin_authenticated_actor_and_current_credentials(): void
    {
        foreach (['role', 'inactive', 'suspended', 'credentials', 'different_actor', 'guest'] as $stale) {
            $admin = $this->administrator();
            match ($stale) {
                'role' => User::whereKey($admin->id)->update(['role' => 'student']),
                'inactive' => User::whereKey($admin->id)->update(['status' => 'inactive']),
                'suspended' => User::whereKey($admin->id)->update(['status' => 'suspended']),
                'credentials' => User::whereKey($admin->id)->update(['credential_version' => 2]),
                'different_actor' => $this->actingAs(User::factory()->create(['role' => 'administrator'])),
                'guest' => Auth::logout(),
            };
            try {
                app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Mentor', 'email' => fake()->unique()->safeEmail()], 1);
                $this->fail('Stale authorization must refuse creation: '.$stale);
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode(), $stale);
            }
        }
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_create_refuses_every_existing_normalized_identity_without_conversion_or_reactivation(): void
    {
        foreach ([['student', 'active'], ['startup', 'active'], ['mentor', 'active'], ['mentor', 'invited'], ['mentor', 'inactive'], ['mentor', 'suspended'], ['administrator', 'active']] as [$role, $status]) {
            $existing = User::factory()->create(compact('role', 'status'));
            $before = $existing->fresh()->getRawOriginal();
            $admin = $this->administrator();
            try {
                app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Replacement', 'email' => '  '.strtoupper($existing->email).'  '], 1);
                $this->fail('Existing identity must not be converted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }
            $this->assertSame($before, $existing->fresh()->getRawOriginal());
        }
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_create_refuses_open_invitation_and_duplicate_activation_with_existing_record_guidance(): void
    {
        $admin = $this->administrator();
        $invitation = app(ManageMentorInvitation::class)->issue($admin, 'already.invited@example.test', 'Invited', 1);
        try {
            app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Created', 'email' => strtoupper($invitation->email)], 1);
            $this->fail('Open invitation must be explicitly managed.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('#'.$invitation->id, $exception->errors()['email'][0]);
        }
        $created = $this->createMentor(['email' => 'created.once@example.test']);
        $counts = [User::count(), MentorProfile::count(), MentorInvitation::count(), MentorMailAttempt::count()];
        try {
            app(CreateMentorAccount::class)->execute(auth()->user(), ['full_name' => 'Duplicate', 'email' => strtoupper($created->email)], 1);
            $this->fail('Duplicate created identity must be refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }
        $this->assertSame($counts, [User::count(), MentorProfile::count(), MentorInvitation::count(), MentorMailAttempt::count()]);
    }

    public function test_create_validates_supplied_optional_fields_and_active_categories_without_partial_writes(): void
    {
        $admin = $this->administrator();
        $inactive = ExpertiseArea::create(['name' => 'Inactive creation expertise', 'active' => false]);
        foreach ([['full_name' => ''], ['email' => 'invalid'], ['organization' => str_repeat('x', 256)],
            ['biography' => str_repeat('x', 3001)], ['contact_email' => 'invalid'], ['contact_phone' => str_repeat('x', 51)],
            ['availability' => 'invalid'], ['expertise_areas' => [$inactive->id]], ['industry_domains' => [999999]],
            ['support_types' => 'invalid'], ['internal_notes' => str_repeat('x', 1001)]] as $invalid) {
            try {
                app(CreateMentorAccount::class)->execute($admin, array_replace(['full_name' => 'Mentor', 'email' => fake()->unique()->safeEmail()], $invalid), 1);
                $this->fail('Invalid supplied prefill must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_create_mail_queues_only_after_commit_and_rollback_removes_entire_new_identity(): void
    {
        $admin = $this->administrator();
        DB::beginTransaction();
        try {
            app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Rollback', 'email' => 'rollback.created@example.test'], 1);
            $this->assertDatabaseCount('users', 2);
            $this->assertDatabaseCount('mentor_profiles', 1);
            $this->assertDatabaseCount('mentor_mail_attempts', 1);
            $this->assertDatabaseCount('jobs', 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_invitations', 0);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_create_creator_and_issuance_audit_cannot_be_rewritten(): void
    {
        $invitation = $this->createMentor();
        $other = User::factory()->create(['role' => 'administrator']);
        try {
            $invitation->forceFill(['authorizing_admin_id' => $other->id])->save();
            $this->fail('Original creator authorization must be immutable.');
        } catch (\LogicException $exception) {
            $this->assertSame('Invitation identity and authorizer are immutable.', $exception->getMessage());
        }
        $this->assertNotSame($other->id, $invitation->fresh()->authorizing_admin_id);
        $this->expectException(\LogicException::class);
        AdminActionLog::sole()->update(['performed_by' => $other->id]);
    }

    public function test_activation_mail_is_deduplicated_typed_escaped_fixed_recipient_and_submitted_once(): void
    {
        $invitation = $this->createMentor(['contact_email' => 'PRIVATE.contact@example.test', 'contact_phone' => 'PRIVATE PHONE']);
        $job = $this->queuedJob();
        $attempt = MentorMailAttempt::sole();
        $again = app(MentorMailDelivery::class)->activation($invitation, AdminActionLog::sole(), $job->invitationToken);
        $this->assertSame($attempt->id, $again->id);
        $this->assertDatabaseCount('jobs', 1);
        $before = $invitation->fresh()->getRawOriginal();
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true, '--sleep' => 0]));
        Mail::assertSent(MentorActivationMail::class, function ($mail) use ($invitation, $job) {
            $this->assertTrue($mail->hasTo($invitation->email));
            $html = $mail->render();
            $this->assertStringContainsString(e($invitation->full_name), $html);
            $this->assertStringNotContainsString($invitation->full_name, $html);
            foreach (['PRIVATE CREATOR NOTE', 'PRIVATE.contact@example.test', 'PRIVATE PHONE'] as $secret) {
                $this->assertStringNotContainsString($secret, $html);
            }
            $this->assertStringContainsString('14 days', $html);
            $this->assertStringContainsString('single-use activation', $html);
            parse_str(parse_url($mail->activationUrl, PHP_URL_QUERY), $query);
            $this->assertSame($job->invitationToken, $query['token']);
            $this->assertSame('1', $query['generation']);
            $this->assertStringContainsString('/mentor-activations/'.$invitation->id, $mail->activationUrl);

            return true;
        });
        Mail::assertNotSent(MentorInvitationMail::class);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $job->handle();
        $job->failed(new \RuntimeException('Late failure'));
        Mail::assertSentCount(1);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertSame($before, $invitation->fresh()->getRawOriginal());
        $this->assertSame(AccountStatus::Invited, User::findOrFail($invitation->target_user_id)->status);
        $this->assertNull(MentorProfile::findOrFail($invitation->mentor_profile_id)->public_consent_at);
    }

    public function test_stale_activation_mail_purpose_generation_recipient_audit_and_token_cancel_without_send(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        foreach (['generation', 'purpose', 'expired', 'cancelled', 'accepted', 'activated', 'recipient', 'event_key', 'audit', 'token', 'missing_token', 'missing_user', 'missing_profile', 'review_cycle'] as $obsolete) {
            $invitation = $this->createMentor();
            $attempt = MentorMailAttempt::where('invitation_id', $invitation->id)->sole();
            $job = $this->queuedJob();
            match ($obsolete) {
                'generation' => $invitation->forceFill(['generation' => 2])->save(),
                'purpose' => DB::table('mentor_invitations')->where('id', $invitation->id)->update(['purpose' => 'invitation']),
                'expired' => $invitation->forceFill(['expires_at' => now()])->save(),
                'cancelled' => $invitation->forceFill(['cancelled_at' => now()])->save(),
                'accepted' => $invitation->forceFill(['accepted_at' => now()])->save(),
                'activated' => $invitation->forceFill(['activated_at' => now()])->save(),
                'recipient' => $attempt->update(['recipient' => 'wrong.recipient@example.test']),
                'event_key' => $attempt->update(['event_key' => 'wrong-event']),
                'audit' => $attempt->update(['audit_id' => null]),
                'token' => $job->invitationToken = str_repeat('0', 64),
                'missing_token' => $job->invitationToken = null,
                'missing_user' => $attempt->update(['user_id' => null]),
                'missing_profile' => $attempt->update(['mentor_profile_id' => null]),
                'review_cycle' => $attempt->update(['review_cycle' => 1]),
            };
            $job->handle();
            $this->assertSame('cancelled', $attempt->fresh()->status, $obsolete);
            $this->assertNotNull($attempt->fresh()->cancelled_at, $obsolete);
        }
        Mail::assertNothingSent();
    }

    public function test_activation_mail_rechecks_invited_mentor_role_email_credentials_profile_and_creator(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        foreach (['role', 'active', 'inactive', 'suspended', 'credentials', 'email', 'profile_path', 'profile_creator', 'approved', 'target_binding', 'profile_binding'] as $obsolete) {
            $invitation = $this->createMentor();
            $job = $this->queuedJob();
            $mentor = User::findOrFail($invitation->target_user_id);
            $profile = $mentor->mentorProfile;
            match ($obsolete) {
                'role' => $mentor->forceFill(['role' => 'student'])->save(),
                'active' => $mentor->forceFill(['status' => 'active'])->save(),
                'inactive' => $mentor->forceFill(['status' => 'inactive'])->save(),
                'suspended' => $mentor->forceFill(['status' => 'suspended'])->save(),
                'credentials' => $mentor->forceFill(['credential_version' => 2])->save(),
                'email' => $mentor->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
                'profile_path' => $profile->forceFill(['joining_path' => 'self_registration'])->save(),
                'profile_creator' => $profile->forceFill(['authorizing_admin_id' => $mentor->id])->save(),
                'approved' => $profile->forceFill(['approval_status' => 'approved'])->save(),
                'target_binding' => $invitation->forceFill(['target_user_id' => null])->save(),
                'profile_binding' => $invitation->forceFill(['mentor_profile_id' => null])->save(),
            };
            $job->handle();
            $this->assertSame('cancelled', MentorMailAttempt::where('invitation_id', $invitation->id)->sole()->status, $obsolete);
        }
        Mail::assertNothingSent();
    }

    public function test_activation_mail_refuses_cross_purpose_invitation_event_and_audit_replay(): void
    {
        $invitation = $this->createMentor();
        $job = $this->queuedJob();
        $attempt = MentorMailAttempt::sole();
        // A valid activation token must never be dispatched as an invitation.
        $attempt->update(['event_type' => 'invitation']);
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $job->handle();
        $this->assertSame('cancelled', $attempt->fresh()->status);
        Mail::assertNothingSent();
        $this->expectException(ModelNotFoundException::class);
        app(MentorMailDelivery::class)->invitation($invitation, AdminActionLog::sole(), $job->invitationToken);
    }

    public function test_activation_mail_dispatch_failure_preserves_invited_account_hidden_draft_and_failed_attempt(): void
    {
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into "jobs"')) {
                throw new \RuntimeException('Queue unavailable with private diagnostics');
            }
        });
        $invitation = $this->createMentor();
        $this->assertSame('failed', MentorMailAttempt::sole()->status);
        $this->assertSame(AccountStatus::Invited, User::findOrFail($invitation->target_user_id)->status);
        $this->assertSame(MentorApprovalStatus::Draft, MentorProfile::findOrFail($invitation->mentor_profile_id)->approval_status);
        $this->assertNull($invitation->activated_at);
        $this->assertDatabaseCount('admin_action_logs', 1);
    }

    public function test_activation_mail_transport_failure_has_no_secret_diagnostics_or_domain_rollback(): void
    {
        $invitation = $this->createMentor();
        $before = $invitation->getRawOriginal();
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
        foreach ([$job->invitationToken, $invitation->email, 'secret-password', 'PRIVATE CREATOR NOTE'] as $secret) {
            $this->assertStringNotContainsString($secret, $failed->payload);
            $this->assertStringNotContainsString($secret, $failed->exception);
        }
    }

    public function test_activation_mail_log_transport_cannot_log_the_bearer_or_claim_submission(): void
    {
        $this->createMentor();
        config(['mail.default' => 'log']);
        Mail::shouldReceive('mailer')->never();
        try {
            $this->queuedJob()->handle();
            $this->fail('A log transport must never receive activation mail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Mentor email submission failed.', $exception->getMessage());
        }
        $this->assertSame('queued', MentorMailAttempt::sole()->status);
    }

    public function test_valid_activation_landing_is_private_escaped_and_does_not_activate_or_fabricate_mentor_actions(): void
    {
        $invitation = $this->createMentor(['contact_email' => 'private.contact@example.test', 'contact_phone' => 'PRIVATE PHONE']);
        $job = $this->queuedJob();
        Auth::logout();
        $mentor = User::findOrFail($invitation->target_user_id);
        $before = $mentor->getRawOriginal();
        $profileBefore = $mentor->mentorProfile->getRawOriginal();
        $response = $this->get($this->landingUrl($invitation, $job->invitationToken));
        $response->assertOk()->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Your mentor activation')->assertSee($invitation->email)->assertSee('14 days')
            ->assertSee($invitation->full_name)->assertDontSee($invitation->full_name, false)
            ->assertDontSee('PRIVATE CREATOR NOTE')->assertDontSee('private.contact@example.test')->assertDontSee('PRIVATE PHONE')
            ->assertDontSee($job->invitationToken);
        $this->assertSame($before, $mentor->fresh()->getRawOriginal());
        $this->assertSame($profileBefore, $mentor->mentorProfile->fresh()->getRawOriginal());
        $this->assertNull($invitation->fresh()->activated_at);
        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertStringNotContainsString($job->invitationToken, serialize(session()->all()));
        $this->assertStringNotContainsString('token=', session('_previous.url', ''));
        $this->assertSame($invitation->id, session(MentorActivationDestination::SESSION));
        $cookie = $response->getCookie(MentorActivationDestination::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertStringNotContainsString($job->invitationToken, $cookie->getValue());
        $this->assertGuest();
    }

    public function test_activation_landing_continuation_uses_encrypted_cookie_and_validated_id_without_query_bearer(): void
    {
        $invitation = $this->createMentor();
        $job = $this->queuedJob();
        Auth::logout();
        $response = $this->get($this->landingUrl($invitation, $job->invitationToken))->assertOk();
        $this->withCookie(MentorActivationDestination::COOKIE, $response->getCookie(MentorActivationDestination::COOKIE)->getValue());
        $this->get('/mentor-activations/'.$invitation->id)->assertOk()->assertSee($invitation->email)->assertDontSee($job->invitationToken);
        $this->assertStringNotContainsString($job->invitationToken, serialize(session()->all()));
        $this->withSession([MentorActivationDestination::SESSION => 999999]);
        $this->get('/mentor-activations/'.$invitation->id)->assertStatus(410)->assertDontSee($invitation->email);
    }

    public function test_wrong_generation_purpose_token_terminal_activation_landing_is_generic_and_private(): void
    {
        foreach (['generation', 'purpose', 'token', 'expired', 'accepted', 'activated', 'cancelled'] as $invalid) {
            $invitation = $this->createMentor();
            $token = $this->queuedJob()->invitationToken;
            match ($invalid) {
                'purpose' => DB::table('mentor_invitations')->where('id', $invitation->id)->update(['purpose' => 'invitation']),
                'expired' => $invitation->forceFill(['expires_at' => now()])->save(),
                'accepted' => $invitation->forceFill(['accepted_at' => now()])->save(),
                'activated' => $invitation->forceFill(['activated_at' => now()])->save(),
                'cancelled' => $invitation->forceFill(['cancelled_at' => now()])->save(),
                default => null,
            };
            $response = $this->get($this->landingUrl($invitation, $invalid === 'token' ? 'wrong-token' : $token, $invalid === 'generation' ? 2 : 1));
            $response->assertStatus(410)->assertSee('This link is unavailable')->assertDontSee($invitation->email)
                ->assertDontSee($invitation->full_name)->assertDontSee($token)->assertDontSee('PRIVATE CREATOR NOTE')
                ->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringNotContainsString($token, serialize(session()->all()));
        }
    }

    public function test_activation_landing_refuses_mismatched_identity_profile_path_status_and_creator(): void
    {
        foreach (['target', 'profile', 'email', 'role', 'active', 'inactive', 'suspended', 'path', 'creator', 'rejected'] as $invalid) {
            $invitation = $this->createMentor();
            $token = $this->queuedJob()->invitationToken;
            $mentor = User::findOrFail($invitation->target_user_id);
            $profile = $mentor->mentorProfile;
            match ($invalid) {
                'target' => $invitation->forceFill(['target_user_id' => null])->save(),
                'profile' => $invitation->forceFill(['mentor_profile_id' => null])->save(),
                'email' => $mentor->forceFill(['email' => fake()->unique()->safeEmail()])->save(),
                'role' => $mentor->forceFill(['role' => 'student'])->save(),
                'active' => $mentor->forceFill(['status' => 'active'])->save(),
                'inactive' => $mentor->forceFill(['status' => 'inactive'])->save(),
                'suspended' => $mentor->forceFill(['status' => 'suspended'])->save(),
                'path' => $profile->forceFill(['joining_path' => 'self_registration'])->save(),
                'creator' => $profile->forceFill(['authorizing_admin_id' => $mentor->id])->save(),
                'rejected' => $profile->forceFill(['approval_status' => 'rejected'])->save(),
            };
            $this->get($this->landingUrl($invitation, $token))->assertStatus(410)->assertDontSee($invitation->email);
        }
    }

    public function test_activation_landing_fourteen_day_boundary_malformed_credentials_and_missing_identity_are_private(): void
    {
        $this->travelTo(now()->startOfSecond());
        $invitation = $this->createMentor();
        $token = $this->queuedJob()->invitationToken;
        $this->travelTo($invitation->expires_at->copy()->subSecond());
        $this->get($this->landingUrl($invitation, $token))->assertOk();
        $this->travelTo($invitation->expires_at);
        $this->get($this->landingUrl($invitation, $token))->assertStatus(410)->assertDontSee($invitation->email);
        foreach (['/mentor-activations/not-a-number?token='.$token, '/mentor-activations/9999999999999999999999?token='.$token,
            '/mentor-activations/999999?token='.$token.'&generation=1', '/mentor-activations/'.$invitation->id.'?token[]=x&generation[]=1'] as $url) {
            $this->get($url)->assertStatus(410)->assertHeaderContains('Cache-Control', 'no-store')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee($token);
        }
    }

    public function test_activation_landing_wrong_signed_in_identity_receives_signout_guidance_without_mutation(): void
    {
        $invitation = $this->createMentor();
        $token = $this->queuedJob()->invitationToken;
        $before = User::findOrFail($invitation->target_user_id)->getRawOriginal();
        $other = User::factory()->create();
        $this->actingAs($other)->withSession(['credential_version' => 1]);
        $this->get($this->landingUrl($invitation, $token))->assertOk()->assertSee('Sign out')->assertDontSee($token);
        $this->assertSame($before, User::findOrFail($invitation->target_user_id)->getRawOriginal());
        $this->assertNull($invitation->fresh()->activated_at);
    }

    public function test_admin_name_email_create_action_displays_lifecycle_transport_and_escaped_notes_without_secret(): void
    {
        $this->administrator();
        $this->get('/admin/create-mentor')->assertOk()->assertSee('Create mentor and send activation')
            ->assertSee('No activations yet.')->assertDontSee('type="password"', false)->assertDontSee('public_display_consent');
        Livewire::test(CreateMentor::class)->set('fullName', '<script>Created mentor</script>')
            ->set('email', '  Page.Created@Example.TEST ')->set('internalNote', '<script>private note</script>')
            ->call('create')->assertHasNoErrors()->assertSet('fullName', '')->assertSet('email', '')
            ->assertSee('Mentor created.')->assertSee('Awaiting activation')->assertSee('Queued');
        $token = $this->queuedJob()->invitationToken;
        $this->get('/admin/create-mentor')->assertOk()->assertSee('page.created@example.test')
            ->assertSee('<script>private note</script>')->assertDontSee('<script>private note</script>', false)
            ->assertDontSee($token)->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('mentor_invitations', 1);
    }

    public function test_admin_create_page_and_action_reject_nonadmin_and_stale_credentials(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student)->withSession(['credential_version' => 1])->get('/admin/create-mentor')->assertForbidden();
        $admin = $this->administrator();
        $admin->forceFill(['credential_version' => 2])->save();
        $this->get('/admin/create-mentor')->assertRedirect('/login');
        $this->assertDatabaseCount('mentor_profiles', 0);
        $this->assertDatabaseCount('mentor_invitations', 0);
    }

    public function test_admin_create_page_validation_preserves_input_and_never_requires_complete_optional_profile(): void
    {
        $this->administrator();
        Livewire::test(CreateMentor::class)->set('fullName', 'Mentor')->set('email', 'invalid')->call('create')
            ->assertHasErrors('email')->assertSet('fullName', 'Mentor');
        Livewire::test(CreateMentor::class)->set('fullName', 'Mentor')->set('email', 'invalid.prefill@example.test')
            ->set('profile.contact_email', 'invalid')->call('create')->assertHasErrors('profile.contact_email');
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_activation_validation_does_not_flash_bearer_password_or_raw_url(): void
    {
        Route::post('/mentor-activations-validation-probe', function (Request $request) {
            $request->validate(['required_probe_field' => 'required']);
        })->middleware('web');
        $secret = bin2hex(random_bytes(32));
        $this->from('/mentor-activations/1')->post('/mentor-activations-validation-probe', [
            'token' => $secret, 'activation_token' => $secret, 'activation_url' => 'https://example.test/?token='.$secret,
            'password' => 'Secret-password-123', 'password_confirmation' => 'Secret-password-123',
        ])->assertRedirect('/mentor-activations/1')->assertSessionHasErrors('required_probe_field')
            ->assertHeaderContains('Cache-Control', 'no-store')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString($secret, serialize(session()->all()));
        $this->assertStringNotContainsString('Secret-password-123', serialize(session()->all()));
    }
}
