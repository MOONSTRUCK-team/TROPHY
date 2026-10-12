<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountAssistance;
use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminAccountAssistanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_identity_checking_admin_can_issue_optional_note_link(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create();
        $this->actingAs($admin);
        try {
            app(ManualPasswordRecovery::class)->issue($u, false);
            $this->fail('identity check required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('identity_checked', $e->errors());
        }$url = app(ManualPasswordRecovery::class)->issue($u, true);
        $this->assertStringContainsString('/reset-password/', $url);
        $this->assertDatabaseHas('admin_action_logs', ['actor_id' => $admin->id, 'note' => null]);
        $admin->status = 'inactive';
        $admin->save();
        try {
            app(ManualPasswordRecovery::class)->issue($u, true);
            $this->fail('inactive admin denied');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_nonadmin_panel_and_service_access_are_denied(): void
    {
        $this->withoutVite();
        $u = User::factory()->create();
        $this->actingAs($u)->withSession(['credential_version' => 1])->get('/admin/account-assistance')->assertForbidden();
        $this->assertFalse(AccountAssistance::canAccess());
        $this->expectException(HttpException::class);
        app(ManualPasswordRecovery::class)->issue($u, true);
    }

    public function test_active_administrator_can_open_assistance_page(): void
    {
        $this->withoutVite();
        $u = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($u)->withSession(['credential_version' => 1])->get('/admin/account-assistance')->assertOk()->assertSee('Create recovery link');
    }
}
