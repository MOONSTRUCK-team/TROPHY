<?php

use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'pgsql'
    || getenv('DB_DATABASE') !== 'trophy_testing' || getenv('DB_URL')
    || ! is_file($argv[1] ?? '') || ! in_array($argv[2] ?? '', ['0', '1'], true)) {
    exit(4);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
    exit(4);
}
DB::statement("SET lock_timeout = '5s'");
DB::statement("SET statement_timeout = '10s'");
$data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$index = (int) $argv[2];
$actor = User::findOrFail($data['actors'][$index]);
$target = User::findOrFail($data['targets'][$index]);
Auth::login($actor);
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! is_file($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    app(ManageAccountStatus::class)->deactivate($actor, $target, 1, 'Concurrent operator removal');
    echo 'success';
} catch (HttpException $e) {
    if ($e->getStatusCode() !== 403) {
        throw $e;
    }
    echo 'denied';
} catch (ValidationException) {
    echo 'denied';
}
