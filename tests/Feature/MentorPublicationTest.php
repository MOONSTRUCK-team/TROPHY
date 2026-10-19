<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\MentorPublication;
use App\Services\Mentors\SaveMentorProfile;
use App\Services\Mentors\SetMentorConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorPublicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
    }

    private function mentor(): User
    {
        return app(RegisterAccount::class)->execute([
            'role' => 'mentor', 'email' => fake()->unique()->safeEmail(),
            'password' => 'a-long-password-123',
        ]);
    }

    private function approved(): array
    {
        $user = $this->mentor();
        $user->forceFill(['email_verified_at' => now()])->save();
        $data = ['full_name' => 'Željka 李', 'organization' => 'Research lab',
            'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products.',
            'contact_email' => 'private-contact@example.test', 'contact_phone' => '+381 11 123456',
            'availability' => 'available', 'public_display_consent' => true];
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            $data[$table] = [DB::table($table)->insertGetId(['name' => 'Sample '.$table.' '.$user->id, 'active' => true])];
        }
        $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
        $admin = User::factory()->create(['role' => 'administrator']);
        $profile->forceFill(['approval_status' => 'approved', 'approved_at' => now(),
            'approved_by' => $admin->id, 'authorizing_admin_id' => $admin->id,
            'internal_notes' => 'PRIVATE ADMIN NOTE', 'review_message' => 'PRIVATE REVIEW MESSAGE'])->save();

        return [$user, $profile->refresh()];
    }

    public function test_consent_withdraw_control_is_separate_from_profile_validation(): void
    {
        [$user, $profile] = $this->approved();
        $page = $this->actingAs($user)->withSession(['credential_version' => 1])->get(route('account.mentor'));
        $page->assertOk()->assertSee('Withdraw public-display consent');
        $html = new \DOMDocument;
        @$html->loadHTML($page->getContent());
        $xpath = new \DOMXPath($html);
        $consentForm = $xpath->query('//form[@action="'.route('account.mentor.consent').'"]');
        $this->assertSame(1, $consentForm->length);
        $this->assertSame(0, $xpath->query('.//*[@name="biography" or @required]', $consentForm->item(0))->length);
        $before = $profile->getAttributes();
        $this->put(route('account.mentor.consent'), ['consent' => false,
            'biography' => '', 'contact_email' => 'invalid', 'mentor_profile_id' => 99999,
            'content_version' => 0, 'consent_version' => 0])
            ->assertRedirect(route('account.mentor'))->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertNotNull($profile->consent_withdrawn_at);
        $this->assertSame($before['biography'], $profile->biography);
        $this->assertSame($before['content_version'], $profile->content_version);
        $this->assertSame($before['consent_version'] + 1, $profile->consent_version);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
    }

    public function test_publication_uses_fresh_state_for_every_independent_gate(): void
    {
        [$user, $profile] = $this->approved();
        $publication = app(MentorPublication::class);
        $this->assertTrue($publication->isPublic($profile));
        foreach (['draft', 'pending', 'changes_requested', 'rejected'] as $status) {
            MentorProfile::whereKey($profile->id)->update(['approval_status' => $status]);
            $this->assertFalse($publication->isPublic($profile), $status);
        }
        MentorProfile::whereKey($profile->id)->update(['approval_status' => 'approved']);
        foreach ([['hidden_at' => now()], ['public_consent_at' => null], ['consent_withdrawn_at' => now()],
            ['consent_text_version' => 'obsolete'], ['biography' => null]] as $change) {
            MentorProfile::whereKey($profile->id)->update($change);
            $this->assertFalse($publication->isPublic($profile), array_key_first($change));
            MentorProfile::whereKey($profile->id)->update(array_intersect_key($profile->getAttributes(), $change));
        }
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['status' => 'invited'],
            ['role' => 'student'], ['email_verified_at' => null]] as $change) {
            User::whereKey($user->id)->update($change);
            $this->assertFalse($publication->isPublic($profile), array_key_first($change));
            User::whereKey($user->id)->update(array_intersect_key($user->getAttributes(), $change));
        }
        foreach (['invitation', 'admin_created'] as $path) {
            MentorProfile::whereKey($profile->id)->update(['joining_path' => $path, 'mentor_checked_at' => null]);
            $this->assertSame($path === 'invitation', $publication->isPublic($profile));
            MentorProfile::whereKey($profile->id)->update(['mentor_checked_at' => now()]);
            $this->assertTrue($publication->isPublic($profile));
        }
        MentorProfile::whereKey($profile->id)->update(['availability' => 'not_accepting_requests']);
        $this->assertTrue($publication->isPublic($profile));
        DB::table('expertise_areas')->update(['active' => false]);
        $this->assertFalse($publication->isPublic($profile));
        $this->assertNull($publication->project($profile));
    }

    public function test_consent_restore_checks_versions_and_never_removes_administrator_hide(): void
    {
        [$user, $profile] = $this->approved();
        $this->actingAs($user)->withSession(['credential_version' => 1]);
        $this->put(route('account.mentor.consent'), ['consent' => false])->assertSessionHasNoErrors();
        $profile->refresh();
        $versions = ['content_version' => $profile->content_version, 'consent_version' => $profile->consent_version];
        $this->put(route('account.mentor.consent'), ['consent' => true])->assertSessionHasErrors(['content_version', 'consent_version']);
        $this->put(route('account.mentor.consent'), ['consent' => true, 'content_version' => $profile->content_version - 1,
            'consent_version' => $profile->consent_version])->assertSessionHasErrors('consent');
        $this->put(route('account.mentor.consent'), ['consent' => true, 'content_version' => $profile->content_version,
            'consent_version' => 0])->assertSessionHasErrors('consent');
        MentorProfile::whereKey($profile->id)->update(['hidden_at' => now(), 'hide_reason' => 'Please contact the administrator.']);
        $this->put(route('account.mentor.consent'), ['consent' => true] + $versions)->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertNotNull($profile->hidden_at);
        $this->assertNull($profile->consent_withdrawn_at);
        $this->assertSame(MentorProfileCompleteness::CONSENT_TEXT_VERSION, $profile->consent_text_version);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        MentorProfile::whereKey($profile->id)->update(['hidden_at' => null]);
        $this->assertTrue(app(MentorPublication::class)->isPublic($profile));
    }

    public function test_consent_grant_uses_persisted_incomplete_pending_or_unchecked_profile_without_publishing(): void
    {
        foreach ([['biography' => null], ['approval_status' => 'pending'],
            ['joining_path' => 'admin_created', 'mentor_checked_at' => null]] as $change) {
            [$user, $profile] = $this->approved();
            $profile->forceFill($change + ['consent_withdrawn_at' => now()])->save();
            $this->actingAs($user)->withSession(['credential_version' => 1])
                ->put(route('account.mentor.consent'), ['consent' => true,
                    'content_version' => $profile->content_version, 'consent_version' => $profile->consent_version,
                    'biography' => 'Forged complete data', 'approval_status' => 'approved', 'mentor_checked_at' => now()])
                ->assertSessionHasNoErrors();
            $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
            foreach ($change as $key => $value) {
                $actual = $profile->fresh()->$key;
                $this->assertSame($value, $actual instanceof \BackedEnum ? $actual->value : $actual);
            }
        }
    }

    public function test_private_projection_allowlists_professional_fields_and_orders_taxonomies(): void
    {
        [$user, $profile] = $this->approved();
        $publication = app(MentorPublication::class);
        $this->assertNull($publication->project($this->mentor()->mentorProfile));
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            $ids = [];
            foreach (['Zebra', 'Alpha', 'Inactive secret'] as $name) {
                $ids[] = DB::table($table)->insertGetId(['name' => $name.' '.$table, 'active' => $name !== 'Inactive secret']);
            }
            $profile->$relation()->sync($ids);
        }
        $profile->load('user', 'expertiseAreas');
        $projection = $publication->project($profile);
        $this->assertSame(['id', 'full_name', 'organization', 'job_title', 'biography', 'availability',
            'expertise_areas', 'industry_domains', 'support_types'], array_keys($projection));
        foreach (array_keys(MentorProfileCompleteness::TAXONOMIES) as $table) {
            $this->assertSame(['Alpha '.$table, 'Zebra '.$table], array_column($projection[$table], 'name'));
            $this->assertSame(['id', 'name'], array_keys($projection[$table][0]));
        }
        foreach (['private-contact@example.test', '+381 11 123456', 'PRIVATE ADMIN NOTE',
            'PRIVATE REVIEW MESSAGE', $user->email, 'password', 'remember_token', 'approved_by', 'content_version',
            'consent_version', 'public_consent_at', 'pivot', 'created_at', 'user_id'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($projection));
        }
        $profile->supportTypes()->detach();
        $this->assertNull($publication->project($profile));
    }

    public function test_consent_authorization_reloads_owner_role_activity_and_current_session(): void
    {
        $this->put('/account/mentor-profile/consent', ['consent' => false])->assertRedirect('/login');
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['role' => 'student'], ['credential_version' => 2]] as $change) {
            [$user, $profile] = $this->approved();
            User::whereKey($user->id)->update($change);
            try {
                app(SetMentorConsent::class)->execute($user, ['consent' => false], 1);
                $this->fail('Expected current owner authorization denial');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertNull($profile->fresh()->consent_withdrawn_at);
        }
        $owner = $this->mentor();
        [$other, $profile] = $this->approved();
        $this->actingAs($owner)->withSession(['credential_version' => 1])
            ->put('/account/mentor-profile/consent', ['consent' => false, 'mentor_profile_id' => $profile->id])
            ->assertSessionHasNoErrors();
        $this->assertNull($profile->fresh()->consent_withdrawn_at);
        $this->assertNotNull($owner->mentorProfile()->firstOrFail()->consent_withdrawn_at);
    }

    public function test_approved_incomplete_candidate_rejects_all_changes_before_any_write(): void
    {
        [$user, $profile] = $this->approved();
        $before = $profile->getAttributes();
        $name = $user->fresh()->name;
        $pivots = [];
        foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
            $pivots[$field] = $profile->$relation()->pluck($field.'.id')->all();
        }
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        try {
            app(SaveMentorProfile::class)->execute($user, ['full_name' => 'Unsaved new name',
                'organization' => '', 'job_title' => '', 'biography' => '', 'expertise_areas' => [],
                'industry_domains' => [], 'support_types' => [], 'content_version' => $profile->content_version,
                'consent_version' => $profile->consent_version], 1);
            $this->fail('Expected incomplete approved candidate rejection');
        } catch (ValidationException $e) {
            foreach (['organization', 'job_title', 'biography', 'expertise_areas', 'industry_domains', 'support_types'] as $field) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $this->assertSame([], $writes, 'Incomplete approved candidate must be rejected before any profile/name/pivot write.');
        $this->assertSame($before, $profile->fresh()->getAttributes());
        $this->assertSame($name, $user->fresh()->name);
        foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
            $this->assertSame($pivots[$field], $profile->$relation()->pluck($field.'.id')->all());
        }
        $this->assertTrue(app(MentorPublication::class)->isPublic($profile));
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->from(route('account.mentor'))->put(route('account.mentor.save'), ['biography' => ''])
            ->assertSessionHasErrors('biography');
        // Carry the browser's session cookie across the redirect. With JSON sessions,
        // an artificial new session ID cannot rehydrate the flashed error bag.
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get(route('account.mentor'))->assertSee('Your changes were not saved.')
            ->assertSee('Your previously saved profile is unchanged.')
            ->assertSee('Withdraw public-display consent');
        $this->put(route('account.mentor.consent'), ['consent' => false])->assertSessionHasNoErrors();
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
    }

    public function test_approved_valid_edits_publish_immediately_and_preserve_approval_and_authorizer(): void
    {
        [$user, $profile] = $this->approved();
        $before = $profile->getAttributes();
        $newSupport = DB::table('support_types')->insertGetId(['name' => 'New support', 'active' => true]);
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), ['full_name' => 'Updated Željka', 'biography' => 'Updated public biography.',
                'support_types' => [$newSupport], 'content_version' => $profile->content_version,
                'consent_version' => $profile->consent_version, 'approval_status' => 'pending',
                'approved_by' => $user->id, 'authorizing_admin_id' => $user->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Your profile is saved. Your approval remains valid.');
        $profile->refresh();
        $this->assertSame($before['content_version'] + 1, $profile->content_version);
        foreach (['approval_status', 'approved_at', 'approved_by', 'authorizing_admin_id', 'review_cycle',
            'public_consent_at', 'consent_version', 'hidden_at', 'submitted_at'] as $field) {
            $this->assertSame($before[$field], $profile->getAttributes()[$field], $field);
        }
        $this->assertSame('Updated Željka', $user->fresh()->name);
        $projection = app(MentorPublication::class)->project($profile);
        $this->assertSame('Updated public biography.', $projection['biography']);
        $this->assertSame([['id' => $newSupport, 'name' => 'New support']], $projection['support_types']);
    }

    public function test_stale_save_cannot_lose_withdrawal_or_overwrite_newer_content(): void
    {
        [$user, $profile] = $this->approved();
        $versions = ['content_version' => $profile->content_version, 'consent_version' => $profile->consent_version];
        $this->actingAs($user)->withSession(['credential_version' => 1]);
        $this->put(route('account.mentor.consent'), ['consent' => false])->assertSessionHasNoErrors();
        $this->put(route('account.mentor.save'), ['biography' => 'Stale unsaved biography', 'public_display_consent' => true] + $versions)
            ->assertSessionHasErrors('profile');
        $this->assertSame('Helping founders build useful products.', $profile->fresh()->biography);
        $this->assertNotNull($profile->fresh()->consent_withdrawn_at);
        $this->assertFalse(app(MentorPublication::class)->isPublic($profile));
        // Omitting old client versions never grants consent after a withdrawal either.
        $this->put(route('account.mentor.save'), ['biography' => 'Current private update', 'public_display_consent' => true])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($profile->fresh()->consent_withdrawn_at);
        $profile->refresh();
        $this->put(route('account.mentor.save'), ['biography' => 'Newer saved update', 'content_version' => $profile->content_version])
            ->assertSessionHasNoErrors();
        $this->put(route('account.mentor.save'), ['biography' => 'Older overwritten update', 'content_version' => $profile->content_version])
            ->assertSessionHasErrors('profile');
        $this->assertSame('Newer saved update', $profile->fresh()->biography);
    }

    public function test_pending_rejected_and_hidden_saves_preserve_independent_review_and_consent(): void
    {
        foreach ([['approval_status' => 'pending'], ['approval_status' => 'rejected'], ['hidden_at' => now()]] as $state) {
            [$user, $profile] = $this->approved();
            $profile->forceFill($state)->save();
            $profile->refresh();
            $before = $profile->getAttributes();
            $updated = app(SaveMentorProfile::class)->execute($user, ['biography' => 'Valid update',
                'hidden_at' => null, 'approval_status' => 'approved'], 1);
            $this->assertSame($before['approval_status'], $updated->approval_status->value);
            foreach (['review_cycle', 'approved_by', 'hidden_at', 'consent_version', 'public_consent_at'] as $field) {
                $this->assertSame($before[$field], $updated->getAttributes()[$field]);
            }
            $this->assertFalse(app(MentorPublication::class)->isPublic($updated));
            if ($updated->approval_status === MentorApprovalStatus::Pending) {
                $updated = app(SaveMentorProfile::class)->execute($user, ['biography' => ''], 1);
                $this->assertSame(MentorApprovalStatus::Pending, $updated->approval_status);
                $this->assertNull($updated->completed_at);
            }
        }
    }
}
