<x-filament-panels::page>
    @php
        $formatDate = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value, 'Europe/Belgrade')->format('d.m.Y.') : 'All time';
        $rangeLabel = $formatDate($appliedFrom).' to '.$formatDate($appliedTo);
        $empty = ! collect($summary['rows'])->contains(fn ($row) => ($row['metric'] === 'Total' || ($row['section'] === 'Accounts' && $row['metric'] === 'Registered') || $row['section'] === 'Upcoming deadlines') && is_numeric($row['value']) && $row['value'] > 0);
    @endphp
    <div class="mentor-admin-content activity-workspace" aria-busy="false" wire:loading.attr="aria-busy" wire:target="selectTab,applyFilters,exportCsv">
        <nav aria-label="Report groups" class="flex flex-wrap gap-2">
            @foreach(\App\Services\Reporting\OperationalReport::TABS as $id => $label)
                <x-filament::button wire:click="selectTab('{{ $id }}')" :color="$tab === $id ? 'primary' : 'gray'" :aria-current="$tab === $id ? 'page' : null" wire:loading.attr="disabled" wire:target="selectTab,applyFilters,exportCsv">{{ $label }}</x-filament::button>
            @endforeach
        </nav>
        <form wire:submit="applyFilters" class="mentor-workspace-filters" aria-busy="false" wire:loading.attr="aria-busy" wire:target="applyFilters">
            <x-date-picker id="reports-from" label="From date" wire-model="from" :value="is_string($from) ? $from : ''" :error="$errors->first('from')" />
            <x-date-picker id="reports-to" label="To date" wire-model="to" :value="is_string($to) ? $to : ''" :error="$errors->first('to')" />
            <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
        </form>
        <p role="status" aria-live="polite" wire:loading wire:target="selectTab,applyFilters">Loading report…</p>
        <p role="status" aria-live="polite" wire:loading wire:target="exportCsv">Preparing CSV…</p>
        @if($errors->isNotEmpty())<p role="alert">Please correct the following fields.</p>@endif
        <section aria-labelledby="report-heading">
            <h2 id="report-heading">{{ \App\Services\Reporting\OperationalReport::TABS[$tab] }}</h2>
            <p>{{ $summary['date_basis'] }}</p>
            <p class="text-sm">Applied range: {{ $rangeLabel }} Generated at {{ \Illuminate\Support\Carbon::parse($summary['generated_at'])->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }} (Europe/Belgrade).</p>
            @if($tab === 'users')<p>Enabled means currently active. Missing profiles are incomplete; administrator completeness is N/A.</p>@endif
            @if($tab === 'requests')<p>Response hours include only accepted/declined requests with a response timestamp. One request may contribute to multiple current expertise groups; those groups need not sum to the overall total.</p>@endif
            @if($tab === 'opportunities')<p>Publication counts include one retained snapshot per deleted opportunity. Upcoming deadlines are grouped by day and category; they exclude archived/deleted opportunities and do not use the publication-date filter.</p>@endif
            <x-filament::button color="gray" wire:click="exportCsv" wire:loading.attr="disabled" :disabled="$errors->isNotEmpty()">Export {{ \App\Services\Reporting\OperationalReport::TABS[$tab] }} CSV</x-filament::button>
            @if($empty)<p role="status">No records in this range. Choose a different date range and press Search.</p>@endif
            <div class="overflow-x-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" role="region" aria-label="Scrollable {{ \App\Services\Reporting\OperationalReport::TABS[$tab] }} report summary" tabindex="0">
                <table class="w-full text-left" style="min-width: 48rem; overflow-wrap: normal;">
                    <caption class="sr-only">{{ \App\Services\Reporting\OperationalReport::TABS[$tab] }} summary for {{ $rangeLabel }}</caption>
                    <thead><tr>@foreach(['Section', 'Metric', 'Group', 'Value', 'Unit'] as $heading)<th scope="col" class="p-2 text-sm font-semibold">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($summary['rows'] as $row)
                        @if($row['section'] === 'Upcoming deadlines' && ($loop->first || $summary['rows'][$loop->index - 1]['section'] !== 'Upcoming deadlines'))
                            <tr><th scope="rowgroup" colspan="5" class="p-2 text-left font-semibold">Upcoming deadlines</th></tr>
                        @endif
                        <tr>@foreach($row as $key => $value)<td class="p-2" data-csv-value="{{ $value }}">{{ $row['section'] === 'Upcoming deadlines' && $key === 'metric' ? $formatDate($value) : $value }}</td>@endforeach</tr>
                    @endforeach</tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
