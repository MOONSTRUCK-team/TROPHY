<x-filament-panels::page>
    @php
        $title = \App\Services\Reporting\OperationalReport::TABS[$tab];
        $formatDate = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value, 'Europe/Belgrade')->format('d.m.Y.') : 'All time';
        $rangeLabel = $appliedFrom || $appliedTo ? $formatDate($appliedFrom).' to '.$formatDate($appliedTo) : 'All time';
        $sections = \App\Filament\Pages\Reports::visibleRows($summary)->groupBy('section');
        $names = \App\Filament\Pages\Reports::SECTION_NAMES;
        $label = \App\Filament\Pages\Reports::label(...);
        $empty = ! collect($summary['rows'])->contains(fn ($row) => ($row['metric'] === 'Total' || ($row['section'] === 'Accounts' && $row['metric'] === 'Registered') || $row['section'] === 'Upcoming deadlines') && is_numeric($row['value']) && $row['value'] > 0);
    @endphp
    <div class="mentor-admin-content activity-workspace" aria-busy="false" wire:loading.attr="aria-busy" wire:target="selectTab,applyFilters,exportCsv">
        <nav aria-label="Report groups" class="flex flex-wrap gap-2">
            @foreach(\App\Services\Reporting\OperationalReport::TABS as $id => $name)
                <x-filament::button wire:click="selectTab('{{ $id }}')" :color="$tab === $id ? 'primary' : 'gray'" :aria-current="$tab === $id ? 'page' : null" wire:loading.attr="disabled">{{ $name }}</x-filament::button>
            @endforeach
        </nav>
        <form wire:submit="applyFilters" class="mentor-workspace-filters">
            <x-date-picker id="reports-from" label="From date" wire-model="from" :value="is_string($from) ? $from : ''" :error="$errors->first('from')" />
            <x-date-picker id="reports-to" label="To date" wire-model="to" :value="is_string($to) ? $to : ''" :error="$errors->first('to')" />
            <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
        </form>
        <p role="status" wire:loading wire:target="selectTab,applyFilters">Loading report…</p>
        <p role="status" wire:loading wire:target="exportCsv">Preparing CSV…</p>
        @if($errors->isNotEmpty())<p role="alert">Please correct the following fields.</p>@endif
        <section aria-labelledby="report-heading">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div><h2 id="report-heading">{{ $title }}</h2><p class="text-sm">Applied range: {{ $rangeLabel }}</p></div>
                <x-filament::button color="gray" wire:click="exportCsv" wire:loading.attr="disabled" :disabled="$errors->isNotEmpty()">Export {{ $title }} CSV</x-filament::button>
            </div>
            @if($empty)<p role="status">No records in this range.</p>@endif
            @foreach($sections as $section => $rows)
                @php
                    $metrics = $rows->pluck('metric')->unique();
                    $byGroup = $rows->groupBy('group');
                    $heading = $names[$section] ?? $section;
                @endphp
                <section class="mt-6" aria-label="{{ $heading }}">
                    <h3>{{ $heading }}</h3>
                    @if($section === 'Upcoming deadlines')
                        <table class="w-full table-fixed text-left"><colgroup><col style="width: 50%"><col style="width: 25%"><col style="width: 25%"></colgroup><thead><tr><th scope="col" class="p-2">Date</th><th scope="col" class="p-2">Category</th><th scope="col" class="p-2 text-right">Count</th></tr></thead>
                            <tbody>@foreach($rows as $row)<tr data-report-row data-section="{{ $heading }}" data-metric="{{ $label($row['metric']) }}" data-group="{{ $label($row['group']) }}" data-value="{{ $row['value'] }}" data-unit="{{ $row['unit'] }}"><td class="p-2">{{ $formatDate($row['metric']) }}</td><td class="p-2">{{ $row['group'] }}</td><td class="p-2 text-right">{{ $row['value'] }}</td></tr>@endforeach</tbody>
                        </table>
                    @elseif($byGroup->count() === 1 && (str_starts_with((string) $byGroup->keys()->first(), 'All ') || $section === 'Response time'))
                        <dl class="reports-summary">
                            @foreach($rows as $row)<dt>{{ $label($row['metric']) }}</dt><dd class="text-right" data-report-row data-section="{{ $heading }}" data-metric="{{ $label($row['metric']) }}" data-group="{{ $label($row['group']) }}" data-value="{{ $row['value'] }}" data-unit="{{ $row['unit'] }}">{{ $row['value'] }}</dd>@endforeach
                        </dl>
                    @elseif($byGroup->every(fn ($groupRows) => $groupRows->count() === 1))
                        <table class="w-full table-fixed text-left"><colgroup><col style="width: 75%"><col style="width: 25%"></colgroup><thead><tr><th scope="col" class="p-2">{{ $heading }}</th><th scope="col" class="p-2 text-right">Count</th></tr></thead>
                            <tbody>@foreach($rows as $row)<tr><th scope="row" class="p-2 font-normal">{{ str_starts_with($row['group'], 'All ') ? $label($row['metric']) : $label($row['group']) }}</th><td class="p-2 text-right" data-report-row data-section="{{ $heading }}" data-metric="{{ $label($row['metric']) }}" data-group="{{ $label($row['group']) }}" data-value="{{ $row['value'] }}" data-unit="{{ $row['unit'] }}">{{ $row['value'] }}</td></tr>@endforeach</tbody>
                        </table>
                    @else
                        <table class="w-full table-fixed text-left">
                            <colgroup><col style="width: {{ 100 - 25 * $metrics->count() }}%">@foreach($metrics as $metric)<col style="width: 25%">@endforeach</colgroup>
                            <thead><tr><th scope="col" class="p-2">{{ in_array($section, ['Accounts by role', 'Current profile completeness']) ? 'Role' : ($section === 'Registration cohorts with current state' ? 'Month' : $heading) }}</th>@foreach($metrics as $metric)<th scope="col" class="p-2 text-right">{{ $metrics->count() === 1 ? 'Count' : $label($metric) }}</th>@endforeach</tr></thead>
                            <tbody>@foreach($byGroup as $group => $groupRows)<tr><th scope="row" class="p-2 font-normal">{{ $label($group) }}</th>@foreach($metrics as $metric)
                                @php($row = $groupRows->firstWhere('metric', $metric))
                                <td class="p-2 text-right" @if($row) data-report-row data-section="{{ $heading }}" data-metric="{{ $label($metric) }}" data-group="{{ $label($group) }}" data-value="{{ $row['value'] }}" data-unit="{{ $row['unit'] }}" @endif>{{ $row['value'] ?? '—' }}</td>
                            @endforeach</tr>@endforeach</tbody>
                        </table>
                    @endif
                </section>
            @endforeach
        </section>
    </div>
</x-filament-panels::page>
