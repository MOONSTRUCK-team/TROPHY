<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Profiles\ProfileCompleteness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class RequesterProfileTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
    }

    public function test_retired_startup_domain_remains_identifiable_but_cannot_complete_or_be_selected(): void
    {
        $owner = $this->requester('startup');
        $profile = $owner->startupProfile()->firstOrFail();
        $id = $profile->industry_domain_id;
        $before = $profile->getAttributes();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $catalogs = app(ManageMentorTaxonomy::class);
        $catalogs->save($admin, 'industry_domains', $id, 'Historical startup domain', 1);
        $catalogs->setActive($admin, 'industry_domains', $id, false, 1);
        $this->assertSame($before, $profile->fresh()->getAttributes());
        $this->assertContains('industry_domains', app(ProfileCompleteness::class)->missingFields($profile));
        $this->signIn($owner);
        $response = $this->get('/account/profile')->assertOk()->assertSee('Historical startup domain')
            ->assertSee('Unavailable')->assertSee('Your profile is incomplete.');
        $this->assertNotContains($id, $response->viewData('domains')->pluck('id')->all());
        $newOwner = $this->requester('startup');
        $this->signIn($newOwner);
        $this->put('/account/profile', ['contact_email' => $newOwner->email, 'industry_domains' => [$id]])
            ->assertSessionHasErrors('industry_domains.0');
        $this->assertNotSame($id, $newOwner->startupProfile()->firstOrFail()->industry_domain_id);
        $this->signIn($admin);
        $catalogs->setActive($admin, 'industry_domains', $id, true, 1);
        $this->assertTrue(app(ProfileCompleteness::class)->isComplete($profile->fresh()));
        $this->signIn($owner);
        $this->get('/account/profile')->assertOk()->assertSee('Historical startup domain')->assertSee('Your profile is complete.');
        $this->assertDatabaseHas('industry_domains', ['id' => $id, 'name' => 'Historical startup domain', 'active' => true]);
        $this->signIn($newOwner);
        $this->put('/account/profile', ['contact_email' => $newOwner->email, 'industry_domains' => [$id]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$id], $newOwner->startupProfile()->firstOrFail()->industryDomainIds());
    }
}
