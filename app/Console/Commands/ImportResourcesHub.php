<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Opportunities\ImportResourcesHub as Importer;
use Illuminate\Console\Command;

class ImportResourcesHub extends Command
{
    protected $signature = 'trophy:import-resources-hub {--administrator= : Existing active administrator email} {--dry-run : Validate and report without creating records}';

    protected $description = 'Import the 85 partner funding opportunities and innovation resources without duplicating existing imports';

    public function handle(Importer $importer): int
    {
        $administrator = User::where('email', $this->option('administrator'))->first();
        if (! $administrator?->isAdministrator()) {
            $this->error('Supply an existing active administrator using --administrator.');

            return self::FAILURE;
        }
        $result = $importer->import($administrator, (bool) $this->option('dry-run'));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
