<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Filament\Pages\MentorReview;
use App\Filament\Pages\MentorReviews;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\ManageMentorVisibility;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\ReviewMentorProfile;
use App\Services\Mentors\SaveMentorProfile;
use App\Services\Mentors\SetMentorConsent;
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
        $response->assertOk()->assertSee('Mentors')->assertSee('No profiles await review.');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_pending_review_exposes_request_changes_control_for_the_captured_profile(): void
    {
        // Selected RED uses only existing fixture, page and action APIs before this assertion.
        $profile = $this->pendingProfile();
        $this->administrator();
        Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])
            ->assertSee('Request changes');
    }

    public function test_changes_require_a_separate_message_and_preserve_private_escaped_account_feedback(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        $service = app(ReviewMentorProfile::class);
        try {
            $service->requestChanges($admin, $profile, $profile->content_version, 1, '   ', 'Internal only');
            $this->fail('Changes require a mentor-facing explanation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mentor_message', $e->errors());
        }
        $this->assertDatabaseCount('admin_action_logs', 0);
        $this->assertDatabaseCount('mentor_mail_attempts', 0);
        $message = '<script>Clarify your support offer</script>';
        $service->requestChanges($admin, $profile, $profile->content_version, 1, $message, 'PRIVATE REVIEW NOTE');
        $this->assertSame(MentorApprovalStatus::ChangesRequested, $profile->fresh()->approval_status);
        $audit = AdminActionLog::where('target_user_id', $profile->user_id)->sole();
        $this->assertSame('mentor_changes_requested', $audit->action);
        $this->assertSame($message, $audit->mentor_message);
        $this->assertSame('PRIVATE REVIEW NOTE', $audit->note);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $this->assertSame($profile->content_version, $audit->reviewed_content_version);
        $this->assertSame($profile->review_cycle, $audit->review_cycle);
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertOk()->assertSee('Changes requested.')
            ->assertSee($message)->assertDontSee($message, false)->assertDontSee('PRIVATE REVIEW NOTE');
    }

    public function test_changes_resubmission_opens_one_new_pending_cycle_only_after_eligible_save(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        app(ReviewMentorProfile::class)->requestChanges($admin, $profile, $profile->content_version, 1, 'Clarify your biography.');
        $cycle = $profile->review_cycle;
        $incomplete = app(SaveMentorProfile::class)->execute($profile->user, ['biography' => null], 1);
        $this->assertSame(MentorApprovalStatus::ChangesRequested, $incomplete->approval_status);
        $this->assertSame($cycle, $incomplete->review_cycle);
        $pending = app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Updated and complete biography.'], 1);
        $this->assertSame(MentorApprovalStatus::Pending, $pending->approval_status);
        $this->assertSame($cycle + 1, $pending->review_cycle);
        $this->assertDatabaseHas('mentor_mail_attempts', ['event_type' => 'pending_review', 'review_cycle' => $cycle + 1]);
        app(SaveMentorProfile::class)->execute($profile->user, ['organization' => 'A pending edit'], 1);
        $this->assertSame($cycle + 1, $profile->fresh()->review_cycle);
        $this->assertSame(1, MentorMailAttempt::where('event_type', 'pending_review')->count());
    }

    public function test_reject_stays_a_barrier_until_explicit_nonapproving_reopen_and_later_save(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        $service = app(ReviewMentorProfile::class);
        // Rejection does not require a mentor-facing explanation.
        $service->reject($admin, $profile, $profile->content_version, 1, null, 'PRIVATE REJECTION NOTE');
        $rejected = app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Private revised biography.'], 1)->fresh();
        $this->assertSame(MentorApprovalStatus::Rejected, $rejected->approval_status);
        $this->assertSame($profile->review_cycle, $rejected->review_cycle);
        $this->assertFalse(app(MentorPublication::class)->isPublic($rejected));
        $this->assertSame(0, MentorMailAttempt::where('event_type', 'pending_review')->count());
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertSee('An administrator must reopen review')
            ->assertDontSee('PRIVATE REJECTION NOTE');
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        $service->reopen($admin, $rejected, $rejected->content_version, 1, 'Reopening after external review');
        $reopened = $profile->fresh();
        $this->assertNotContains($reopened->approval_status, [MentorApprovalStatus::Rejected, MentorApprovalStatus::Approved, MentorApprovalStatus::Pending]);
        $this->assertNull($reopened->approved_at);
        $this->assertFalse(app(MentorPublication::class)->isPublic($reopened));
        $this->assertSame(0, MentorMailAttempt::where('event_type', 'pending_review')->count());
        $audit = AdminActionLog::where('action', 'mentor_review_reopened')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($admin->id, $audit->performed_by);
        $pending = app(SaveMentorProfile::class)->execute($profile->user, [], 1);
        $this->assertSame(MentorApprovalStatus::Pending, $pending->approval_status);
        $this->assertSame($profile->review_cycle + 1, $pending->review_cycle);
    }

    public function test_stale_changes_and_reject_cannot_decide_an_unseen_or_already_decided_version(): void
    {
        foreach (['requestChanges', 'reject'] as $action) {
            $profile = $this->pendingProfile();
            $admin = $this->administrator();
            $version = $profile->content_version;
            app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'New unseen biography'], 1);
            $before = $profile->fresh()->getRawOriginal();
            $attempts = MentorMailAttempt::count();
            try {
                app(ReviewMentorProfile::class)->$action($admin, $profile, $version, 1, 'Mentor explanation');
                $this->fail('Stale '.$action.' must require another review.');
            } catch (ValidationException $e) {
                $this->assertSame([ReviewMentorProfile::STALE_MESSAGE], $e->errors()['profile']);
            }
            $this->assertSame($before, $profile->fresh()->getRawOriginal());
            $this->assertSame($attempts, MentorMailAttempt::count());
            $profile->refresh();
            app(ReviewMentorProfile::class)->$action($admin, $profile, $profile->content_version, 1, 'Mentor explanation');
            $audits = AdminActionLog::count();
            $attempts = MentorMailAttempt::count();
            try {
                app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
                $this->fail('A competing decision cannot overwrite '.$action.'.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('profile', $e->errors());
            }
            $this->assertSame($audits, AdminActionLog::count());
            $this->assertSame($attempts, MentorMailAttempt::count());
        }
    }

    public function test_hide_show_overlay_survives_save_and_consent_without_email_or_public_note_leakage(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
        $profile->refresh();
        $before = $profile->getRawOriginal();
        $attempts = MentorMailAttempt::count();
        $visibility = app(ManageMentorVisibility::class);
        try {
            $visibility->hide($admin, $profile, $profile->content_version, 1, ' ', 'INTERNAL HIDE NOTE');
            $this->fail('Hide requires a mentor-facing explanation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mentor_message', $e->errors());
        }
        $reason = '<script>External review in progress</script>';
        $visibility->hide($admin, $profile, $profile->content_version, 1, $reason, 'INTERNAL HIDE NOTE');
        $profile->refresh();
        foreach (['approval_status', 'approved_at', 'approved_by', 'public_consent_at', 'consent_version'] as $field) {
            $this->assertSame($before[$field], $profile->getRawOriginal($field), $field);
        }
        $this->assertSame($reason, $profile->hide_reason);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->actingAs($profile->user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertSee($reason)->assertDontSee($reason, false)->assertDontSee('INTERNAL HIDE NOTE');
        app(SetMentorConsent::class)->execute($profile->user, ['consent' => false], 1);
        $profile->refresh();
        app(SetMentorConsent::class)->execute($profile->user, [
            'consent' => true, 'content_version' => $profile->content_version, 'consent_version' => $profile->consent_version,
        ], 1);
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Updated while hidden'], 1);
        $profile->refresh();
        $this->assertNotNull($profile->hidden_at);
        $this->assertSame($reason, $profile->hide_reason);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        $visibility->show($admin, $profile, $profile->content_version, 1);
        $profile->refresh();
        $this->assertNull($profile->hidden_at);
        $this->assertSame(MentorApprovalStatus::Approved, $profile->approval_status);
        $projection = app(MentorPublication::class)->project($profile);
        $this->assertNotNull($projection);
        foreach ([$reason, 'INTERNAL HIDE NOTE', 'private-contact@example.test'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($projection));
        }
        $this->assertSame($attempts, MentorMailAttempt::count());
    }

    public function test_rejected_and_approved_profiles_have_real_review_list_controls_for_reopen_hide_and_show(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        app(ReviewMentorProfile::class)->reject($admin, $profile, $profile->content_version, 1);
        // The record must remain reachable through a real list action after leaving Pending.
        Livewire::withQueryParams(['tab' => 'all'])->test(MentorReviews::class)->assertSee($profile->full_name)
            ->assertSee('/admin/mentor-review/'.$profile->id, false);
        Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])->assertSee('Reopen review')->assertSee('Hide profile');
        app(ReviewMentorProfile::class)->reopen($admin, $profile->fresh(), $profile->fresh()->content_version, 1);
        $profile = app(SaveMentorProfile::class)->execute($profile->user, [], 1);
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
        $profile->refresh();
        app(ManageMentorVisibility::class)->hide($admin, $profile, $profile->content_version, 1, 'Review restriction');
        Livewire::withQueryParams(['tab' => 'all'])->test(MentorReviews::class)->assertSee($profile->full_name)
            ->assertSee('/admin/mentor-review/'.$profile->id, false);
        Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])->assertSee('Show profile');
    }

    public function test_changes_reject_reopen_and_hide_reauthorize_current_admin_and_credentials(): void
    {
        $profile = $this->pendingProfile();
        foreach (['requestChanges', 'reject', 'reopen', 'hide', 'show'] as $action) {
            foreach ([['status' => 'inactive'], ['role' => 'mentor'], ['credential_version' => 2]] as $change) {
                $admin = $this->administrator();
                User::whereKey($admin->id)->update($change);
                $service = in_array($action, ['hide', 'show']) ? app(ManageMentorVisibility::class) : app(ReviewMentorProfile::class);
                try {
                    $service->$action($admin, $profile, $profile->content_version, 1, 'Explanation');
                    $this->fail('Fresh administrator authorization required for '.$action);
                } catch (HttpException $e) {
                    $this->assertSame(403, $e->getStatusCode());
                }
            }
        }
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $this->assertDatabaseCount('admin_action_logs', 0);
    }

    public function test_changes_page_validates_message_and_requires_reload_after_a_stale_review(): void
    {
        $profile = $this->pendingProfile();
        $this->administrator();
        $page = Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])
            ->call('requestChanges')->assertHasErrors('mentorMessage');
        app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'A revised pending biography'], 1);
        $page->set('mentorMessage', 'Clarify your experience')->set('internalNote', 'INTERNAL PAGE NOTE')
            ->call('requestChanges')->assertHasErrors('profile')->assertSee('Reload profile');
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $page->call('reviewProfile', $profile->id)->set('mentorMessage', 'Clarify your experience')
            ->set('internalNote', 'INTERNAL PAGE NOTE')->call('requestChanges')->assertHasNoErrors()
            ->assertSee('Changes requested.');
        $this->assertSame(MentorApprovalStatus::ChangesRequested, $profile->fresh()->approval_status);
        $this->assertSame('INTERNAL PAGE NOTE', AdminActionLog::where('action', 'mentor_changes_requested')->sole()->note);
    }

    public function test_reject_reopen_and_hide_controls_commit_only_after_the_named_confirmation(): void
    {
        $profile = $this->pendingProfile();
        $this->administrator();
        $page = Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])
            ->call('confirmRejection')->assertSee('Confirm rejection')
            ->assertSee('The mentor cannot resubmit until an administrator reopens review.');
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $page->call('cancelConfirmation')->assertDontSee('Confirm rejection')->call('confirmRejection')
            ->call('reject')->assertHasNoErrors()->assertSee('Reopen review');
        $this->assertSame(MentorApprovalStatus::Rejected, $profile->fresh()->approval_status);
        $page->call('reopen')->assertHasNoErrors()->assertSee('Review reopened.')
            ->set('mentorMessage', 'Restriction visible to mentor')->call('confirmHide')->assertSee('Confirm hide');
        $this->assertNull($profile->fresh()->hidden_at);
        $page->call('hide')->assertHasNoErrors()->assertSee('Show profile');
        $this->assertSame('Restriction visible to mentor', $profile->fresh()->hide_reason);
        $page->call('show')->assertHasNoErrors();
        $this->assertNull($profile->fresh()->hidden_at);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->fresh()->approval_status);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
    }

    public function test_stale_hide_show_and_reopen_never_overwrite_newer_profile_changes(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        $visibility = app(ManageMentorVisibility::class);
        $review = app(ReviewMentorProfile::class);
        foreach (['hide', 'show', 'reopen'] as $action) {
            if ($action === 'show') {
                $visibility->hide($admin, $profile->fresh(), $profile->fresh()->content_version, 1, 'Existing hide');
            } elseif ($action === 'reopen') {
                $review->reject($admin, $profile->fresh(), $profile->fresh()->content_version, 1);
            }
            $version = $profile->fresh()->content_version;
            app(SaveMentorProfile::class)->execute($profile->user, ['biography' => 'Edited before '.$action], 1);
            $before = $profile->fresh()->getRawOriginal();
            $audits = AdminActionLog::count();
            $service = $action === 'reopen' ? $review : $visibility;
            try {
                $service->$action($admin, $profile, $version, 1, 'Explanation');
                $this->fail('Stale '.$action.' cannot change the profile.');
            } catch (ValidationException $e) {
                $this->assertSame([ReviewMentorProfile::STALE_MESSAGE], $e->errors()['profile']);
            }
            $this->assertSame($before, $profile->fresh()->getRawOriginal());
            $this->assertSame($audits, AdminActionLog::count());
        }
    }

    public function test_show_removes_only_hide_and_preserves_withdrawn_consent_and_approval(): void
    {
        $profile = $this->pendingProfile();
        $admin = $this->administrator();
        app(ReviewMentorProfile::class)->approve($admin, $profile, $profile->content_version, 1);
        $profile->refresh();
        app(ManageMentorVisibility::class)->hide($admin, $profile, $profile->content_version, 1, 'Restriction');
        app(SetMentorConsent::class)->execute($profile->user, ['consent' => false], 1);
        $profile->refresh();
        $before = $profile->getRawOriginal();
        app(ManageMentorVisibility::class)->show($admin, $profile, $profile->content_version, 1);
        $profile->refresh();
        foreach (['approval_status', 'approved_by', 'approved_at', 'public_consent_at', 'consent_withdrawn_at', 'consent_version'] as $field) {
            $this->assertSame($before[$field], $profile->getRawOriginal($field), $field);
        }
        $this->assertNull($profile->hidden_at);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
    }

    public function test_review_renders_every_field_and_keeps_one_captured_version_until_reload(): void
    {
        $profile = $this->pendingProfile();
        $this->administrator();
        $page = Livewire::test(MentorReview::class, ['profile' => (string) $profile->id])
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
        $this->assertSame(0, MentorMailAttempt::whereIn('event_type', ['approval', 'rejection', 'changes_requested'])->count());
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
        $page = Livewire::test(MentorReview::class, ['profile' => (string) $profile->id]);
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
