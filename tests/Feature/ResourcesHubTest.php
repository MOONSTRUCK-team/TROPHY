<?php

namespace Tests\Feature;

use App\Filament\Pages\Opportunities;
use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\ImportResourcesHub;
use App\Services\Opportunities\OpportunityLifecycle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResourcesHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function import(): User
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        app(ImportResourcesHub::class)->import($admin);

        return $admin;
    }

    public function test_import_is_complete_audited_idempotent_and_preserves_date_semantics(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $service = app(ImportResourcesHub::class);
        $dry = $service->import($admin, true);
        $this->assertSame(85, $dry['created']);
        $this->assertSame(0, Opportunity::count());
        $this->assertSame(0, AdminActionLog::count());
        $result = $service->import($admin);
        $this->assertSame(['created' => 85, 'skipped' => 0, 'funding' => 29, 'resources' => 56, 'closed' => 2, 'dry_run' => false], $result);
        $this->assertSame(85, Opportunity::whereNull('occurs_at')->count());
        $this->assertSame(85, Opportunity::whereNull('last_verified_at')->count());
        $this->assertSame(85, AdminActionLog::where('action', 'opportunity_imported')->count());
        $funding = Opportunity::where('import_key', 'resources-hub:FO-001')->sole();
        $this->assertSame('2026-07-06', $funding->source_date->format('Y-m-d'));
        $funding->update(['title' => 'Administrator edited this title']);
        $again = $service->import($admin);
        $this->assertSame(0, $again['created']);
        $this->assertSame(85, $again['skipped']);
        $this->assertSame('Administrator edited this title', $funding->fresh()->title);
        $this->assertSame(85, Opportunity::count());
        $this->assertSame(0, app(OpportunityLifecycle::class)->expire());
        $this->assertSame('Route2Launch', Opportunity::where('import_key', 'resources-hub:RES-001')->value('title'));
        $this->assertSame('Build2Lead', Opportunity::where('import_key', 'resources-hub:RES-006')->value('title'));
        $this->assertSame('https://www.linkedin.com/company/102332594/', Opportunity::where('import_key', 'resources-hub:RES-013')->value('external_link'));
        $this->assertSame('closed', Opportunity::where('import_key', 'resources-hub:FO-028')->value('availability_status'));
    }

    public function test_filters_match_any_selection_within_groups_and_all_groups_together(): void
    {
        $this->import();
        $this->get('/opportunities')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->total() === 85)
            ->assertSee('Support / resource type')->assertSee('Eligible country / region')->assertSee('name="themes[]"', false)
            ->assertDontSee('name="themes[][]"', false);
        $this->get('/opportunities?type=funding')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->total() === 29);
        $this->get('/opportunities?type=resource')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->total() === 56);
        $query = http_build_query(['type' => 'resource', 'regions' => ['Portugal', 'Serbia'], 'tags' => ['Mentorship Programme', 'Digital Platform'], 'themes' => ['Entrepreneurship & Business Support'], 'sort' => 'az']);
        $expected = Opportunity::where('resource_type', 'resource')->where('thematic_area', 'Entrepreneurship & Business Support')
            ->where(fn ($q) => $q->whereJsonContains('eligible_regions', 'Portugal')->orWhereJsonContains('eligible_regions', 'Serbia'))
            ->where(fn ($q) => $q->whereJsonContains('type_tags', 'Mentorship Programme')->orWhereJsonContains('type_tags', 'Digital Platform'))
            ->orderByRaw('lower(title)')->orderBy('id')->pluck('id');
        $rows = $this->get('/opportunities?'.$query)->assertOk()->viewData('opportunities');
        $this->assertGreaterThan(0, $expected->count());
        $this->assertSame($expected->count(), $rows->total());
        $this->assertSame($expected->take(12)->all(), $rows->pluck('id')->all());
        $this->assertStringContainsString('regions%5B0%5D=Portugal', $rows->url(2));
        $this->get('/opportunities?q=EIC+Accelerator')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->pluck('title')->contains('EIC Accelerator'));
        $this->get('/opportunities?q=%25_this_does_not_exist_')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->isEmpty());
        $this->get('/opportunities?availability=closed')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->total() === 2);
        $this->get('/opportunities?from=2026-11-24')->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->isEmpty());
        foreach (['type=unknown', 'themes=Artificial+Intelligence', 'tags[]=unknown', 'regions[]=unknown', 'availability=unknown', 'q[]=x', 'sort[]=az'] as $invalid) {
            $this->getJson('/opportunities?'.$invalid)->assertUnprocessable();
        }
    }

    public function test_undated_details_notes_and_administration_work_without_inventing_deadlines(): void
    {
        $admin = $this->import();
        $record = Opportunity::where('import_key', 'resources-hub:FO-028')->sole();
        $this->get('/opportunities/'.$record->id)->assertOk()->assertSee('Closed')->assertSee('30 September 2026')
            ->assertSee('Source record date')->assertDontSee('Application deadline:');
        $record->update(['status_notes' => '<script>untrusted()</script>']);
        $this->get('/opportunities/'.$record->id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>untrusted()', false);
        $this->actingAs($admin)->withSession(['credential_version' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(Opportunities::class)->call('selectOpportunity', $record->id)->assertSet('form.occurs_at', '')
            ->set('form.summary', 'Updated English summary')->call('save')->assertHasNoErrors();
        $this->assertNull($record->fresh()->occurs_at);
        $this->assertSame('Updated English summary', $record->fresh()->summary);
        $this->assertSame(['Portugal'], $record->fresh()->eligible_regions);
    }
}
