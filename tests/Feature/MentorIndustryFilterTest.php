<?php

namespace Tests\Feature;

use App\Models\IndustryDomain;
use App\Services\Mentors\MentorProfileCompleteness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorIndustryFilterTest extends TestCase
{
    use MentorshipFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->withoutVite();
    }

    private function industries(): array
    {
        return collect(['Education', 'Energy', 'Technology'])->map(fn ($name) => IndustryDomain::create([
            'name' => $name, 'active' => true,
        ])->id)->all();
    }

    public function test_three_industries_match_a_public_mentor_with_all_three_and_preserve_selections(): void
    {
        $industries = $this->industries();
        $matching = $this->requestMentor(['full_name' => 'Three industry mentor']);
        $matching->industryDomains()->sync($industries);
        $partial = $this->requestMentor(['full_name' => 'Two industry mentor']);
        $partial->industryDomains()->sync(array_slice($industries, 0, 2));

        $response = $this->get('/mentors?'.http_build_query(['industries' => $industries]))->assertOk();
        $this->assertSame([$matching->id], array_column($response->viewData('mentors')->items(), 'id'));
        $this->assertSame(1, $response->viewData('mentors')->total());
        $this->assertSame($industries, $response->viewData('applied')['industries']);
        $response->assertSee('3 selected')->assertSee('Three industry mentor')->assertDontSee('Two industry mentor');
    }

    public function test_three_industry_assignments_do_not_publish_an_unverified_or_unapproved_draft(): void
    {
        $industries = $this->industries();
        $profile = $this->requestMentor(['full_name' => 'Draft with three industries', 'approval_status' => 'draft']);
        $profile->industryDomains()->sync($industries);
        $user = $profile->user;
        $user->forceFill(['email_verified_at' => null])->save();
        $url = '/mentors?'.http_build_query(['industries' => $industries]);
        $assertCount = fn (int $count) => $this->get($url)->assertOk()
            ->assertViewHas('mentors', fn ($mentors) => $mentors->total() === $count);

        $assertCount(0);
        $user->forceFill(['email_verified_at' => now()])->save();
        $assertCount(0);
        $profile->forceFill(['approval_status' => 'approved'])->save();
        $assertCount(1);
        $profile->forceFill(['consent_withdrawn_at' => now(),
            'consent_text_version' => MentorProfileCompleteness::CONSENT_TEXT_VERSION])->save();
        $assertCount(0);
    }
}
