<?php

namespace Tests\Feature;

use App\Filament\Pages\Opportunities;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityDirectory;
use App\Services\Opportunities\OpportunityLifecycle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OpportunityDateRangeTest extends TestCase
{
    use RefreshDatabase;

    private function data(array $changes = []): array
    {
        return array_replace(['title' => 'Open program', 'category' => 'program', 'description' => 'Join us',
            'source' => 'Consortium', 'external_link' => 'https://example.test/program',
            'starts_at' => '2026-10-24', 'occurs_at' => '2026-10-27'], $changes);
    }

    public function test_admin_creates_edits_and_rejects_reversed_ranges(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(Opportunities::class)->call('newOpportunity')->set('form', $this->data())->call('save')->assertHasNoErrors();
        $record = Opportunity::sole();
        $this->assertSame('2026-10-23T22:00:00+00:00', $record->starts_at->toIso8601String());
        $this->assertSame('2026-10-26T23:00:00+00:00', $record->occurs_at->toIso8601String());
        $page->call('selectOpportunity', $record->id)->assertSet('form.starts_at', '2026-10-24')
            ->set('form.starts_at', '2026-10-28')->call('save')->assertHasErrors('starts_at');
        $this->assertSame(1, $record->fresh()->content_version);
        $page->set('form.starts_at', '2026-10-25')->call('save')->assertHasNoErrors();
        $this->assertSame('2026-10-25', $record->fresh()->starts_at->timezone('Europe/Belgrade')->format('Y-m-d'));
        $this->assertSame(2, $record->fresh()->content_version);
    }

    public function test_filters_match_overlapping_ranges_and_include_belgrade_day_boundaries(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 10, 25)->startOfDay());
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($admin);
        $service = app(OpportunityLifecycle::class);
        $overlap = $service->createPublished($admin, $this->data(), 1);
        $sameDay = $service->createPublished($admin, $this->data(['starts_at' => '2026-10-25', 'occurs_at' => '2026-10-25']), 1);
        $service->createPublished($admin, $this->data(['starts_at' => '2026-10-26', 'occurs_at' => '2026-10-28']), 1);
        $legacy = $service->createPublished($admin, $this->data(['starts_at' => null, 'occurs_at' => '2026-10-25']), 1);
        $directory = app(OpportunityDirectory::class);
        $results = $directory->browse(['from' => '2026-10-25', 'to' => '2026-10-25']);
        $this->assertEqualsCanonicalizing([$overlap->id, $sameDay->id, $legacy->id], $results->pluck('id')->all());
        $this->assertContains($overlap->id, $directory->browse(['to' => '2026-10-25'])->pluck('id')->all());
        $this->assertNotContains($sameDay->id, $directory->browse(['from' => '2026-10-26'])->pluck('id')->all());
        $this->get(route('opportunities.show', $overlap->id))->assertOk()->assertSee('24.10.2026.')->assertSee('27.10.2026.');
        $this->assertSame('24.10.2026.', $directory->publicDetail($overlap->id)['start_date']);
        $this->assertNull($directory->publicDetail($legacy->id)['start_date']);
    }
}
