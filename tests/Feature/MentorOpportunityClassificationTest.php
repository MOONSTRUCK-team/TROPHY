<?php

namespace Tests\Feature;

use App\Enums\OpportunityStatus;
use App\Filament\Pages\Opportunities;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
use App\Support\OpportunityVocabulary;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class MentorOpportunityClassificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 11, 26));
        Queue::fake();
    }

    private function mentor(): User
    {
        $mentor = User::factory()->create(['role' => 'mentor']);
        $this->actingAs($mentor)->withSession(['credential_version' => 1]);

        return $mentor;
    }

    private function data(array $changes = []): array
    {
        return array_replace(['title' => 'Mentor innovation resource', 'description' => 'Complete resource description',
            'source' => 'University', 'external_link' => 'https://example.test/resource', 'type' => 'resource',
            'thematic_area' => 'Artificial Intelligence', 'type_tags' => ['Digital Platform', 'Mentorship Programme'],
            'eligible_regions' => ['Portugal', 'Serbia'], 'availability_status' => 'unverified',
            'organisation' => 'Innovation Centre', 'summary' => 'Concise resource summary', 'status_notes' => 'Check provider dates.',
            'starts_at' => '', 'occurs_at' => ''], $changes);
    }

    public function test_form_uses_shared_options_and_review_preserves_metadata_for_public_filters(): void
    {
        $mentor = $this->mentor();
        $page = $this->get(route('account.opportunities'))->assertOk()->assertSee('Opportunity / resource type')
            ->assertSee('Thematic area')->assertSee('Support / resource type')->assertSee('Eligible country / region')
            ->assertSee('Availability')->assertSee('name="type_tags[]"', false)->assertDontSee('name="type_tags[][]"', false);
        foreach (array_merge(array_values(OpportunityVocabulary::ENTRY_TYPES), OpportunityVocabulary::THEMES, OpportunityVocabulary::TAGS, OpportunityVocabulary::REGIONS) as $label) {
            $page->assertSee($label);
        }
        $this->post(route('account.opportunities.store'), $this->data() + ['category' => 'event', 'resource_type' => 'funding', 'status' => 'published', 'created_by' => 999])
            ->assertRedirect(route('account.opportunities'));
        $record = Opportunity::sole();
        $this->assertSame($mentor->id, $record->created_by);
        $this->assertSame(OpportunityStatus::Pending, $record->status);
        $this->assertSame('program', $record->category);
        $this->assertSame('resource', $record->resource_type);
        $this->assertNull($record->occurs_at);
        $this->assertSame(['Digital Platform', 'Mentorship Programme'], $record->type_tags);
        $this->assertSame(['Portugal', 'Serbia'], $record->eligible_regions);
        $this->get(route('opportunities.show', $record))->assertNotFound();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->assertSet('form.type', 'resource')
            ->assertSet('form.eligible_regions', ['Portugal', 'Serbia'])->call('approveProposal')->assertHasNoErrors();
        $query = http_build_query(['type' => 'resource', 'themes' => ['Artificial Intelligence'], 'tags' => ['Digital Platform'], 'regions' => ['Serbia'], 'availability' => 'unverified']);
        $this->get('/opportunities?'.$query)->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->pluck('id')->all() === [$record->id]);
        $this->get(route('opportunities.show', $record))->assertOk()->assertSee('Innovation Centre')->assertSee('Artificial Intelligence')
            ->assertSee('Digital Platform')->assertSee('Portugal')->assertSee('Check provider dates.');
    }

    public function test_invalid_classifications_and_missing_event_dates_are_rejected_with_input_preserved(): void
    {
        $this->mentor();
        foreach ([['type' => 'unknown'], ['type' => ['resource']], ['thematic_area' => 'unknown'], ['type_tags' => 'Digital Platform'],
            ['type_tags' => ['unknown']], ['eligible_regions' => ['unknown']], ['availability_status' => 'unknown'], ['type' => 'event'],
            ['type' => 'program'], ['starts_at' => '2026-12-01']] as $invalid) {
            $this->postJson(route('account.opportunities.store'), $this->data($invalid))->assertUnprocessable();
        }
        $this->assertSame(0, Opportunity::count());
        $this->post(route('account.opportunities.store'), $this->data(['title' => '']))->assertSessionHasErrors('title')
            ->assertSessionHasInput('type_tags', ['Digital Platform', 'Mentorship Programme'])
            ->assertSessionHasInput('eligible_regions', ['Portugal', 'Serbia']);
    }

    public function test_event_dates_and_metadata_are_kept_and_conflicting_category_cannot_override_type(): void
    {
        $mentor = $this->mentor();
        $this->post(route('account.opportunities.store'), $this->data(['type' => 'event', 'category' => 'funding', 'occurs_at' => '2026-12-01']))->assertRedirect();
        $record = Opportunity::sole();
        $this->assertSame('event', $record->category);
        $this->assertNull($record->resource_type);
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        app(OpportunityLifecycle::class)->review($admin, $record, 1, 1, true);
        $this->get('/opportunities?type=event')->assertOk()->assertSee('Artificial Intelligence')->assertSee('Digital Platform');
        $this->get(route('opportunities.show', $record))->assertOk()->assertSee('01.12.2026.')->assertSee('Portugal');
    }

    public function test_administrator_can_create_and_reclassify_using_one_type_selector(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(Opportunities::class)->call('newOpportunity')->set('form', $this->data())->call('save')->assertHasNoErrors();
        $record = Opportunity::sole();
        $this->assertSame('resource', $record->resource_type);
        $page->call('selectOpportunity', $record->id)->set('form.type', 'event')->call('save')->assertHasErrors('occurs_at');
        $page->set('form.occurs_at', '2026-12-01')->call('save')->assertHasNoErrors();
        $this->assertSame('event', $record->fresh()->category);
        $this->assertNull($record->fresh()->resource_type);
        $this->assertSame(['Portugal', 'Serbia'], $record->fresh()->eligible_regions);
    }
}
