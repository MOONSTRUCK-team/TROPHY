<?php

use App\Actions\Accounts\RegisterAccount;
use App\Models\User;
use App\Services\Accounts\ChangeLoginEmail;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.connections.pgsql.database' => 'trophy_testing', 'auth.passwords.users.expire' => 2880]);
DB::purge('pgsql');
$data = json_decode(file_get_contents($argv[1]), true);
$index = $argv[2];
if ($data['mode'] === 'mixed') {
    $data['mode'] = $index === '1' ? 'registration' : 'email';
}
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! file_exists($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }usleep(10000);
}
try {
    if ($data['mode'] === 'recovery') {
        app(ManualPasswordRecovery::class)->consume($data['email'], $data['token'], 'Concurrent-password-'.$index);
    } elseif ($data['mode'] === 'email') {
        Auth::loginUsingId($data['admin_id']);
        app(ChangeLoginEmail::class)->execute(User::findOrFail($data['target_id']), $data['email'], true);
    } else {
        app(RegisterAccount::class)->execute(['email' => $data['email'], 'password' => 'Concurrent-password-'.$index, 'role' => 'student']);
    }
    echo 'success';
} catch (ValidationException $e) {
    echo 'denied';
} catch (Throwable $e) {
    echo get_class($e);
    exit(2);
}
