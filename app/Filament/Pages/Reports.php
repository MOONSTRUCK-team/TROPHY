<?php

namespace App\Filament\Pages;

use App\Services\Reporting\OperationalReport;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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

    public const SECTION_NAMES = [
        'Accounts' => 'Overview', 'Accounts by role' => 'Users by role', 'Current profile completeness' => 'Profiles',
        'Registration cohorts with current state' => 'Registrations by month', 'Mentor accounts' => 'Overview',
        'Current joining path' => 'Joining method', 'Current approval state' => 'Approval status',
        'Invitations originally issued in period' => 'Invitations', 'Attempts for invitations originally issued in period' => 'Invitation emails',
        'Current outcomes' => 'Request status', 'Response time' => 'Response time', 'Stored support choice' => 'Support type',
        "Requests by mentor's current expertise" => 'Expertise (current)', 'Publication cohort' => 'Overview',
        'Publication category' => 'Category', 'Current publication state' => 'Publication status',
    ];

    public const LABELS = ['Currently enabled' => 'Active', 'Mean submission to response' => 'Average response time (hours)', 'Sample count' => 'Responses', 'Submitted (transport accepted)' => 'Submitted', 'No current expertise' => 'Unspecified'];

    public static function label(string $value): string
    {
        return self::LABELS[$value] ?? (str_contains($value, '_') ? Str::headline($value) : $value);
    }

    public static function visibleRows(array $summary): Collection
    {
        return collect($summary['rows'])->reject(fn ($row) => $row['section'] === 'Current profile completeness' && ($row['metric'] === 'N/A' || $row['group'] === 'Administrator'));
    }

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
            fputcsv($stream, ['Section', 'Metric', 'Group', 'Value'], ',', '"', '', "\r\n");
            foreach (self::visibleRows($summary) as $row) {
                $cells = [self::SECTION_NAMES[$row['section']] ?? $row['section'], self::label($row['metric']), self::label($row['group']), $row['value']];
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
