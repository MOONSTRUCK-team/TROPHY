<x-filament-panels::page>
    <div class="mentor-admin-content activity-workspace">
        <nav aria-label="Report groups"><x-filament::button wire:click="selectTab('users')" aria-current="page">Users</x-filament::button></nav>
        <form wire:submit="applyFilters" class="mentor-workspace-filters" aria-busy="false" wire:loading.attr="aria-busy" wire:target="applyFilters">
            <x-date-picker id="reports-from" label="From date" wire-model="from" :value="is_string($from) ? $from : ''" :error="$errors->first('from')" />
            <x-date-picker id="reports-to" label="To date" wire-model="to" :value="is_string($to) ? $to : ''" :error="$errors->first('to')" />
            <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
        </form>
        <section aria-labelledby="report-heading">
            <h2 id="report-heading">Users</h2>
            <p>{{ $summary['date_basis'] }}</p>
            <p>Applied range: {{ $appliedFrom ?? 'All time' }} to {{ $appliedTo ?? 'All time' }}. Generated at {{ $summary['generated_at'] }}.</p>
            <p>Enabled means currently active. Missing profiles are incomplete; administrator completeness is N/A.</p>
            <x-filament::button wire:click="exportCsv" wire:loading.attr="disabled" :disabled="$errors->isNotEmpty()">Export Users CSV</x-filament::button>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <caption class="sr-only">Users summary for the applied registration range</caption>
                    <thead><tr>@foreach(['Section', 'Metric', 'Group', 'Value', 'Unit'] as $heading)<th scope="col" class="p-2">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>@foreach($summary['rows'] as $row)<tr>@foreach($row as $value)<td class="p-2">{{ $value }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
