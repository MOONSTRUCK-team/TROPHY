<?php

use App\Jobs\SendMentorshipRequestMail;
use App\Models\MentorProfile;
use App\Models\MentorshipRequest;
use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\MentorshipRequests\MentorshipRequestContext;
use Illuminate\Contracts\Console\Kernel;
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
try {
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
    if (! $directory || ! str_starts_with(basename($directory), 'trophy-phase5-') || is_link($path)
        || (fileperms($directory) & 0077) !== 0 || basename($path) !== 'fixture.json') {
        throw new RuntimeException('Fixture requires an owned private trophy-phase5-* directory and fixture.json.');
    }
    umask(0077);
    if ($action === 'create') {
        DB::beginTransaction();
        if (file_exists($path)) {
            throw new RuntimeException('Refusing existing fixture.');
        }
        $data = ['prefix' => 'p5b-'.bin2hex(random_bytes(12)), 'password' => bin2hex(random_bytes(16)).'-Aa1!', 'catalogs' => []];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
    } else {
        $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! preg_match('/\Ap5b-[a-f0-9]{24}\z/', $data['prefix'] ?? '')) {
            throw new RuntimeException('Invalid ownership.');
        }
    }
    $prefix = $data['prefix'];
    $ownedUsers = fn () => User::where('email', 'like', $prefix.'-%@example.test');
    if ($action === 'create') {
        foreach (['administrator', 'student', 'mentor', 'other', 'pending', 'no-consent'] as $actor) {
            $user = User::factory()->create(['email' => $prefix.'-'.$actor.'@example.test', 'password' => $data['password'],
                'role' => in_array($actor, ['administrator', 'student']) ? $actor : 'mentor', 'email_verified_at' => now()]);
            $data[$actor] = $user->email;
            $data['users'][$actor] = $user->id;
            if ($actor === 'student') {
                $user->studentProfile()->create(['full_name' => 'Student Željka 学生', 'contact_email' => $prefix.'-student-contact@example.test',
                    'location' => 'Belgrade', 'institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Build a useful prototype']);
            }
        }
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            foreach (['Alpha', 'Beta'] as $label) {
                $data['catalogs'][$table][] = DB::table($table)->insertGetId(['name' => $prefix.' '.$label, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (['mentor', 'other', 'pending', 'no-consent'] as $actor) {
            $user = $ownedUsers()->where('email', $data[$actor])->sole();
            $profile = new MentorProfile;
            $profile->forceFill(['user_id' => $user->id, 'full_name' => $prefix.' '.$actor.' Željka 学生', 'organization' => 'Research lab',
                'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products. '.str_repeat('Long biography 学生 ', 20),
                'contact_email' => $prefix.'-'.$actor.'-contact@example.test', 'contact_phone' => '+381 1111',
                'approval_status' => $actor === 'pending' ? 'pending' : 'approved',
                'public_consent_at' => $actor === 'no-consent' ? null : now(),
                'consent_text_version' => MentorProfileCompleteness::CONSENT_TEXT_VERSION])->save();
            foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
                $profile->$relation()->attach($actor === 'mentor' && $table === 'expertise_areas' ? $data['catalogs'][$table] : [$data['catalogs'][$table][0]]);
            }
            $data['profiles'][$actor] = $profile->id;
            $data['names'][$actor] = $profile->full_name;
        }
        DB::commit();
    }
    $requests = fn () => MentorshipRequest::whereIn('requester_id', $ownedUsers()->pluck('id'));
    if ($action === 'inspect') {
        $data['requests'] = $requests()->orderBy('id')->get(['id', 'status'])->toArray();
    }
    if ($action === 'change-contact') {
        MentorProfile::where('id', $data['profiles']['mentor'])->whereIn('user_id', $ownedUsers()->pluck('id'))
            ->update(['contact_email' => $prefix.'-updated-contact@example.test']);
    }
    if ($action === 'expire') {
        $record = $requests()->where('status', 'pending')->sole();
        DB::table('mentorship_requests')->where('id', $record->id)->update([
            'created_at' => now()->subDays(15), 'reminder_due_at' => now()->subDays(8), 'expires_at' => now()->subSecond(),
        ]);
        DB::transaction(function () use ($record) {
            app(MentorshipRequestContext::class)->lock($record->requester_id, $record->mentor_profile_id);
            MentorshipRequest::whereKey($record->id)->lockForUpdate()->sole()->expireIfDue();
        });
    }
    if ($action === 'cleanup') {
        DB::transaction(function () use ($ownedUsers, $requests, $prefix, $directory) {
            $users = $ownedUsers()->pluck('id');
            $ids = $requests()->pluck('id');
            $attempts = DB::table('mentorship_request_mail_attempts')->whereIn('request_id', $ids)->pluck('id');
            foreach (DB::table('jobs')->get(['id', 'payload']) as $row) {
                $payload = json_decode($row->payload, true);
                if (($payload['data']['commandName'] ?? null) !== SendMentorshipRequestMail::class) {
                    continue;
                }
                $job = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [SendMentorshipRequestMail::class]]);
                if ($job instanceof SendMentorshipRequestMail && $attempts->contains($job->attemptId)) {
                    DB::table('jobs')->where('id', $row->id)->delete();
                }
            }
            DB::table('mentorship_request_mail_attempts')->whereIn('id', $attempts)->delete();
            DB::table('mentorship_requests')->whereIn('id', $ids)->delete();
            DB::table('account_mail_attempts')->whereIn('user_id', $users)->delete();
            DB::table('admin_action_logs')->whereIn('actor_id', $users)->orderByDesc('id')->get()->each(fn ($row) => DB::table('admin_action_logs')->where('id', $row->id)->delete());
            DB::table('mentor_profiles')->whereIn('user_id', $users)->delete();
            foreach (['sessions', 'student_profiles', 'startup_profiles'] as $table) {
                DB::table($table)->whereIn('user_id', $users)->delete();
            }
            $sessionsPath = $directory.'/sessions.json';
            if (is_file($sessionsPath)) {
                $sessions = json_decode(file_get_contents($sessionsPath), true, flags: JSON_THROW_ON_ERROR);
                DB::table('sessions')->whereIn('id', $sessions)->delete();
                unlink($sessionsPath);
            }
            DB::table('users')->whereIn('id', $users)->delete();
            foreach (['expertise_areas', 'industry_domains', 'support_types'] as $table) {
                DB::table($table)->where('name', 'like', $prefix.' %')->delete();
            }
            if ($ownedUsers()->exists() || DB::table('sessions')->whereIn('user_id', $users)->exists()
                || DB::table('mentorship_requests')->whereIn('id', $ids)->exists()) {
                throw new RuntimeException('Owned fixture cleanup is incomplete.');
            }
        });
        unlink($path);
    } elseif (in_array($action, ['create', 'inspect', 'change-contact', 'expire'], true)) {
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        chmod($path, 0600);
    } else {
        throw new RuntimeException('Unknown fixture action.');
    }
    echo 'Fixture '.$action." completed on trophy_testing.\n";
} catch (Throwable $error) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    fwrite(STDERR, 'Fixture failed ('.get_class($error)."). No credentials are logged.\n");
    exit(1);
}
