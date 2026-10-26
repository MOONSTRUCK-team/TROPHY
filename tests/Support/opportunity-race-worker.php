<?php

use App\Models\Opportunity;
use App\Models\User;
use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// This process only touches committed fixtures named by its private run manifest.
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'pgsql'
    || getenv('DB_DATABASE') !== 'trophy_testing' || getenv('DB_URL')
    || ! in_array($argv[2] ?? '', ['1', '2'], true) || ! is_file($argv[1] ?? '')) {
    exit(4);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
    || DB::connection()->getDatabaseName() !== 'trophy_testing'
    || DB::selectOne('select current_database() as name')->name !== 'trophy_testing'
    || DB::transactionLevel() !== 0) {
    exit(4);
}
DB::statement("SET lock_timeout = '5s'");
DB::statement("SET statement_timeout = '10s'");
DB::statement("SET TIME ZONE 'UTC'");
$data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$index = (int) $argv[2] - 1;
$operation = $data['operations'][$index];
$actor = User::findOrFail($data['actors'][$index]);
Auth::login($actor);
// Keep the identity after a competing deletion; the service resolves current state under lock.
$opportunity = new Opportunity;
$opportunity->forceFill(['id' => $data['opportunity_id']]);
file_put_contents($argv[1].'.ready'.($index + 1), 'ready');
$deadline = microtime(true) + 10;
while (! is_file($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    $service = app(OpportunityLifecycle::class);
    $version = $data['expected_version'];
    match ($operation) {
        'publish' => $service->publish($actor, $opportunity, $version, 1),
        'archive' => $service->archive($actor, $opportunity, $version, 1, 'Concurrent archive'),
        'restore' => $service->restore($actor, $opportunity, $version, 1),
        'delete' => $service->deletePermanently($actor, $opportunity, $version, 1, 'Concurrent delete', $data['title']),
        default => throw new LogicException('Unsupported owned race operation.'),
    };
    $action = ['publish' => 'opportunity_published', 'archive' => 'opportunity_archived',
        'restore' => 'opportunity_restored', 'delete' => 'opportunity_deleted'][$operation];
    echo json_encode(['outcome' => 'success', 'action' => $action], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['outcome' => 'denied', 'fields' => array_keys($exception->errors())], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(2);
}
