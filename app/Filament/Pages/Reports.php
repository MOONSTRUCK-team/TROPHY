<?php

namespace App\Filament\Pages;

use App\Services\Reporting\OperationalReport;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class Reports extends Page
{
    protected static ?string $title = 'Reports';

    protected static ?int $navigationSort = 95;

    protected string $view = 'filament.pages.reports';

    public mixed $from = '';

    public mixed $to = '';

    #[Locked]
    public ?string $appliedFrom = null;

    #[Locked]
    public ?string $appliedTo = null;

    #[Locked]
    public string $tab = 'users';

    #[Locked]
    public array $summary = [];

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function mount(): void
    {
        $this->selectTab('users');
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['from' => ['nullable', 'string'], 'to' => ['nullable', 'string']]);
        $summary = app(OperationalReport::class)->summarize(auth()->user(), (int) session('credential_version'), $this->tab, $this->from === '' ? null : $this->from, $this->to === '' ? null : $this->to);
        $this->summary = $summary;
        $this->appliedFrom = $summary['from'];
        $this->appliedTo = $summary['to'];
        $this->resetValidation();
    }

    public function selectTab(string $tab): void
    {
        abort_unless(static::canAccess(), 403);
        $summary = app(OperationalReport::class)->summarize(auth()->user(), (int) session('credential_version'), $tab, $this->appliedFrom, $this->appliedTo);
        $this->tab = $tab;
        $this->summary = $summary;
    }

    public function exportCsv()
    {
        abort_unless(static::canAccess(), 403);
        app(OperationalReport::class)->assertAuthorized(auth()->user(), (int) session('credential_version'));
        abort_if($this->getErrorBag()->isNotEmpty(), 422);
        $summary = $this->summary;

        return response()->streamDownload(function () use ($summary) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['report', 'from', 'to', 'date_basis', 'section', 'metric', 'group', 'value', 'unit', 'generated_at'], ',', '"', '', "\r\n");
            foreach ($summary['rows'] as $row) {
                $cells = [$summary['tab'], $summary['from'] ?? '', $summary['to'] ?? '', $summary['date_basis'], $row['section'], $row['metric'], $row['group'], $row['value'], $row['unit'], $summary['generated_at']];
                fputcsv($stream, array_map($this->csvCell(...), $cells), ',', '"', '', "\r\n");
            }
            fclose($stream);
        }, $this->tab.'-summary.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvCell(mixed $value): mixed
    {
        // Initial spreadsheet-open protection; spreadsheet re-saving may remove it.
        return is_string($value) && preg_match('/^[\p{Z}\p{C}]*[=+\-@＝＋－＠\t\r\n]/u', $value) ? "'".$value : $value;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return [];
    }
}
