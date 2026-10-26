<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpportunityDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-26 12:00:00', 'UTC'));
    }

    private function item(string $title, string $date, string $status = 'published', string $category = 'event'): Opportunity
    {
        $item = new Opportunity;
        $admin = User::factory()->create(['role' => 'administrator']);
        $item->forceFill(['title' => $title, 'category' => $category, 'description' => 'Complete public description',
            'source' => 'Consortium', 'occurs_at' => $date, 'external_link' => 'https://example.test/apply',
            'status' => $status, 'created_by' => $admin->id, 'archived_by' => $status === 'archived' ? $admin->id : null,
            'archive_reason' => $status === 'archived' ? 'PRIVATE_REASON' : null, 'published_at' => $status === 'draft' ? null : now(),
            'archived_at' => $status === 'archived' ? now() : null,
            'archived_from_status' => $status === 'archived' ? 'published' : null])->save();

        return $item;
    }

    public function test_guests_and_members_browse_only_current_public_arrays_without_mutation(): void
    {
        $future = $this->item('Visible future', '2026-10-27 10:00:00');
        $today = $this->item('Local midnight', '2026-10-25 23:00:00');
        $past = $this->item('Past hidden', '2026-10-25 22:59:59');
        $this->item('Private draft', '2026-10-27 10:00:00', 'draft');
        $this->item('Private archive', '2026-10-27 10:00:00', 'archived');
        $response = $this->get('/opportunities')->assertOk()->assertSeeInOrder(['Local midnight', 'Visible future'])
            ->assertDontSee('Past hidden')->assertDontSee('Private draft')->assertDontSee('Private archive');
        $rows = $response->viewData('opportunities');
        $this->assertSame([$today->id, $future->id], $rows->pluck('id')->all());
        $this->assertIsArray($rows->first());
        $this->assertSame(12, $rows->perPage());
        $this->actingAs(User::factory()->create())->get('/opportunities')->assertOk()
            ->assertViewHas('opportunities', fn ($items) => $items->items() === $rows->items());
        $this->assertSame('published', $past->fresh()->status->value);
        $this->assertNull($past->fresh()->archived_at);
    }
}
