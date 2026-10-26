<?php

namespace Tests\Feature;

use App\Livewire\PublicNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FoundationHomepageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_home_shows_both_english_sample_sections(): void
    {
        $this->get('/')->assertOk()->assertSee('lang="en"', false)
            ->assertSee('Popular mentors')->assertSee('Popular opportunities')
            ->assertSee('Sample content')->assertSee('Mila Novak');
    }

    public function test_rankings_have_descending_metrics_and_stable_id_ties_without_private_fields(): void
    {
        config(['homepage.mentors' => [
            ['id' => 3, 'name' => 'Third Mentor', 'request_count' => 2],
            ['id' => 2, 'name' => 'Second Mentor', 'request_count' => 10, 'email' => 'private@example.test', 'phone' => 'SECRET_PHONE', 'message' => 'SECRET_MESSAGE'],
            ['id' => 1, 'name' => 'First Mentor', 'request_count' => 10],
        ], 'homepage.opportunities' => [
            ['id' => 3, 'title' => 'Third Opportunity', 'click_count' => 0],
            ['id' => 2, 'title' => 'Second Opportunity', 'click_count' => 9],
            ['id' => 1, 'title' => 'First Opportunity', 'click_count' => 9],
        ]]);

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['First Mentor', 'Second Mentor', 'Third Mentor'])
            ->assertSeeInOrder(['First Opportunity', 'Second Opportunity', 'Third Opportunity'])
            ->assertDontSee('private@example.test')->assertDontSee('SECRET_PHONE')->assertDontSee('SECRET_MESSAGE');
    }

    public function test_production_ignores_sample_config_even_if_enabled(): void
    {
        $this->app['env'] = 'production';
        config(['homepage.samples_enabled' => true]);
        $this->get('/')->assertOk()->assertDontSee('Mila Novak')->assertDontSee('Sample content')
            ->assertSee('Mentors are coming soon')->assertSee('Opportunities are coming soon');
    }

    public function test_empty_fixture_collections_have_honest_states(): void
    {
        config(['homepage.mentors' => [], 'homepage.opportunities' => []]);
        $this->get('/')->assertOk()->assertSee('Mentors are coming soon')->assertSee('Opportunities are coming soon');
    }

    public function test_navigation_destinations_are_reachable_and_honest(): void
    {
        $this->get(route('mentors.index'))->assertOk()->assertSee('Find a mentor');
        $this->get(route('opportunities.index'))->assertOk()->assertSee('Opportunities')->assertSee('Search')->assertSee('No opportunities available yet.');
        $this->get(route('login'))->assertOk()->assertSee('name="password"', false);
        $this->get(route('register'))->assertOk()->assertSee('Choose how');
        $this->get('/')->assertSee('Skip to content')->assertSee('aria-controls="mobile-navigation"', false);
    }

    public function test_mobile_navigation_toggles_and_closes(): void
    {
        Livewire::test(PublicNavigation::class)->assertSet('open', false)
            ->call('toggle')->assertSet('open', true)->assertSee('aria-expanded="true"', false)
            ->call('close')->assertSet('open', false);
    }
}
