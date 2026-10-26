<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class OperationalReportTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures {
        runDatabaseMigrations as private migrateTestingDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'trophy_testing'
            || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
            throw new \LogicException('Report tests require trophy_testing.');
        }
        $this->migrateTestingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function administrator(): User
    {
        $admin = User::factory()->create(['role' => 'administrator', 'created_at' => '2025-01-01']);
        $this->signIn($admin);

        return $admin;
    }

    private function value(array $summary, string $section, string $metric, string $group): mixed
    {
        return collect($summary['rows'])->first(fn ($row) => $row['section'] === $section && $row['metric'] === $metric && $row['group'] === $group)['value'];
    }

    public function test_administrator_opens_filters_and_exports_users(): void
    {
        $this->administrator();
        $student = $this->requester();
        $student->forceFill(['created_at' => '2026-10-25 12:00:00'])->save();
        foreach (['inactive', 'suspended', 'invited'] as $status) {
            User::factory()->create(['role' => 'student', 'status' => $status, 'created_at' => '2026-10-25 12:00:00']);
        }
        $this->get('/admin/reports')->assertOk()->assertSee('Reports');
        $page = Livewire::test(Reports::class)->set('from', '2026-10-25')->set('to', '2026-10-25')->call('applyFilters')->assertHasNoErrors();
        $summary = $page->get('summary');
        $this->assertSame(4, $this->value($summary, 'Accounts', 'Registered', 'All roles'));
        $this->assertSame(1, $this->value($summary, 'Accounts', 'Currently enabled', 'All roles'));
        $this->assertSame(1, $this->value($summary, 'Current profile completeness', 'Complete', 'Student'));
        $this->assertSame(3, $this->value($summary, 'Current profile completeness', 'Incomplete', 'Student'));
        $response = $page->instance()->exportCsv();
        $stream = fopen('php://temp', 'w+');
        ob_start();
        $response->sendContent();
        fwrite($stream, substr(ob_get_clean(), 3));
        rewind($stream);
        $header = fgetcsv($stream, escape: '');
        $this->assertSame(['report', 'from', 'to', 'date_basis', 'section', 'metric', 'group', 'value', 'unit', 'generated_at'], $header);
        foreach ($summary['rows'] as $row) {
            $this->assertSame(array_map('strval', [$summary['tab'], $summary['from'], $summary['to'], $summary['date_basis'], ...array_values($row), $summary['generated_at']]), fgetcsv($stream, escape: ''));
        }
        $this->assertFalse(fgetcsv($stream, escape: ''));
        fclose($stream);
    }
}
