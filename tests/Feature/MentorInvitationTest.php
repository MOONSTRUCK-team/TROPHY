<?php

namespace Tests\Feature;

use App\Models\MentorInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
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
}
