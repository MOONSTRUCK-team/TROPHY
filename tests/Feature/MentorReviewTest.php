<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Filament\Pages\MentorReviews;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\ReviewMentorProfile;
use App\Services\Mentors\SaveMentorProfile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
        config(['mail.default' => 'array']);
    }

    private function pendingProfile(): MentorProfile
    {
        $mentor = app(RegisterAccount::class)->execute([
            'role' => 'mentor', 'email' => fake()->unique()->safeEmail(),
            'password' => 'a-long-password-123',
        ]);
        $mentor->forceFill(['email_verified_at' => now()])->save();
        $data = [
            'full_name' => 'Željka Review Mentor', 'organization' => 'Review research lab',
            'job_title' => 'Principal investigator', 'biography' => 'The reviewed biography.',
            'contact_email' => 'private-contact@example.test', 'contact_phone' => '+381 11 123456',
            'availability' => 'limited', 'public_display_consent' => true,
        ];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId([
                'name' => 'Review '.$table.' '.$mentor->id, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ])];
        }

        return app(SaveMentorProfile::class)->execute($mentor, $data, 1)->fresh();
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    public function test_active_administrator_can_open_mentor_reviews_to_approve_profiles(): void
    {
        // Selected RED: only existing account, session and HTTP APIs execute before assertOk.
        $this->administrator();
        $response = $this->get('/admin/mentor-reviews');
        $response->assertOk()->assertSee('Mentor reviews')->assertSee('No profiles await review.');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_review_renders_every_field_and_keeps_one_captured_version_until_reload(): void
    {
        $profile = $this->pendingProfile();
        $this->administrator();
        $page = Livewire::test(MentorReviews::class)->call('reviewProfile', $profile->id)
            ->assertSet('reviewedVersion', $profile->content_version);
        foreach (['Željka Review Mentor', 'Review research lab', 'Principal investigator',
            'The reviewed biography.', 'private-contact@example.test', '+381 11 123456',
            'Limited', 'Review expertise_areas', 'Review industry_domains', 'Review support_types',
            'Public-display consent', 'Private'] as $text) {
            $page->assertSee($text);
        }
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'A newer unseen biography.'], 1);
        $page->call('$refresh')->assertSee('The reviewed biography.')
            ->assertDontSee('A newer unseen biography.')->assertSet('reviewedVersion', $profile->content_version);
        $page->call('reviewProfile', $profile->id)->assertSee('A newer unseen biography.')
            ->assertSet('reviewedVersion', $profile->fresh()->content_version);
    }

    public function test_approve_exact_version_records_durable_status_and_immutable_attribution(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        $before = $profile->getRawOriginal();
        $this->travelTo(now()->startOfSecond());
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1, 'Internal vetting note');
        $profile->refresh();
        $this->assertSame(MentorApprovalStatus::Approved, $profile->approval_status);
        $this->assertSame($admin->id, $profile->approved_by);
        $this->assertTrue(now()->equalTo($profile->approved_at));
        foreach (['content_version', 'public_consent_at', 'consent_version', 'submitted_at', 'review_cycle'] as $field) {
            $this->assertSame($before[$field], $profile->getRawOriginal($field), $field);
        }
        $audit = AdminActionLog::where('target_user_id', $profile->user_id)->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertSame($profile->content_version, $audit->reviewed_content_version);
        $this->assertSame('Internal vetting note', $audit->note);
        $this->assertTrue(now()->equalTo($audit->created_at));
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->assertDatabaseHas('mentor_mail_attempts', [
            'user_id' => $profile->user_id, 'recipient' => $profile->user->email, 'status' => 'queued',
        ]);
        foreach (['update', 'delete'] as $operation) {
            try {
                $operation === 'update' ? $audit->update(['note' => 'Rewritten']) : $audit->delete();
                $this->fail('Decision history must be immutable.');
            } catch (\LogicException $e) {
                $this->assertSame('Audit records are immutable.', $e->getMessage());
            }
        }
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertOk()->assertSee('Approved.')
            ->assertDontSee('Internal vetting note');
    }

    public function test_stale_and_duplicate_approve_have_no_profile_audit_or_outcome_effects(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        $version = $profile->content_version;
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Latest pending content.'], 1);
        $saved = $profile->fresh()->getRawOriginal();
        try {
            app(ReviewMentorProfile::class)->approve($admin, $profile, $version, 1);
            $this->fail('An unseen profile version cannot be approved.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Reload', implode(' ', $e->errors()['profile']));
        }
        $this->assertSame($saved, $profile->fresh()->getRawOriginal());
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $profile->refresh();
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
        $approved = $profile->fresh()->getRawOriginal();
        try {
            app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
            $this->fail('A duplicate decision cannot append an event.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('profile', $e->errors());
        }
        $this->assertSame($approved, $profile->fresh()->getRawOriginal());
        $this->assertDatabaseCount('admin_action_logs', 1);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
    }

    public function test_approve_rechecks_current_completeness_instead_of_completed_timestamp(): void
    {
        foreach (['biography', 'expertise_areas', 'industry_domains', 'support_types'] as $missing) {
            $profile = $this->pendingProfile();
            if ($missing === 'biography') {
                $profile->forceFill(['biography' => null])->save();
            } else {
                DB::table($missing)->where('name', 'Review '.$missing.' '.$profile->user_id)->update(['active' => false]);
            }
            $profile->refresh();
            $this->assertNotNull($profile->completed_at);
            $admin = $this->administrator();
            try {
                app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
                $this->fail('Incomplete current data cannot be approved: '.$missing);
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
            $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        }
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
    }

    public function test_approve_reauthorizes_inactive_role_changed_and_stale_credential_administrators(): void
    {
        $profile = $this->pendingProfile();
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['role' => 'mentor'], ['credential_version' => 2]] as $change) {
            $admin = $this->administrator();
            User::whereKey($admin->id)->update($change);
            try {
                app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
                $this->fail('Expected fresh administrator authorization.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
    }

    public function test_forged_administrator_identity_cannot_approve_for_signed_in_mentor(): void
    {
        $profile = $this->pendingProfile();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get('/admin/mentor-reviews')->assertForbidden();
        try {
            app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
            $this->fail('A supplied administrator identity cannot replace the authenticated actor.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
    }

    public function test_approve_page_conflict_requires_reload_before_a_new_decision(): void
    {
        $profile = $this->pendingProfile();
        $this->administrator();
        $page = Livewire::test(MentorReviews::class)->call('reviewProfile', $profile->id);
        app(SaveMentorProfile::class)->execute($profile->user, ['organization' => 'New organization'], 1);
        $page->call('approve')->assertHasErrors('profile')
            ->assertSee('This profile changed after you opened it. Reload the profile and review the latest information before deciding.')
            ->assertSee('Reload profile');
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $page->call('reviewProfile', $profile->id)->assertSee('New organization')
            ->call('approve')->assertHasNoErrors();
        $this->assertSame(MentorApprovalStatus::Approved, $profile->fresh()->approval_status);
        $this->assertSame(1, MentorMailAttempt::count());
    }
}
