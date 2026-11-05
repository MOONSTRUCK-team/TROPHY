<?php

namespace Tests\Feature;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorAvailability;
use App\Filament\Pages\MentorReviews;
use App\Filament\Pages\MentorTaxonomies;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\SaveMentorProfile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MentorProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
    }

    private function mentor(array $overrides = []): User
    {
        return app(RegisterAccount::class)->execute(array_replace([
            'role' => 'mentor', 'email' => fake()->unique()->safeEmail(),
            'password' => 'a-long-password-123',
        ], $overrides));
    }

    private function completeData(): array
    {
        $data = ['full_name' => 'Željka Mentor', 'organization' => 'Research lab',
            'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products.',
            'contact_email' => 'private@example.test', 'availability' => 'not_accepting_requests'];
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            $data[$table] = [DB::table($table)->insertGetId(['name' => 'Sample '.$table, 'active' => true,
                'created_at' => now(), 'updated_at' => now()])];
        }

        return $data;
    }

    public function test_email_confirmation_as_last_step_submits_saved_profile_once(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $user = $this->mentor();
        app(SaveMentorProfile::class)->execute($user, $this->completeData() + ['public_display_consent' => true], 1);
        $this->assertSame(MentorApprovalStatus::Draft, $user->mentorProfile()->first()->approval_status);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->withSession(['credential_version' => 1])->get($url)->assertRedirect();
        $this->get($url)->assertRedirect();
        $profile = $user->mentorProfile()->firstOrFail();
        $this->assertSame(MentorApprovalStatus::Pending, $profile->approval_status);
        $this->assertSame(1, $profile->review_cycle);
        $this->assertDatabaseCount('mentor_mail_attempts', 1);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(MentorReviews::class)->assertSee($profile->full_name);
    }

    public function test_complete_unverified_mentor_sees_the_review_blocker_and_next_step(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), $this->completeData() + ['public_display_consent' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('account.mentor'))
            ->assertSessionHas('status', 'Your profile is saved, but has not been sent for review. Confirm your login email to send it to administrators.');
        $this->get(route('account.mentor'))->assertOk()->assertSeeInOrder([
            'Your profile is complete.', 'Not submitted for review', 'Confirm your login email', 'Professional details',
        ])->assertSee('href="'.route('verification.notice').'"', false);
        $profile = $user->mentorProfile()->firstOrFail();
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->submitted_at);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Livewire::test(MentorReviews::class)->assertDontSee($profile->full_name);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->withSession(['credential_version' => 1])->get($url)
            ->assertRedirect(route('account.mentor'));
        $this->get(route('account.mentor'))->assertOk()->assertSee('Pending review')->assertDontSee('Not submitted for review');
        $this->assertSame(MentorApprovalStatus::Pending, $profile->fresh()->approval_status);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Livewire::test(MentorReviews::class)->assertSee($profile->full_name);
    }

    public function test_separate_consent_as_last_step_submits_only_an_eligible_profile(): void
    {
        $savedData = $this->completeData();
        foreach ([true, false] as $complete) {
            $user = $this->mentor();
            $user->forceFill(['email_verified_at' => now()])->save();
            $data = $savedData;
            if (! $complete) {
                $data['biography'] = '';
            }
            $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
            $this->actingAs($user)->withSession(['credential_version' => 1])
                ->put(route('account.mentor.consent'), ['consent' => '1', 'content_version' => $profile->content_version, 'consent_version' => $profile->consent_version])
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($complete ? MentorApprovalStatus::Pending : MentorApprovalStatus::Draft, $profile->fresh()->approval_status);
        }
    }

    public function test_rename_action_selects_the_correct_category_across_catalogs(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(MentorTaxonomies::class);
        foreach (['industry_domains', 'support_types', 'expertise_areas'] as $table) {
            $id = DB::table($table)->insertGetId(['name' => 'Original '.$table, 'active' => true]);
            $page->call('editCategory', $table, $id)->assertSet('catalog', $table)
                ->assertSet('categoryId', $id)->assertSet('name', 'Original '.$table)->assertDispatched('category-edit')
                ->set('name', 'Changed '.$table)->call('saveCategory')->assertHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Changed '.$table]);
            $this->assertSame(1, DB::table($table)->count());
        }
    }

    public function test_complete_verified_consenting_save_enters_pending_once(): void
    {
        $user = $this->mentor();
        $user->forceFill(['email_verified_at' => now()])->save();
        $data = $this->completeData() + ['public_display_consent' => '1'];
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $profile = $user->mentorProfile()->firstOrFail();
        $this->assertSame(MentorApprovalStatus::Pending, $profile->approval_status);
        $this->assertSame(1, $profile->review_cycle);
        $this->assertNotNull($profile->completed_at);
        $this->assertNotNull($profile->submitted_at);
        $this->assertNotNull($profile->public_consent_at);
        $this->assertNull($profile->approved_at);
        $submitted = $profile->submitted_at;
        $version = $profile->content_version;
        $this->put(route('account.mentor.save'), ['biography' => 'Latest pending biography.'])->assertSessionHasNoErrors();
        $profile->refresh();
        $this->assertSame(MentorApprovalStatus::Pending, $profile->approval_status);
        $this->assertSame(1, $profile->review_cycle);
        $this->assertTrue($submitted->equalTo($profile->submitted_at));
        $this->assertSame($version + 1, $profile->content_version);
        $this->get(route('account.mentor'))->assertSee('Pending review')->assertDontSee('Submit for approval');
    }

    public function test_complete_save_requires_verification_consent_and_every_taxonomy(): void
    {
        $data = $this->completeData();
        foreach (['unverified', 'no_consent', 'expertise_areas', 'industry_domains', 'support_types', 'biography'] as $missing) {
            $user = $this->mentor();
            if ($missing !== 'unverified') {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $candidate = $data + ['public_display_consent' => '1'];
            if ($missing === 'no_consent') {
                unset($candidate['public_display_consent']);
            } elseif (array_key_exists($missing, $candidate)) {
                $candidate[$missing] = $missing === 'biography' ? '' : [];
            }
            $profile = app(SaveMentorProfile::class)->execute($user, $candidate, 1);
            $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status, $missing);
            $this->assertSame(0, $profile->review_cycle);
        }
    }

    public function test_taxonomy_sync_deduplicates_and_versions_only_changed_membership(): void
    {
        $user = $this->mentor();
        $data = $this->completeData();
        $data['expertise_areas'][] = $data['expertise_areas'][0];
        $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
        $this->assertDatabaseCount('mentor_profile_expertise_area', 1);
        $this->assertDatabaseCount('mentor_profile_industry_domain', 1);
        $this->assertDatabaseCount('mentor_profile_support_type', 1);
        $this->assertSame([], app(MentorProfileCompleteness::class)->missingFields($profile));
        $version = $profile->content_version;
        $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
        $this->assertSame($version, $profile->content_version);
        $profile = app(SaveMentorProfile::class)->execute($user, ['support_types' => []], 1);
        $this->assertSame($version + 1, $profile->content_version);
        $this->assertNull($profile->completed_at);
        $this->assertDatabaseCount('mentor_profile_support_type', 0);
    }

    public function test_inactive_or_forged_taxonomy_ids_cannot_attach_and_save_is_atomic(): void
    {
        $user = $this->mentor();
        $data = $this->completeData();
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            DB::table($table)->where('id', $data[$table][0])->update(['active' => false]);
            foreach ([$data[$table], [999999], ['forged']] as $ids) {
                try {
                    app(SaveMentorProfile::class)->execute($user, [$table => $ids, 'full_name' => 'Must roll back'], 1);
                    $this->fail('Expected inactive or forged category rejection');
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey($table.'.0', $e->errors());
                }
                $this->assertNull($user->mentorProfile()->firstOrFail()->full_name);
            }
        }
        $this->assertDatabaseCount('mentor_profile_expertise_area', 0);
    }

    public function test_taxonomy_page_renders_active_sorted_choices_and_preserves_unavailable_selections(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'))->assertSee('Categories are being prepared. You can save your progress now.');
        $data = $this->completeData();
        app(SaveMentorProfile::class)->execute($user, $data, 1);
        DB::table('expertise_areas')->where('id', $data['expertise_areas'][0])->update(['active' => false]);
        DB::table('expertise_areas')->insert([
            ['name' => 'Zebra active', 'active' => true], ['name' => 'Alpha active', 'active' => true],
            ['name' => 'Secret unused inactive', 'active' => false],
        ]);
        $this->get(route('account.mentor'))->assertOk()->assertSeeInOrder(['Alpha active', 'Zebra active'])
            ->assertSee('Sample expertise_areas')->assertSee('Unavailable')->assertDontSee('Secret unused inactive')
            ->assertSee('name="industry_domains[]"', false)->assertSee('<details', false);
        $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
        $this->assertContains('expertise_areas', app(MentorProfileCompleteness::class)->missingFields($profile));
        $this->assertDatabaseCount('mentor_profile_expertise_area', 1);
    }

    public function test_rejected_hidden_and_other_joining_paths_do_not_enter_pending(): void
    {
        $data = $this->completeData() + ['public_display_consent' => true];
        foreach ([['approval_status' => 'rejected'], ['hidden_at' => now()], ['joining_path' => 'invitation'], ['joining_path' => 'admin_created']] as $state) {
            $user = $this->mentor();
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->mentorProfile->forceFill($state)->save();
            $this->actingAs($user);
            $profile = app(SaveMentorProfile::class)->execute($user, $data, 1);
            $this->assertNotSame(MentorApprovalStatus::Pending, $profile->approval_status);
            $this->assertSame(0, $profile->review_cycle);
        }
    }

    public function test_catalog_lifecycle_keeps_saved_mentor_identity_but_requires_active_choices_for_new_membership(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $owner = $this->mentor();
        $newOwner = $this->mentor();
        $data = $this->completeData();
        $profile = app(SaveMentorProfile::class)->execute($owner, $data, 1);
        $catalogs = app(ManageMentorTaxonomy::class);
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            $id = $data[$table][0];
            $this->actingAs($admin)->withSession(['credential_version' => 1]);
            $catalogs->save($admin, $table, $id, 'Renamed '.$table, 1);
            $catalogs->setActive($admin, $table, $id, false, 1);
            $this->assertSame([$id], $profile->$relation()->pluck($table.'.id')->all());
            $this->assertSame('Renamed '.$table, $profile->$relation()->sole()->name);
            $this->assertContains($table, app(MentorProfileCompleteness::class)->missingFields($profile));
            $this->actingAs($owner)->withSession(['credential_version' => 1])->get(route('account.mentor'))
                ->assertOk()->assertSee('Renamed '.$table)->assertSee('Unavailable');
            // An existing inactive choice can be retained during a draft save.
            app(SaveMentorProfile::class)->execute($owner, [$table => [$id]], 1);
            try {
                app(SaveMentorProfile::class)->execute($newOwner, [$table => [$id]], 1);
                $this->fail('A new mentor must not attach an inactive category');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($table.'.0', $exception->errors());
            }
            $this->assertCount(0, $newOwner->mentorProfile()->firstOrFail()->$relation()->get());
            $this->actingAs($admin);
            $catalogs->setActive($admin, $table, $id, true, 1);
            $this->assertSame([], app(MentorProfileCompleteness::class)->missingFields($profile));
            app(SaveMentorProfile::class)->execute($newOwner, [$table => [$id]], 1);
            $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Renamed '.$table, 'active' => true]);
            $this->assertSame([$id], $newOwner->mentorProfile()->firstOrFail()->$relation()->pluck($table.'.id')->all());
        }
    }

    public function test_administrator_can_manage_expertise_support_and_existing_domain_catalog(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (['expertise_areas', 'support_types', 'industry_domains'] as $table) {
            $page = Livewire::test(MentorTaxonomies::class)
                ->set('catalog', $table)->set('name', 'New category')->call('saveCategory')->assertHasNoErrors();
            $id = DB::table($table)->where('name', 'New category')->value('id');
            $this->assertNotNull($id);
            $page->call('editCategory', $table, $id)->assertSet('categoryId', $id)->set('name', 'Renamed category')->call('saveCategory')->assertHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id, 'name' => 'Renamed category', 'active' => true]);
            $page->call('setActive', $table, $id, false)->assertHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id, 'active' => false]);
            $page->call('setActive', $table, $id, true)->assertHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id, 'active' => true]);
        }
    }

    public function test_switching_catalog_discards_the_previous_category_edit_target(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $id = DB::table('expertise_areas')->insertGetId(['name' => 'Original expertise', 'active' => true]);

        Livewire::test(MentorTaxonomies::class)
            ->call('editCategory', 'expertise_areas', $id)->assertSet('categoryId', $id)
            ->set('catalog', 'support_types')->assertSet('categoryId', null)
            ->set('name', 'New support')->call('saveCategory')->assertHasNoErrors();

        $this->assertDatabaseHas('expertise_areas', ['id' => $id, 'name' => 'Original expertise']);
        $this->assertDatabaseHas('support_types', ['name' => 'New support']);
    }

    public function test_taxonomy_mutations_recheck_current_administrator_and_credentials_in_service(): void
    {
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['role' => 'mentor'], ['credential_version' => 2]] as $change) {
            $admin = User::factory()->create(['role' => 'administrator']);
            $this->actingAs($admin)->withSession(['credential_version' => 1]);
            User::whereKey($admin->id)->update($change);
            try {
                app(ManageMentorTaxonomy::class)->save($admin, 'expertise_areas', null, 'Forbidden', 1);
                $this->fail('Expected fresh admin denial');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('expertise_areas', 0);
    }

    public function test_draft_page_has_grouped_private_save_action(): void
    {
        $user = $this->mentor();
        $response = $this->actingAs($user)->withSession(['credential_version' => 1])
            ->get(route('account.mentor'));

        $response->assertOk()->assertSee('Save profile')
            ->assertSee('Professional details')->assertSee('Expertise and support')
            ->assertSee('Private contact details')->assertSee('Public-display consent')
            ->assertSee('Your profile is incomplete')->assertSee('Confirm your email')
            ->assertDontSee('Submit for approval');
        $this->assertSame(1, substr_count($response->getContent(), '>Save profile</button>'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_registration_creates_one_normalized_private_mentor_draft(): void
    {
        $this->post('/register', [
            'role' => 'mentor', 'email' => ' Mentor@Example.test ',
            'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123',
            'privacy' => '1',
        ])->assertRedirect(route('account.mentor'));
        $user = User::firstOrFail();
        $profile = $user->mentorProfile;
        $this->assertNotNull($profile);
        $this->assertSame('mentor@example.test', $profile->contact_email);
        $this->assertSame('self_registration', $profile->joining_path);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame(MentorAvailability::Available, $profile->availability);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->completed_at);

        auth()->logout();
        $this->post('/register', ['role' => 'student', 'email' => 'MENTOR@example.test',
            'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123',
            'privacy' => '1'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertSame('mentor', $user->fresh()->role->value);
    }

    public function test_registration_rolls_back_if_mentor_draft_creation_fails(): void
    {
        Event::listen('eloquent.creating: '.MentorProfile::class, fn () => throw new \RuntimeException('Profile creation failed'));
        try {
            $this->mentor();
            $this->fail('Expected profile creation failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Profile creation failed', $e->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_partial_draft_save_preserves_unicode_and_lists_all_missing_fields(): void
    {
        $user = $this->mentor(['email' => 'login@example.test']);
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), ['full_name' => '  Željka 李  ',
                'organization' => '科学', 'biography' => 'Mentoring — iskustvo',
                'contact_email' => 'private@example.test'])->assertRedirect(route('account.mentor'));
        $profile = $user->mentorProfile()->firstOrFail();
        $this->assertSame('Željka 李', $profile->full_name);
        $this->assertSame('Željka 李', $user->fresh()->name);
        $this->assertSame('login@example.test', $user->fresh()->email);
        $this->assertSame('科学', $profile->organization);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->completed_at);
        $this->assertSame(2, $profile->content_version);
        $this->get(route('account.mentor'))->assertOk()->assertSee('Your progress is saved')
            ->assertSee('href="#job_title"', false)->assertSee('href="#expertise_areas"', false)
            ->assertSee('href="#industry_domains"', false)->assertSee('href="#support_types"', false)
            ->assertDontSee('href="#contact_phone"', false);
    }

    public function test_empty_draft_save_reports_missing_fields_without_losing_defaults(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), [])->assertRedirect(route('account.mentor'));
        $this->get(route('account.mentor'))->assertOk()
            ->assertSee('href="#full_name"', false)->assertSee('href="#organization"', false)
            ->assertSee('href="#job_title"', false)->assertSee('href="#biography"', false)
            ->assertSee('href="#expertise_areas"', false)->assertSee('href="#industry_domains"', false)
            ->assertSee('href="#support_types"', false);
        $this->assertSame(MentorAvailability::Available, $user->mentorProfile->availability);
    }

    public function test_draft_supplied_values_are_validated_and_optional_phone_can_clear(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1])
            ->put(route('account.mentor.save'), ['contact_email' => '', 'biography' => str_repeat('界', 3001),
                'contact_phone' => str_repeat('1', 51), 'full_name' => str_repeat('界', 256)])
            ->assertSessionHasErrors(['contact_email', 'biography', 'contact_phone', 'full_name']);
        $this->assertNull($user->mentorProfile->full_name);
        $this->put(route('account.mentor.save'), ['contact_phone' => '+381 11 123456'])
            ->assertRedirect();
        $this->put(route('account.mentor.save'), ['contact_phone' => ' '])->assertRedirect();
        $this->assertNull($user->mentorProfile()->firstOrFail()->contact_phone);
        $this->assertNotNull($user->mentorProfile()->firstOrFail()->contact_email);
    }

    public function test_availability_accepts_only_three_choices_without_review_or_consent_changes(): void
    {
        $user = $this->mentor();
        $this->actingAs($user)->withSession(['credential_version' => 1]);
        foreach (MentorAvailability::cases() as $availability) {
            $this->put(route('account.mentor.save'), ['availability' => $availability->value])->assertRedirect();
            $profile = $user->mentorProfile()->firstOrFail();
            $this->assertSame($availability, $profile->availability);
            $this->assertSame($availability !== MentorAvailability::NotAcceptingRequests, $profile->availability->acceptsRequests());
            $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
            $this->assertNull($profile->public_consent_at);
        }
        $this->put(route('account.mentor.save'), ['availability' => 'published'])->assertSessionHasErrors('availability');
    }

    public function test_ownership_denies_guests_and_other_roles(): void
    {
        $this->get(route('account.mentor'))->assertRedirect('/login');
        foreach (['student', 'startup', 'administrator'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->withSession(['credential_version' => 1])->get(route('account.mentor'))->assertForbidden();
            $this->put(route('account.mentor.save'), ['full_name' => 'Forged'])->assertForbidden();
        }
    }

    public function test_ownership_ignores_another_mentor_id_and_protected_lifecycle_fields(): void
    {
        $owner = $this->mentor();
        $other = $this->mentor();
        $other->mentorProfile->full_name = 'Private other mentor';
        $other->mentorProfile->save();
        $forged = ['id' => $other->mentorProfile->id, 'user_id' => $other->id,
            'full_name' => 'Own name', 'approval_status' => 'approved', 'joining_path' => 'invitation',
            'content_version' => 999, 'completed_at' => now()->toDateTimeString(),
            'public_consent_at' => now()->toDateTimeString(), 'hidden_at' => now()->toDateTimeString()];
        $this->actingAs($owner)->withSession(['credential_version' => 1])
            ->get(route('account.mentor', ['user_id' => $other->id]))->assertOk()->assertDontSee('Private other mentor');
        $this->put(route('account.mentor.save'), $forged)->assertSessionHasErrors('profile');
        $this->assertSame(1, $owner->mentorProfile()->firstOrFail()->content_version);
        $this->assertNull($owner->mentorProfile()->firstOrFail()->full_name);
        $forged['content_version'] = 1;
        $this->put(route('account.mentor.save'), $forged)->assertRedirect()->assertSessionHasNoErrors();
        $profile = $owner->mentorProfile()->firstOrFail();
        $this->assertSame($owner->id, $profile->user_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertSame('self_registration', $profile->joining_path);
        $this->assertSame(2, $profile->content_version);
        $this->assertNull($profile->public_consent_at);
        $this->assertNull($profile->hidden_at);
        $this->assertSame('Private other mentor', $other->mentorProfile()->firstOrFail()->full_name);
        $profile->fill($forged);
        $this->assertSame($owner->id, $profile->user_id);
        $this->assertSame(MentorApprovalStatus::Draft, $profile->approval_status);
        $this->assertNull($profile->public_consent_at);
    }

    public function test_ownership_service_reloads_role_activity_and_current_credentials(): void
    {
        foreach ([['status' => 'inactive'], ['status' => 'suspended'], ['role' => 'student'], ['credential_version' => 2]] as $change) {
            $user = $this->mentor();
            User::whereKey($user->id)->update($change);
            try {
                app(SaveMentorProfile::class)->execute($user, ['full_name' => 'Forbidden'], 1);
                $this->fail('Expected a fresh authorization denial');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertNull($user->mentorProfile()->firstOrFail()->full_name);
        }
    }

    public function test_draft_service_validates_even_without_a_form_request(): void
    {
        $user = $this->mentor();
        try {
            app(SaveMentorProfile::class)->execute($user, ['contact_email' => 'invalid'], 1);
            $this->fail('Expected invalid supplied value');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('contact_email', $e->errors());
        }
        $this->assertSame($user->email, $user->mentorProfile->contact_email);
    }
}
