<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OpportunityDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-10-26 12:00:00', 'UTC'));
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

    public function test_public_details_escape_text_and_hide_private_states_and_metadata(): void
    {
        $future = $this->item('Future detail', '2026-10-28 12:00:00');
        $expired = $this->item('Expired detail', '2026-10-01 12:00:00');
        $this->get('/opportunities/'.$expired->id)->assertNotFound();
        $past = $this->item('Escaped detail', '2026-10-28 12:00:00');
        $past->forceFill(['description' => '<script>alert("stored")</script>', 'source' => '<b>Source</b>'])->save();
        $this->get('/opportunities/'.$past->id)->assertOk()->assertSee('Escaped detail')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(', false)
            ->assertSee('&lt;b&gt;Source&lt;/b&gt;', false)->assertSee('rel="noopener noreferrer"', false)
            ->assertSee('https://example.test/apply')->assertDontSee('PRIVATE_REASON');
        $this->get('/opportunities/'.$future->id)->assertOk()->assertSee('Complete public description');
        $this->get('/opportunities')->assertSee(route('opportunities.show', $future->id))->assertSee('Consortium');
        foreach (['draft', 'archived'] as $state) {
            $hidden = $this->item('Secret '.$state, '2026-10-28 12:00:00', $state);
            $this->get('/opportunities/'.$hidden->id)->assertNotFound()->assertDontSee('Secret '.$state)->assertDontSee('PRIVATE_REASON');
        }
        foreach (['0', '-1', 'abc', '1.2', '999999999999999999999', '9999999'] as $id) {
            $this->get('/opportunities/'.$id)->assertNotFound();
        }
        $detail = app(OpportunityDirectory::class)->publicDetail($past->id);
        $this->assertSame(['id', 'title', 'category', 'short_description', 'source', 'occurs_at', 'starts_at', 'start_date', 'date_label', 'date', 'url', 'description', 'external_link'], array_keys($detail));
        foreach (['javascript:alert(1)', 'data:text/html,evil', '//example.test', 'ftp://example.test'] as $unsafe) {
            $past->forceFill(['external_link' => $unsafe])->save();
            $this->get('/opportunities/'.$past->id)->assertOk()->assertDontSee('href="'.$unsafe.'"', false);
            $this->assertNull(app(OpportunityDirectory::class)->publicDetail($past->id)['external_link']);
        }
    }

    public function test_filters_use_inclusive_belgrade_days_and_never_reveal_expired_records(): void
    {
        $old = $this->item('Older', '2026-10-24 22:00:00', category: 'funding');
        $recent = $this->item('Recent', '2026-10-25 22:59:59.999999', category: 'funding');
        $start = $this->item('Start', '2026-10-25 23:00:00', category: 'funding');
        $tie = $this->item('Tie', '2026-10-25 23:00:00', category: 'funding');
        $end = $this->item('End', '2026-10-26 22:59:59.999999', category: 'funding');
        $this->item('Outside', '2026-10-26 23:00:00', category: 'funding');
        $this->item('Wrong category', '2026-10-26 12:00:00');
        $query = '/opportunities?category=funding&from=2026-10-26&to=2026-10-26&include_past=1';
        $this->get($query)->assertOk()->assertViewHas('opportunities', fn ($rows) => $rows->pluck('id')->all() === [$start->id, $tie->id, $end->id]);
        $rows = $this->get('/opportunities?category=funding&include_past=1')->assertOk()->viewData('opportunities');
        $this->assertNotContains($recent->id, $rows->pluck('id')->all());
        $this->assertNotContains($old->id, $rows->pluck('id')->all());
        $this->get('/opportunities?category=funding&from=2026-10-25&to=2026-10-25&include_past=1')->assertOk()
            ->assertViewHas('opportunities', fn ($rows) => $rows->isEmpty());
        $this->get('/opportunities?from=2026-10-25&to=2026-10-25')->assertOk()->assertSee('No opportunities match your search.');
        $this->get('/opportunities?include_past=1')->assertDontSee(route('opportunities.show', $old->id));
    }

    public function test_invalid_filters_fail_validation_and_pagination_keeps_only_applied_values(): void
    {
        foreach (['category[]=event', 'category=other', 'from[]=2026-10-26', 'from=2026-02-30', 'to=tomorrow',
            'from=2026-10-27&to=2026-10-26', 'include_past[]=1', 'include_past=yes', 'page[]=1', 'page=0', 'page=100001'] as $query) {
            $this->getJson('/opportunities?'.$query)->assertUnprocessable();
        }
        for ($i = 0; $i < 14; $i++) {
            $this->item('Paged '.$i, '2026-10-27 12:00:00', category: 'program');
        }
        $response = $this->get('/opportunities?category=program&include_past=1&from=2026-10-26&to=2026-10-28&junk=discard&page=2')->assertOk();
        $rows = $response->viewData('opportunities');
        $this->assertSame(14, $rows->total());
        $this->assertCount(2, $rows->items());
        $this->assertStringContainsString('category=program', $rows->url(1));
        $this->assertStringContainsString('include_past=1', $rows->url(1));
        $this->assertStringContainsString('from=2026-10-26', $rows->url(1));
        $this->assertStringContainsString('to=2026-10-28', $rows->url(1));
        $this->assertStringEndsWith('#opportunity-results', $rows->url(1));
        $this->assertStringNotContainsString('junk', $rows->url(1));
        $response->assertSee('Page 2 of 2')->assertSee('Clear filters')->assertSee('type="submit"', false)
            ->assertSee('method="get"', false)->assertDontSee('name="page"', false);
        $this->get('/opportunities')->assertViewHas('applied', fn ($applied) => $applied === ['category' => '', 'from' => '', 'to' => '', 'include_past' => false]);
    }

    public function test_production_home_uses_three_current_public_cards_while_samples_need_no_records(): void
    {
        $this->get('/')->assertOk()->assertSee('Sample content')->assertSee('These examples are fictional.')->assertSee('Ideas into Impact');
        $this->item('Homepage past', '2026-10-01 12:00:00');
        $this->item('Homepage draft', '2026-10-27 12:00:00', 'draft');
        $this->item('Homepage archived', '2026-10-27 12:00:00', 'archived');
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $this->item('Home current '.$i, '2026-10-27 12:00:00')->id;
        }
        $this->app['env'] = 'production';
        $response = $this->get('/')->assertOk()->assertSeeInOrder(['Home current 0', 'Home current 1', 'Home current 2'])
            ->assertDontSee('Home current 3')->assertDontSee('Homepage past')->assertDontSee('Homepage draft')->assertDontSee('Homepage archived')
            ->assertDontSee('Sample content')->assertDontSee('Ideas into Impact')->assertSee(route('opportunities.show', $ids[0]));
        $this->assertCount(3, $response->viewData('opportunities'));
    }

    public function test_date_bounds_include_dst_transition_days_and_current_ties_are_stable(): void
    {
        $this->travelTo(Carbon::parse('2026-10-25 12:00:00', 'Europe/Belgrade'));
        $first = $this->item('DST beginning', '2026-10-24 22:00:00');
        $second = $this->item('DST tie', '2026-10-24 22:00:00');
        $last = $this->item('DST ending', '2026-10-25 22:59:59.999999');
        $this->item('Before DST day', '2026-10-24 21:59:59.999999');
        $this->item('After DST day', '2026-10-25 23:00:00');
        $this->get('/opportunities?from=2026-10-25&to=2026-10-25&include_past=1')->assertOk()
            ->assertViewHas('opportunities', fn ($rows) => $rows->pluck('id')->all() === [$first->id, $second->id, $last->id]);
        $this->travelTo(Carbon::parse('2026-03-29 12:00:00', 'Europe/Belgrade'));
        $this->item('Spring beginning', '2026-03-28 23:00:00');
        $this->item('Spring ending', '2026-03-29 21:59:59.999999');
        $this->item('After spring day', '2026-03-29 22:00:00');
        $this->get('/opportunities?from=2026-03-29&to=2026-03-29&include_past=1')->assertOk()
            ->assertViewHas('opportunities', fn ($rows) => $rows->pluck('title')->all() === ['Spring beginning', 'Spring ending']);
    }

    public function test_public_dates_use_serbian_numeric_order_across_belgrade_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-02-07 12:00:00', 'Europe/Belgrade'));
        $item = $this->item('Numeric local date', '2026-02-06 23:05:00');
        $detail = app(OpportunityDirectory::class)->publicDetail($item->id);
        $this->assertSame('07.02.2026.', $detail['date']);
        $this->assertSame('2026-02-06T23:05:00.000000Z', $detail['occurs_at']);
        $response = $this->get('/opportunities?from=2026-02-07&to=2026-02-07&include_past=1')->assertOk()
            ->assertSee('Numeric local date')->assertSee('07.02.2026.');
        $this->assertSame('2026-02-07', $response->viewData('applied')['from']);
        $this->assertSame('2026-02-07', $response->viewData('applied')['to']);
        $response->assertSee('value="2026-02-07"', false);
        $this->get('/opportunities/'.$item->id)->assertOk()->assertSee('07.02.2026.');
    }
}
