<?php

namespace Tests\Feature;

use App\Enums\OpportunityStatus;
use App\Filament\Pages\Opportunities;
use App\Filament\Pages\Users;
use App\Jobs\SendOpportunityOutcome;
use App\Mail\OpportunityOutcomeMail;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Administration\CreateAdministrator;
use App\Services\Opportunities\OpportunityDirectory;
use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MentorOpportunityWorkflowTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (DB::connection()->getDatabaseName() !== 'trophy_testing') {
            throw new \LogicException('Requires trophy_testing.');
        }
        $this->migrateTestingDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
            DB::table('admin_action_logs')->delete();
        }
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        $this->actingAs($user)->withSession(['credential_version' => 1]);

        return $user;
    }

    private function data(array $overrides = []): array
    {
        return array_replace(['title' => 'Mentor research call', 'category' => 'funding', 'description' => 'Research support',
            'source' => 'University', 'external_link' => 'https://example.test/call', 'starts_at' => '', 'occurs_at' => '2026-12-01'], $overrides);
    }

    public function test_mentor_proposal_is_private_until_an_admin_approves_and_notifies(): void
    {
        Queue::fake();
        $this->travelTo(now()->setDate(2026, 11, 23));
        $mentor = $this->user('mentor');
        $this->get(route('account.opportunities'))->assertOk()->assertSee('Submit for review');
        $this->post(route('account.opportunities.store'), $this->data() + ['status' => 'published', 'created_by' => 999])->assertRedirect(route('account.opportunities'));
        $record = Opportunity::firstOrFail();
        $this->assertSame($mentor->id, $record->created_by);
        $this->assertSame(OpportunityStatus::Pending, $record->status);
        $this->get(route('opportunities.show', $record))->assertNotFound();
        $admin = $this->user('administrator');
        $admin->forceFill(['institution' => 'Another institution'])->save();
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->set('reviewMessage', 'Welcome!')->call('approveProposal')->assertHasNoErrors();
        $this->assertSame(OpportunityStatus::Published, $record->fresh()->status);
        $this->get(route('opportunities.show', $record))->assertOk();
        Queue::assertPushed(SendOpportunityOutcome::class, fn ($job) => $job->opportunityId === $record->id && $job->queue === 'account-mail');
        Mail::fake();
        (new SendOpportunityOutcome($record->id, $record->fresh()->content_version))->handle();
        Mail::assertSent(OpportunityOutcomeMail::class, fn ($mail) => $mail->hasTo($mentor->email) && $mail->outcome === 'approved');
        $this->actingAs($mentor)->get(route('account.opportunities'))->assertOk()->assertSee('Approved')->assertSee('Welcome!');
    }

    public function test_rejection_requires_explanation_and_stale_decisions_are_rejected(): void
    {
        Queue::fake();
        $mentor = $this->user('mentor');
        $service = app(OpportunityLifecycle::class);
        $record = $service->propose($mentor, $this->data(), 1);
        $this->user('administrator');
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->call('rejectProposal')->assertHasErrors('review_message')
            ->set('reviewMessage', 'Please use an official source.')->call('rejectProposal')->assertHasNoErrors();
        $this->assertSame(OpportunityStatus::Rejected, $record->fresh()->status);
        $this->get(route('opportunities.show', $record))->assertNotFound();
        $this->actingAs($mentor)->get(route('account.opportunities'))->assertSee('Please use an official source.');
        $admin = $this->user('administrator');
        $this->expectException(ValidationException::class);
        $service->review($admin, $record, 1, 1, true);
    }

    public function test_role_credentials_and_owner_boundaries_are_enforced(): void
    {
        $mentor = $this->user('mentor');
        $record = app(OpportunityLifecycle::class)->propose($mentor, $this->data(), 1);
        $other = $this->user('mentor');
        $this->get(route('account.opportunities'))->assertDontSee($record->title);
        Livewire::test(Opportunities::class)->assertForbidden();
        $this->post(route('account.opportunities.store'), $this->data(['external_link' => 'javascript:alert(1)']))->assertSessionHasErrors('external_link');
        $this->withSession(['credential_version' => 999])->post(route('account.opportunities.store'), $this->data())->assertRedirect(route('login'));
        $this->assertSame(1, Opportunity::count());
        $this->user('student');
        $this->get(route('account.opportunities'))->assertForbidden();
        $this->post(route('account.opportunities.store'), $this->data())->assertForbidden();
    }

    public function test_expiry_hides_all_public_surfaces_and_archives_once_after_local_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 23:59:59', 'Europe/Belgrade'));
        $admin = $this->user('administrator');
        $service = app(OpportunityLifecycle::class);
        $record = $service->createPublished($admin, $this->data(), 1);
        $directory = app(OpportunityDirectory::class);
        $this->assertNotNull($directory->publicDetail($record->id));
        $this->assertSame(0, $service->expire());
        $this->travelTo(Carbon::parse('2026-12-02 00:00:00', 'Europe/Belgrade'));
        $this->assertNull($directory->publicDetail($record->id));
        $this->assertSame([], $directory->homepage());
        $this->assertSame(0, $directory->browse(['include_past' => true])->total());
        $this->artisan('trophy:archive-expired-opportunities')->expectsOutput('Archived 1 expired opportunities.')->assertSuccessful();
        $this->assertSame(OpportunityStatus::Archived, $record->fresh()->status);
        $this->assertNull($record->fresh()->archived_by);
        $this->assertSame('published', $record->fresh()->archived_from_status);
        $this->assertSame(0, $service->expire());
        $this->assertDatabaseHas('opportunities', ['id' => $record->id]);
    }

    public function test_expired_proposals_cannot_be_created_or_approved(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-01', 'Europe/Belgrade'));
        $mentor = $this->user('mentor');
        $this->post(route('account.opportunities.store'), $this->data(['occurs_at' => '2026-11-30']))->assertSessionHasErrors('occurs_at');
        $record = app(OpportunityLifecycle::class)->propose($mentor, $this->data(), 1);
        $this->travelTo(Carbon::parse('2026-12-02', 'Europe/Belgrade'));
        $this->user('administrator');
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->call('approveProposal')->assertHasErrors('occurs_at');
        Queue::assertNothingPushed();
    }

    public function test_administrator_can_create_other_admins_with_optional_institutions_and_review_authority(): void
    {
        $admin = $this->user('administrator');
        $data = ['name' => 'Institution admin', 'email' => 'NEW-ADMIN@example.test', 'institution' => '  University  ',
            'password' => 'safe-password-123', 'password_confirmation' => 'safe-password-123'];
        Livewire::test(Users::class)->set('administrator', $data)->call('createAdministrator')->assertHasNoErrors()->assertSet('administrator.password', '');
        $new = User::where('email', 'new-admin@example.test')->firstOrFail();
        $this->assertTrue($new->isAdministrator());
        $this->assertSame('University', $new->institution);
        $this->assertNull($new->privacy_accepted_at);
        $this->assertDatabaseHas('admin_action_logs', ['actor_id' => $admin->id, 'target_user_id' => $new->id, 'action' => 'administrator_created']);
        $this->actingAs($new)->get('/admin/mentor-reviews')->assertOk();
        $this->actingAs($admin);
        $another = app(CreateAdministrator::class)->execute($admin, array_replace($data, ['email' => 'other-admin@example.test', 'institution' => null]), 1);
        $this->assertNull($another->institution);
        Livewire::test(Users::class)->set('administrator', $data)->call('createAdministrator')->assertHasErrors('administrator.email');
        $this->user('mentor');
        Livewire::test(Users::class)->assertForbidden();
    }
}
