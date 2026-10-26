<?php

use App\Models\User;
use App\Services\MentorshipRequests\AdminMentorshipRequestProjection;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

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
$data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$index = (int) $argv[2];
Carbon::setTestNow($data['now']);
Mail::fake();
Auth::login(User::findOrFail($index === 1 ? $data['admin_id'] : $data['mentor_id']));
$writes = [];
DB::listen(function ($query) use (&$writes) {
    if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql)) {
        $writes[] = strtok(trim($query->sql), ' ');
    }
});
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! is_file($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    if ($index === 1) {
        $snapshot = app(AdminMentorshipRequestProjection::class)->detail(Auth::user(), $data['request_id'], 1);
        echo json_encode(['status' => $snapshot['status'], 'facts' => $snapshot['facts'], 'timeline' => $snapshot['timeline'], 'writes' => $writes], JSON_THROW_ON_ERROR);
    } else {
        $request = app(DecideMentorshipRequest::class)->decline(Auth::user(), $data['request_id'], 1, 'Race decision');
        echo json_encode(['status' => $request->status->value], JSON_THROW_ON_ERROR);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(2);
}
