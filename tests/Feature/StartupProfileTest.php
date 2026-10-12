<?php

namespace Tests\Feature;

use App\Models\IndustryDomain;
use App\Models\User;
use App\Services\Profiles\ProfileCompleteness;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StartupProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_stages_and_required_fields_control_completion(): void
    {
        $this->withoutVite();
        $u = User::factory()->create(['role' => 'startup', 'email_verified_at' => now()]);
        $p = $u->startupProfile()->create(['contact_email' => $u->email]);
        $d = IndustryDomain::create(['name' => 'Technology']);
        $data = ['contact_email' => $u->email, 'full_name' => 'Željko 学生', 'location' => 'City', 'role_in_startup' => 'Founder', 'startup_name' => 'Company', 'description' => 'Our idea', 'industry_domain_id' => $d->id, 'development_stage' => 'idea', 'year_founded' => now()->year, 'team_size' => 1, 'support_needed' => 'Advice'];
        $this->actingAs($u)->withSession(['credential_version' => 1]);
        $this->put('/account/profile', ['contact_email' => $u->email])->assertRedirect();
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        foreach (['idea', 'prototype', 'early_market', 'growth'] as $stage) {
            $this->put('/account/profile', array_replace($data, ['development_stage' => $stage, 'role' => 'mentor']))->assertRedirect();
            $this->assertTrue(app(RequestEligibility::class)->allows($u));
        }
        foreach (array_keys($data) as $field) {
            $p->forceFill(array_replace($data, [$field => null, 'completed_at' => now()]));
            $this->assertFalse(app(ProfileCompleteness::class)->isComplete($p), $field);
        }
        foreach ([['year_founded' => 1899], ['year_founded' => now()->year + 1], ['team_size' => 0], ['website' => 'javascript:alert(1)'], ['development_stage' => 'unknown']] as $invalid) {
            $this->put('/account/profile', array_replace($data, $invalid))->assertSessionHasErrors(array_keys($invalid));
        }
        $d->update(['active' => false]);
        $this->assertFalse(app(RequestEligibility::class)->allows($u));
        $this->put('/account/profile', $data)->assertSessionHasErrors('industry_domain_id');
    }

    public function test_empty_domain_guidance_and_invalid_values_preserve_saved_data(): void
    {
        $this->withoutVite();
        $u = User::factory()->create(['role' => 'startup', 'email_verified_at' => now()]);
        $u->startupProfile()->create(['contact_email' => $u->email]);
        $this->actingAs($u)->withSession(['credential_version' => 1])->get('/account/profile')->assertSee('Industry categories are being prepared.');
        $this->put('/account/profile', ['contact_email' => $u->email, 'startup_name' => 'Saved'])->assertRedirect();
        $this->put('/account/profile', ['contact_email' => 'bad', 'startup_name' => 'Overwritten'])->assertSessionHasErrors('contact_email');
        $this->assertSame('Saved', $u->startupProfile()->first()->startup_name);
    }
}
