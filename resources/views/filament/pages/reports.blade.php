<x-filament-panels::page>
    <div class="mentor-admin-content activity-workspace">
        <nav aria-label="Report groups" class="flex flex-wrap gap-2">
            @foreach(\App\Services\Reporting\OperationalReport::TABS as $id => $label)
                <x-filament::button wire:click="selectTab('{{ $id }}')" :color="$tab === $id ? 'primary' : 'gray'" :aria-current="$tab === $id ? 'page' : null">{{ $label }}</x-filament::button>
            @endforeach
        </nav>
        <form wire:submit="applyFilters" class="mentor-workspace-filters" aria-busy="false" wire:loading.attr="aria-busy" wire:target="applyFilters">
            <x-date-picker id="reports-from" label="From date" wire-model="from" :value="is_string($from) ? $from : ''" :error="$errors->first('from')" />
            <x-date-picker id="reports-to" label="To date" wire-model="to" :value="is_string($to) ? $to : ''" :error="$errors->first('to')" />
            <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
        </form>
        <section aria-labelledby="report-heading">
            <h2 id="report-heading">{{ \App\Services\Reporting\OperationalReport::TABS[$tab] }}</h2>
            <p>{{ $summary['date_basis'] }}</p>
            <p>Applied range: {{ $appliedFrom ?? 'All time' }} to {{ $appliedTo ?? 'All time' }}. Generated at {{ $summary['generated_at'] }}.</p>
            @if($tab === 'users')<p>Enabled means currently active. Missing profiles are incomplete; administrator completeness is N/A.</p>@endif
            @if($tab === 'requests')<p>Response hours include only accepted/declined requests with a response timestamp. One request may contribute to multiple current expertise groups; those groups need not sum to the overall total.</p>@endif
            @if($tab === 'opportunities')<p>Publication counts include one retained snapshot per deleted opportunity. Upcoming deadlines are grouped by day and category; they exclude archived/deleted opportunities and do not use the publication-date filter.</p>@endif
            <x-filament::button wire:click="exportCsv" wire:loading.attr="disabled" :disabled="$errors->isNotEmpty()">Export {{ \App\Services\Reporting\OperationalReport::TABS[$tab] }} CSV</x-filament::button>
            <div class="overflow-x-auto" role="region" aria-label="Scrollable report summary" tabindex="0">
                <table class="w-full text-left" style="min-width: 48rem; overflow-wrap: normal;">
                    <caption class="sr-only">{{ \App\Services\Reporting\OperationalReport::TABS[$tab] }} summary for the applied range</caption>
                    <thead><tr>@foreach(['Section', 'Metric', 'Group', 'Value', 'Unit'] as $heading)<th scope="col" class="p-2">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($summary['rows'] as $row)<tr>@foreach($row as $value)<td class="p-2">{{ $value }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
