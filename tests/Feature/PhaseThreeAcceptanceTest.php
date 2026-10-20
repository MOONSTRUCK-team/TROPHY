<?php

namespace Tests\Feature;

use App\Enums\MentorApprovalStatus;
use App\Jobs\SendMentorMail;
use App\Models\AdminActionLog;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\ManageMentorVisibility;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\ReviewMentorProfile;
use App\Support\MentorActivationDestination;
use App\Support\MentorInvitationDestination;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PhaseThreeAcceptanceTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
        DB::statement("SET TIME ZONE 'UTC'");
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                DB::table('mentor_mail_attempts')->delete();
                foreach (DB::table('admin_action_logs')->whereNotNull('invitation_id')->orderByDesc('id')->pluck('id') as $id) {
                    DB::table('admin_action_logs')->where('id', $id)->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function data(string $suffix): array
    {
        $data = ['full_name' => 'Željka 李 '.$suffix, 'organization' => '科学 laboratory', 'job_title' => 'Research lead',
            'biography' => 'Mentoring founders — iskustvo.', 'contact_email' => 'private-'.$suffix.'@example.test',
            'contact_phone' => '+381 11 123456', 'availability' => 'available'];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [];
            foreach (['Zebra', 'Alpha'] as $name) {
                $data[$table][] = DB::table($table)->insertGetId(['name' => $name.' '.$suffix.' '.$table, 'active' => true]);
            }
        }

        return $data;
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user->fresh())->withSession(['credential_version' => $user->fresh()->credential_version]);
    }

    private function signOut(): void
    {
        $this->post('/logout')->assertRedirect('/');
        Auth::forgetGuards();
    }

    private function jobToken(): string
    {
        $payload = json_decode(DB::table('jobs')->orderByDesc('id')->first()->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(SendMentorMail::class, $payload['data']['commandName']);
        $job = unserialize(Crypt::decrypt($payload['data']['command']));

        return $job->invitationToken;
    }

    private function assertProjection(MentorProfile $profile, array $data): void
    {
        $projection = app(MentorPublication::class)->project($profile);
        $this->assertNotNull($projection);
        $this->assertSame(['id', 'full_name', 'organization', 'job_title', 'biography', 'availability',
            'expertise_areas', 'industry_domains', 'support_types'], array_keys($projection));
        $this->assertSame($data['full_name'], $projection['full_name']);
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $field) {
            $names = array_column($projection[$field], 'name');
            $sorted = $names;
            sort($sorted);
            $this->assertSame($sorted, $names);
            $this->assertCount(count($data[$field]), $names);
            foreach ($projection[$field] as $choice) {
                $this->assertSame(['id', 'name'], array_keys($choice));
            }
        }
        $serialized = json_encode($projection, JSON_THROW_ON_ERROR);
        foreach ([$data['contact_email'], $data['contact_phone'], $profile->user->email, 'PRIVATE INTERNAL NOTE',
            'token_hash', 'authorizing_admin_id', 'approved_by', 'review_cycle', 'credential_version', 'internal_notes'] as $secret) {
            $this->assertStringNotContainsString($secret, $serialized);
        }
    }

    private function assertPublicationControls(User $mentor, User $admin, array $data): void
    {
        $this->signIn($mentor);
        $profile = $mentor->mentorProfile()->sole();
        $approvedBy = $profile->approved_by;
        $this->assertProjection($profile, $data);
        $this->put(route('account.mentor.save'), ['expertise_areas' => []])->assertSessionHasErrors('expertise_areas');
        $this->assertCount(2, app(MentorPublication::class)->project($profile)['expertise_areas']);
        $this->put(route('account.mentor.save'), ['expertise_areas' => [$data['expertise_areas'][0]]])->assertSessionHasNoErrors();
        $this->assertCount(1, app(MentorPublication::class)->project($profile)['expertise_areas']);
        $this->put(route('account.mentor.save'), ['expertise_areas' => $data['expertise_areas']])->assertSessionHasNoErrors();
        $this->assertCount(2, app(MentorPublication::class)->project($profile)['expertise_areas']);
        $this->put(route('account.mentor.save'), ['biography' => 'Approved edit publishes immediately', 'availability' => 'not_accepting_requests'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Approved edit publishes immediately', app(MentorPublication::class)->project($profile)['biography']);
        $this->assertFalse($profile->fresh()->availability->acceptsRequests());
        $this->put(route('account.mentor.save'), ['full_name' => '', 'biography' => 'Must not persist'])
            ->assertSessionHasErrors('full_name');
        $this->assertSame('Approved edit publishes immediately', $profile->fresh()->biography);
        $this->assertSame($data['full_name'], $profile->fresh()->full_name);
        $this->assertSame($approvedBy, $profile->fresh()->approved_by);
        $this->put(route('account.mentor.consent'), ['consent' => '0', 'full_name' => ''])->assertSessionHasNoErrors();
        $this->assertNull(app(MentorPublication::class)->project($profile));
        $current = $profile->fresh();
        $this->put(route('account.mentor.consent'), ['consent' => '1', 'content_version' => $current->content_version,
            'consent_version' => $current->consent_version])->assertSessionHasNoErrors();
        $this->assertNotNull(app(MentorPublication::class)->project($profile));
        $this->signIn($admin);
        app(ManageMentorVisibility::class)->hide($admin, $profile->fresh(), $profile->fresh()->content_version, 1,
            'Please contact the administrator about your profile.', 'PRIVATE INTERNAL NOTE');
        $this->signIn($mentor);
        $this->get(route('account.mentor'))->assertOk()->assertSee('Please contact the administrator about your profile.')
            ->assertDontSee('PRIVATE INTERNAL NOTE');
        $this->put(route('account.mentor.consent'), ['consent' => '0'])->assertSessionHasNoErrors();
        $current = $profile->fresh();
        $this->put(route('account.mentor.consent'), ['consent' => '1', 'content_version' => $current->content_version,
            'consent_version' => $current->consent_version])->assertSessionHasNoErrors();
        $this->put(route('account.mentor.save'), ['biography' => 'Hidden profile stays private'])->assertSessionHasNoErrors();
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertNotNull($profile->fresh()->hidden_at);
        $this->assertNull(app(MentorPublication::class)->project($profile));
        $this->get('/')->assertDontSee($data['contact_email'])->assertDontSee($data['contact_phone']);
    }

    public function test_self_registered_journey_composes_verification_latest_review_changes_rejection_reopen_and_publication(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $data = $this->data('self');
        $this->post('/register', ['email' => '  SELF.MENTOR@EXAMPLE.TEST ', 'role' => 'mentor', 'password' => 'Mentor-password-123',
            'password_confirmation' => 'Mentor-password-123', 'privacy' => '1'])->assertRedirect(route('account.mentor'));
        $mentor = User::where('email', 'self.mentor@example.test')->sole();
        $this->assertFalse($mentor->hasVerifiedEmail());
        $this->put(route('account.mentor.save'), $data + ['public_display_consent' => '1'])->assertSessionHasNoErrors();
        $profile = $mentor->mentorProfile()->sole();
        $this->assertSame('draft', $profile->approval_status->value);
        $this->assertNull(app(MentorPublication::class)->project($profile));
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $mentor->id, 'hash' => sha1($mentor->email)]))->assertRedirect();
        $this->put(route('account.mentor.save'), [])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame('pending', $profile->approval_status->value);
        $this->assertNull(app(MentorPublication::class)->project($profile));
        $this->signIn($admin);
        $snapshot = app(ReviewMentorProfile::class)->snapshot($admin, $profile->id, 1);
        app(ReviewMentorProfile::class)->requestChanges($admin, $profile, $snapshot['content_version'], 1, 'Clarify the support you offer.', 'PRIVATE INTERNAL NOTE');
        $this->signIn($mentor);
        $this->get(route('account.mentor'))->assertSee('Clarify the support you offer.')->assertDontSee('PRIVATE INTERNAL NOTE');
        $this->put(route('account.mentor.save'), ['biography' => 'Clarified professional experience'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $profile->fresh()->approval_status->value);
        $this->signIn($admin);
        app(ReviewMentorProfile::class)->reject($admin, $profile->fresh(), $profile->fresh()->content_version, 1, 'External review did not pass.');
        $this->signIn($mentor);
        $this->put(route('account.mentor.save'), ['biography' => 'Rejected mentor may save progress'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $profile->fresh()->approval_status->value);
        $this->signIn($admin);
        app(ReviewMentorProfile::class)->reopen($admin, $profile->fresh(), $profile->fresh()->content_version, 1);
        $this->assertSame('draft', $profile->fresh()->approval_status->value);
        $this->signIn($mentor);
        $this->put(route('account.mentor.save'), [])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame(3, $profile->review_cycle);
        $this->signIn($admin);
        $snapshot = app(ReviewMentorProfile::class)->snapshot($admin, $profile->id, 1);
        app(ReviewMentorProfile::class)->approve($admin, $profile, $snapshot['content_version'], 1, 'PRIVATE INTERNAL NOTE');
        $audit = AdminActionLog::where('action', 'mentor_approved')->sole();
        $this->assertSame($snapshot['content_version'], $audit->reviewed_content_version);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertPublicationControls($mentor, $admin, $data);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_new_invitation_and_admin_created_activation_finish_later_with_original_provenance_and_separate_consent(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        foreach (['invitation', 'activation'] as $path) {
            $this->signIn($admin);
            $email = $path.'@example.test';
            $invitation = $path === 'invitation'
                ? app(ManageMentorInvitation::class)->issue($admin, strtoupper($email), 'Invited Željka 李', 1, 'PRIVATE INTERNAL NOTE')
                : app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Created Željka 李', 'email' => strtoupper($email), 'internal_notes' => 'PRIVATE INTERNAL NOTE'], 1);
            $token = $this->jobToken();
            $this->signOut();
            $route = $path === 'invitation' ? '/mentor-invitations/' : '/mentor-activations/';
            $cookie = $path === 'invitation' ? MentorInvitationDestination::COOKIE : MentorActivationDestination::COOKIE;
            $landing = $this->get($route.$invitation->id.'?'.http_build_query(['token' => $token, 'generation' => 1]))->assertOk();
            $this->withCookie($cookie, $landing->getCookie($cookie)->getValue());
            $this->assertStringNotContainsString($token, serialize(session()->all()));
            $this->post($route.$invitation->id, ['password' => 'Mentor-password-123', 'password_confirmation' => 'Mentor-password-123', 'privacy' => '1'])
                ->assertRedirect(route('account.mentor'))->assertSessionHasNoErrors();
            $mentor = User::where('email', $email)->sole();
            $profile = $mentor->mentorProfile()->sole();
            $this->assertTrue($mentor->hasVerifiedEmail());
            $this->assertNull($profile->public_consent_at);
            $this->assertNull($profile->approved_at);
            $this->assertNull(app(MentorPublication::class)->project($profile));
            $this->put(route('account.mentor.save'), ['organization' => 'Saved progress'])->assertSessionHasNoErrors();
            $this->signOut();
            $this->post('/login', ['email' => strtoupper($email), 'password' => 'Mentor-password-123'])->assertRedirect(route('account'));
            $data = $this->data($path);
            $this->put(route('account.mentor.save'), $data)->assertSessionHasNoErrors();
            $this->assertNull(app(MentorPublication::class)->project($profile));
            $this->put(route('account.mentor.save'), ['public_display_consent' => '1'])->assertSessionHasNoErrors();
            if ($path === 'activation') {
                $this->assertNull($profile->fresh()->mentor_checked_at);
                $this->assertNull(app(MentorPublication::class)->project($profile));
                $this->put(route('account.mentor.save'), ['mentor_checked' => '1'])->assertSessionHasNoErrors();
            }
            $audit = AdminActionLog::where('action', 'mentor_'.$path.'_approved')->where('target_user_id', $mentor->id)->sole();
            $issuance = AdminActionLog::where('action', 'mentor_'.$path.'_issued')->where('invitation_id', $invitation->id)->sole();
            $this->assertSame($admin->id, $audit->actor_id);
            $this->assertSame($mentor->id, $audit->performed_by);
            $this->assertSame($issuance->id, $audit->issuance_id);
            $this->assertSame($admin->id, $profile->fresh()->approved_by);
            $this->assertPublicationControls($mentor, $admin, $data);
            $this->assertTrue(Hash::check('Mentor-password-123', $mentor->fresh()->password));
            $this->signOut();
        }
        $this->assertDatabaseCount('mentor_profiles', 2);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('mentor_invitations', 2);
    }

    public function test_existing_mentor_invitation_reuses_fixed_identity_password_and_approval_gate(): void
    {
        $this->post('/register', ['email' => 'existing@example.test', 'role' => 'mentor', 'password' => 'Existing-password-123',
            'password_confirmation' => 'Existing-password-123', 'privacy' => '1'])->assertRedirect(route('account.mentor'));
        $mentor = User::where('email', 'existing@example.test')->sole();
        $password = $mentor->password;
        $data = $this->data('existing');
        $this->put(route('account.mentor.save'), $data)->assertSessionHasNoErrors();
        $profileId = $mentor->mentorProfile()->sole()->id;
        $this->signOut();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $invitation = app(ManageMentorInvitation::class)->issue($admin, '  EXISTING@EXAMPLE.TEST ', 'Existing mentor', 1);
        $token = $this->jobToken();
        $this->assertFalse($mentor->fresh()->hasVerifiedEmail());
        $this->signOut();
        $landing = $this->get('/mentor-invitations/'.$invitation->id.'?'.http_build_query(['token' => $token, 'generation' => 1]))->assertOk();
        $this->withCookie(MentorInvitationDestination::COOKIE, $landing->getCookie(MentorInvitationDestination::COOKIE)->getValue());
        $this->post('/login', ['email' => 'existing@example.test', 'password' => 'Existing-password-123'])->assertRedirect('/mentor-invitations/'.$invitation->id);
        $this->post('/mentor-invitations/'.$invitation->id)->assertSessionHasNoErrors()->assertRedirect(route('account.mentor'));
        $this->assertSame($password, $mentor->fresh()->password);
        $this->assertSame(1, $mentor->fresh()->credential_version);
        $this->assertSame($profileId, $mentor->mentorProfile()->sole()->id);
        $this->assertNull(app(MentorPublication::class)->project($mentor->mentorProfile));
        $this->put(route('account.mentor.save'), ['public_display_consent' => '1'])->assertSessionHasNoErrors();
        $this->assertProjection($mentor->mentorProfile, $data);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('mentor_profiles', 1);
    }
}
