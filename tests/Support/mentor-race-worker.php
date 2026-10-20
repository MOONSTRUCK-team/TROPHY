<?php

use App\Actions\Accounts\RegisterAccount;
use App\Jobs\SendMentorMail;
use App\Mail\MentorReviewOutcomeMail;
use App\Models\MentorInvitation;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\AcceptMentorInvitation;
use App\Services\Mentors\ActivateMentorAccount;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\ManageMentorTaxonomy;
use App\Services\Mentors\ManageMentorVisibility;
use App\Services\Mentors\ReviewMentorProfile;
use App\Services\Mentors\SaveMentorProfile;
use App\Services\Mentors\SetMentorConsent;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
DB::statement("SET TIME ZONE 'UTC'");
$data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$index = $argv[2];
$operation = match ($data['mode']) {
    'double-redeem' => 'redeem',
    'double-activate' => 'activate',
    'double-create' => 'create',
    'create-invite' => $index === '1' ? 'create' : 'invite',
    'taxonomy-add', 'taxonomy-rename' => 'taxonomy',
    'regenerate-activate' => $index === '1' ? 'activate' : 'regenerate',
    'cancel-redeem' => $index === '1' ? 'redeem' : 'cancel',
    'regenerate-redeem' => $index === '1' ? 'redeem' : 'regenerate',
    'registration-redeem' => $index === '1' ? 'redeem' : 'registration',
    'save-decision' => $index === '1' ? 'save' : 'approve',
    'two-decisions' => $index === '1' ? 'approve' : 'reject',
    'withdraw-save' => $index === '1' ? 'withdraw' : 'save',
    'hide-renew' => $index === '1' ? 'hide' : 'renew',
    'parallel-availability', 'double-completion' => 'save',
    'duplicate-worker' => 'mail',
    default => throw new LogicException('Unsupported mentor race mode.'),
};
if (in_array($data['mode'], ['create-invite', 'taxonomy-add', 'taxonomy-rename'], true)) {
    $checked = false;
    DB::listen(function (QueryExecuted $query) use ($data, $index, $argv, &$checked) {
        $issuanceCheck = $data['mode'] === 'create-invite' && str_starts_with($query->sql, 'select')
            && str_contains($query->sql, '"mentor_invitations"') && str_contains($query->sql, 'for update');
        $taxonomyCheck = str_starts_with($data['mode'], 'taxonomy-') && str_starts_with($query->sql, 'select count(*) as aggregate')
            && str_contains($query->sql, '"'.$data['catalog'].'"');
        if ($checked || (! $issuanceCheck && ! $taxonomyCheck)) {
            return;
        }
        $checked = true;
        // Both old implementations can finish their absence checks before either writes.
        // A serialized implementation may keep its peer before this point; release
        // after a bounded pause so its normal transaction lock can make progress.
        file_put_contents($argv[1].'.checked'.$index, 'checked');
        $deadline = microtime(true) + 0.5;
        while (! file_exists($argv[1].'.checked'.($index === '1' ? '2' : '1')) && microtime(true) < $deadline) {
            usleep(1000);
        }
    });
}
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! file_exists($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    $sent = 0;
    if (in_array($operation, ['save', 'withdraw', 'renew', 'approve', 'reject', 'hide', 'mail'], true)) {
        $mentor = User::findOrFail($data['user_id']);
        $profile = MentorProfile::findOrFail($data['profile_id']);
        if ($operation === 'save') {
            Auth::login($mentor);
            $changes = $data['save_data'] ?? ['biography' => 'Concurrent edited biography'];
            if ($data['mode'] === 'parallel-availability') {
                $changes = ['availability' => $index === '1' ? 'limited' : 'not_accepting_requests'];
            }
            app(SaveMentorProfile::class)->execute($mentor, $changes, $mentor->credential_version);
        } elseif (in_array($operation, ['withdraw', 'renew'], true)) {
            app(SetMentorConsent::class)->execute($mentor, ['consent' => $operation === 'renew',
                'content_version' => $data['content_version'], 'consent_version' => $data['consent_version']], $mentor->credential_version);
        } elseif ($operation === 'mail') {
            // Each process has its own mail fake; only the lock winner may submit.
            Mail::fake();
            config(['mail.default' => 'smtp']);
            (new SendMentorMail($data['attempt_id']))->handle();
            $sent = Mail::sent(MentorReviewOutcomeMail::class)->count();
        } else {
            $admin = User::findOrFail($data['admin_id']);
            Auth::login($admin);
            if ($operation === 'hide') {
                app(ManageMentorVisibility::class)->hide($admin, $profile, $data['content_version'], 1, 'Concurrent administrator restriction');
            } elseif ($operation === 'reject') {
                app(ReviewMentorProfile::class)->reject($admin, $profile, $data['content_version'], 1, 'Concurrent rejection');
            } else {
                app(ReviewMentorProfile::class)->approve($admin, $profile, $data['content_version'], 1);
            }
        }
    } elseif ($operation === 'redeem') {
        app(AcceptMentorInvitation::class)->execute($data['invitation_id'], $data['token'], $data['generation'], null, null,
            ['password' => 'Concurrent-mentor-password-123', 'password_confirmation' => 'Concurrent-mentor-password-123', 'privacy' => '1']);
    } elseif ($operation === 'activate') {
        app(ActivateMentorAccount::class)->execute($data['invitation_id'], $data['token'], $data['generation'], null, null,
            ['password' => 'Concurrent-activation-password-'.$index, 'password_confirmation' => 'Concurrent-activation-password-'.$index, 'privacy' => '1']);
    } elseif ($operation === 'create') {
        $adminId = $index === '2' ? $data['second_admin_id'] : $data['admin_id'];
        Auth::loginUsingId($adminId);
        app(CreateMentorAccount::class)->execute(User::findOrFail($adminId), ['full_name' => 'Concurrent created mentor', 'email' => $data['email']], 1);
    } elseif ($operation === 'invite') {
        Auth::loginUsingId($data['second_admin_id']);
        app(ManageMentorInvitation::class)->issue(User::findOrFail($data['second_admin_id']), $data['email'], 'Concurrent invited mentor', 1);
    } elseif ($operation === 'taxonomy') {
        $adminId = $index === '2' ? $data['second_admin_id'] : $data['admin_id'];
        Auth::loginUsingId($adminId);
        $categoryId = $data['mode'] === 'taxonomy-rename' ? ($index === '1' ? $data['first_category_id'] : $data['second_category_id']) : null;
        app(ManageMentorTaxonomy::class)->save(User::findOrFail($adminId), $data['catalog'], $categoryId, $data['name'], 1);
    } elseif ($operation === 'registration') {
        app(RegisterAccount::class)->execute(['email' => $data['email'], 'password' => 'Concurrent-student-password-123', 'role' => 'student']);
    } else {
        Auth::loginUsingId($data['admin_id']);
        app(ManageMentorInvitation::class)->$operation(User::findOrFail($data['admin_id']),
            MentorInvitation::findOrFail($data['invitation_id']), $data['generation'], 1, true);
    }
    echo json_encode(['operation' => $operation, 'outcome' => 'success', 'worker' => $index, 'sent' => $sent], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['operation' => $operation, 'outcome' => 'denied', 'fields' => array_keys($exception->errors()),
        'record_guidance' => str_contains($exception->errors()['email'][0] ?? '', '#')], JSON_THROW_ON_ERROR);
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
