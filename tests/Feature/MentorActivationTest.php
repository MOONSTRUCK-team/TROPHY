<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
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
}
