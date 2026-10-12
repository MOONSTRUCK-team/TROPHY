<?php

use App\Models\IndustryDomain;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.connections.pgsql.database' => 'trophy_testing']);
DB::purge('pgsql');
$path = $argv[2];
if ($argv[1] === 'create') {
    $prefix = 'browser-'.Str::uuid();
    $data = ['prefix' => $prefix, 'password' => 'Browser-fixture-password-123'];
    foreach (['student', 'startup', 'administrator'] as $role) {
        $u = User::factory()->create(['email' => $prefix.'-'.$role.'@example.test', 'name' => 'Browser fixture', 'role' => $role, 'password' => $data['password']]);
        if ($role === 'student') {
            $u->studentProfile()->create(['contact_email' => $u->email]);
        }if ($role === 'startup') {
            $u->startupProfile()->create(['contact_email' => $u->email]);
        }$data[$role] = $u->email;
    }
    $domain = IndustryDomain::create(['name' => $prefix.' sample industry', 'active' => true]);
    $data['domain'] = $domain->id;
    file_put_contents($path, json_encode($data));
    chmod($path, 0600);
    echo "Created isolated browser fixtures.\n";
} elseif (in_array($argv[1], ['failed', 'cancelled'], true)) {
    $data = json_decode(file_get_contents($path), true);
    $ids = User::where('email', 'like', $data['prefix'].'%')->pluck('id');
    DB::table('account_mail_attempts')->whereIn('user_id', $ids)->where('kind', 'verification')->update(['status' => $argv[1], 'created_at' => now()->subMinutes(2)]);
} else {
    $data = json_decode(file_get_contents($path), true);
    $ids = User::where('email', 'like', $data['prefix'].'%')->pluck('id');
    $db = DB::class;
    $db::transaction(function () use ($ids, $data, $db) {
        $db::table('manual_password_reset_tokens')->where('email', 'like', $data['prefix'].'%')->delete();
        $db::table('account_mail_attempts')->whereIn('user_id', $ids)->delete();
        $db::table('admin_action_logs')->whereIn('actor_id', $ids)->orWhereIn('target_user_id', $ids)->delete();
        foreach (['student_profiles', 'startup_profiles', 'sessions'] as $table) {
            $db::table($table)->whereIn('user_id', $ids)->delete();
        }$db::table('password_reset_tokens')->where('email', 'like', $data['prefix'].'%')->delete();
        $db::table('users')->whereIn('id', $ids)->delete();
        $db::table('industry_domains')->where('id', $data['domain'])->where('name', 'like', $data['prefix'].'%')->delete();
    });
    unlink($path);
    echo "Removed isolated browser fixtures.\n";
}
