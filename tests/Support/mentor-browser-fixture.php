<?php

use App\Jobs\SendMentorMail;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

// Check environment BEFORE bootstrap, then verify resolved configuration AND connection.
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'trophy_testing' || getenv('DB_URL')) {
    fwrite(STDERR, "Refusing fixture: APP_ENV=testing, DB_DATABASE=trophy_testing and empty DB_URL required.\n");
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.database') !== 'trophy_testing'
    || DB::connection()->getDatabaseName() !== 'trophy_testing'
    || DB::selectOne('select current_database() as name')->name !== 'trophy_testing'
    || config('mail.default') !== 'array' || config('queue.default') !== 'database') {
    throw new RuntimeException('Refusing fixture: resolved testing database/mail/queue safety gate failed.');
}
DB::statement("SET statement_timeout = '10000'");
DB::statement("SET lock_timeout = '3000'");
$action = $argv[1] ?? '';
$path = $argv[2] ?? '';
$directory = realpath(dirname($path));
if (! $directory || ! str_starts_with(basename($directory), 'trophy-phase3-') || is_link($path)
    || (fileperms($directory) & 0077) !== 0 || basename($path) !== 'fixture.json') {
    throw new RuntimeException('Fixture requires an owned private trophy-phase3-* directory and fixture.json.');
}
umask(0077);
if ($action === 'create') {
    if (file_exists($path)) {
        throw new RuntimeException('Refusing to overwrite an existing fixture.');
    }
    $data = ['prefix' => 'p3b-'.bin2hex(random_bytes(12)), 'password' => bin2hex(random_bytes(16)).'-Aa1!', 'catalogs' => []];
    // Persist ownership before the first database mutation, allowing failed setup cleanup.
    file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
    $admin = User::factory()->create(['email' => $data['prefix'].'-admin@example.test', 'role' => 'administrator', 'password' => $data['password']]);
    $data['administrator'] = $admin->email;
} else {
    $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    if (! preg_match('/\Ap3b-[a-f0-9]{24}\z/', $data['prefix'] ?? '')) {
        throw new RuntimeException('Invalid fixture ownership prefix.');
    }
}
$prefix = $data['prefix'];
$ownedEmails = fn () => User::where('email', 'like', $prefix.'-%@example.test');
$ownedInvitations = fn () => MentorInvitation::where('email', 'like', $prefix.'-%@example.test');
$jobs = function () {
    foreach (DB::table('jobs')->orderBy('id')->get(['id', 'payload']) as $row) {
        $payload = json_decode($row->payload, true);
        if (($payload['data']['commandName'] ?? null) !== SendMentorMail::class) {
            continue;
        }
        $job = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [SendMentorMail::class]]);
        if ($job instanceof SendMentorMail) {
            yield [$row->id, $job];
        }
    }
};
if ($action === 'draft') {
    $user = User::factory()->create(['email' => $prefix.'-draft@example.test', 'role' => 'mentor', 'password' => $data['password'], 'email_verified_at' => now()]);
    $user->mentorProfile()->create(['contact_email' => $user->email]);
    $data['draft'] = $user->email;
}
if ($action === 'expand') {
    $admin = $ownedEmails()->where('role', 'administrator')->sole();
    Auth::login($admin);
    foreach (['existing'] as $role) {
        $user = User::factory()->create(['email' => $prefix.'-'.$role.'@example.test', 'role' => 'mentor', 'password' => $data['password']]);
        $user->mentorProfile()->create(['contact_email' => $user->email]);
        $data[$role] = $user->email;
    }
    foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
        foreach (['Alpha', 'Beta', 'Željka 学生 '.str_repeat('Long category ', 12)] as $name) {
            $data['catalogs'][$table][] = DB::table($table)->insertGetId(['name' => $prefix.' '.$name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
    foreach (['new', 'existing', 'expired', 'cancelled', 'used'] as $state) {
        $invitation = app(ManageMentorInvitation::class)->issue($admin, $prefix.'-'.$state.'@example.test', 'Mentor '.$state, $admin->credential_version, 'PRIVATE INTERNAL '.$prefix);
        if ($state === 'expired') {
            $invitation->forceFill(['expires_at' => now()->subMinute()])->save();
        } elseif ($state === 'cancelled') {
            app(ManageMentorInvitation::class)->cancel($admin, $invitation, 1, $admin->credential_version, true);
        } elseif ($state === 'used') {
            $invitation->forceFill(['accepted_at' => now()])->save();
        }
    }
    foreach (['activation', 'activation-expired', 'activation-cancelled', 'activation-used'] as $state) {
        $invitation = app(CreateMentorAccount::class)->execute($admin, ['full_name' => 'Created '.$state, 'email' => $prefix.'-'.$state.'@example.test', 'organization' => 'Supplied organization'], $admin->credential_version);
        if ($state === 'activation-expired') {
            $invitation->forceFill(['expires_at' => now()->subMinute()])->save();
        } elseif ($state === 'activation-cancelled') {
            app(ManageMentorInvitation::class)->cancel($admin, $invitation, 1, $admin->credential_version, true);
        } elseif ($state === 'activation-used') {
            $invitation->forceFill(['activated_at' => now()])->save();
        }
    }
}
if (in_array($action, ['expand', 'links'], true)) {
    $data['links'] = [];
    $data['records'] = [];
    $invitations = $ownedInvitations()->get()->keyBy('id');
    foreach ($jobs() as [$id, $job]) {
        $attempt = DB::table('mentor_mail_attempts')->where('id', $job->attemptId)->first();
        $invitation = $attempt ? $invitations->get($attempt->invitation_id) : null;
        if ($invitation && $job->invitationToken && $attempt->generation === $invitation->generation) {
            $suffix = substr($invitation->email, strlen($prefix) + 1, -strlen('@example.test'));
            $data['links'][$suffix] = '/mentor-'.($invitation->purpose === 'activation' ? 'activations' : 'invitations').'/'.$invitation->id.'?token='.$job->invitationToken.'&generation='.$invitation->generation;
            $data['records'][$suffix] = $invitation->id;
        }
    }
}
if ($action === 'inspect') {
    $data['profiles'] = [];
    foreach ($ownedEmails()->with('mentorProfile')->get() as $user) {
        if ($profile = $user->mentorProfile) {
            $data['profiles'][$user->email] = ['status' => $profile->approval_status->value, 'full_name' => $profile->full_name, 'biography' => $profile->biography,
                'consent' => $profile->public_consent_at && ! $profile->consent_withdrawn_at, 'checked' => (bool) $profile->mentor_checked_at,
                'hidden' => (bool) $profile->hidden_at, 'user_status' => $user->status->value];
        }
    }
}
if ($action === 'transport') {
    // Named visual states only, no actual transport claim: Plan 03-10 owns SMTP evidence.
    foreach (['new' => 'submitted', 'expired' => 'failed', 'cancelled' => 'cancelled'] as $suffix => $status) {
        DB::table('mentor_mail_attempts')->whereIn('invitation_id', $ownedInvitations()->where('email', $prefix.'-'.$suffix.'@example.test')->pluck('id'))
            ->update(['status' => $status]);
    }
}
if ($action === 'cleanup') {
    DB::transaction(function () use ($ownedEmails, $ownedInvitations, $prefix, $jobs) {
        $users = $ownedEmails()->pluck('id');
        $profiles = DB::table('mentor_profiles')->whereIn('user_id', $users)->pluck('id');
        $invitations = $ownedInvitations()->pluck('id');
        $attempts = DB::table('mentor_mail_attempts')->whereIn('mentor_profile_id', $profiles)->orWhereIn('invitation_id', $invitations)->orWhereIn('user_id', $users)->pluck('id');
        foreach ($jobs() as [$id, $job]) {
            if ($attempts->contains($job->attemptId)) {
                DB::table('jobs')->where('id', $id)->delete();
            }
        }
        DB::table('mentor_mail_attempts')->whereIn('id', $attempts)->delete();
        DB::table('account_mail_attempts')->whereIn('user_id', $users)->delete();
        // issuance_id refers back to prior audit rows: delete descendants first.
        $audits = DB::table('admin_action_logs')->whereIn('actor_id', $users)->orWhereIn('target_user_id', $users)->orWhereIn('invitation_id', $invitations)->orderByDesc('id')->pluck('id');
        foreach ($audits as $id) {
            DB::table('admin_action_logs')->where('id', $id)->delete();
        }
        DB::table('mentor_invitations')->whereIn('id', $invitations)->delete();
        DB::table('mentor_profiles')->whereIn('id', $profiles)->delete();
        foreach (['sessions', 'student_profiles', 'startup_profiles'] as $table) {
            DB::table($table)->whereIn('user_id', $users)->delete();
        }
        foreach (['password_reset_tokens', 'manual_password_reset_tokens'] as $table) {
            DB::table($table)->where('email', 'like', $prefix.'-%@example.test')->delete();
        }
        DB::table('users')->whereIn('id', $users)->delete();
        foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
            DB::table($table)->where('name', 'like', $prefix.' %')->delete();
        }
    });
    unlink($path);
} elseif (in_array($action, ['create', 'draft', 'expand', 'links', 'inspect', 'transport'], true)) {
    file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
    chmod($path, 0600);
} else {
    throw new RuntimeException('Unknown fixture action.');
}
echo 'Fixture '.$action." completed on trophy_testing.\n";
