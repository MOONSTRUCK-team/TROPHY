<?php

use App\Actions\Accounts\RegisterAccount;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\AcceptMentorInvitation;
use App\Services\Mentors\ActivateMentorAccount;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
// Refuse a production/development launch before bootstrapping or opening a connection.
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'trophy_testing'
    || ! in_array($argv[2] ?? null, ['1', '2'], true) || ! is_file($argv[1] ?? '')) {
    exit(4);
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql.database' => 'trophy_testing', 'mail.default' => 'array']);
DB::purge('pgsql');
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'trophy_testing'
    || DB::selectOne('select current_database() as name')->name !== 'trophy_testing') {
    exit(4);
}
DB::statement("SET lock_timeout = '5s'");
DB::statement("SET statement_timeout = '10s'");
$data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$index = $argv[2];
$operation = match ($data['mode']) {
    'double-redeem' => 'redeem',
    'double-activate' => 'activate',
    'double-create' => 'create',
    'regenerate-activate' => $index === '1' ? 'activate' : 'regenerate',
    'cancel-redeem' => $index === '1' ? 'redeem' : 'cancel',
    'regenerate-redeem' => $index === '1' ? 'redeem' : 'regenerate',
    'registration-redeem' => $index === '1' ? 'redeem' : 'registration',
    default => throw new LogicException('Unsupported mentor race mode.'),
};
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! file_exists($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    if ($operation === 'redeem') {
        app(AcceptMentorInvitation::class)->execute($data['invitation_id'], $data['token'], $data['generation'], null, null,
            ['password' => 'Concurrent-mentor-password-123', 'password_confirmation' => 'Concurrent-mentor-password-123', 'privacy' => '1']);
    } elseif ($operation === 'activate') {
        app(ActivateMentorAccount::class)->execute($data['invitation_id'], $data['token'], $data['generation'], null, null,
            ['password' => 'Concurrent-activation-password-'.$index, 'password_confirmation' => 'Concurrent-activation-password-'.$index, 'privacy' => '1']);
    } elseif ($operation === 'create') {
        $adminId = $index === '2' ? $data['second_admin_id'] : $data['admin_id'];
        Auth::loginUsingId($adminId);
        app(CreateMentorAccount::class)->execute(User::findOrFail($adminId), ['full_name' => 'Concurrent created mentor', 'email' => $data['email']], 1);
    } elseif ($operation === 'registration') {
        app(RegisterAccount::class)->execute(['email' => $data['email'], 'password' => 'Concurrent-student-password-123', 'role' => 'student']);
    } else {
        Auth::loginUsingId($data['admin_id']);
        app(ManageMentorInvitation::class)->$operation(User::findOrFail($data['admin_id']),
            MentorInvitation::findOrFail($data['invitation_id']), $data['generation'], 1, true);
    }
    echo json_encode(['operation' => $operation, 'outcome' => 'success', 'worker' => $index], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['operation' => $operation, 'outcome' => 'denied'], JSON_THROW_ON_ERROR);
} catch (HttpException $exception) {
    if ($exception->getStatusCode() !== 410) {
        echo get_class($exception);
        exit(2);
    }
    echo json_encode(['operation' => $operation, 'outcome' => 'denied'], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    // Exceptions can contain bearer credentials/identity data. Expose only the class.
    echo get_class($exception);
    exit(2);
}
