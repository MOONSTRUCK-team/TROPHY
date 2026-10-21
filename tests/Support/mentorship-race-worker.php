<?php

use App\Jobs\SendMentorshipRequestMail;
use App\Mail\MentorshipRequestMail;
use App\Models\MentorshipRequest;
use App\Models\User;
use App\Services\MentorshipRequests\CancelMentorshipRequest;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use App\Services\MentorshipRequests\MentorshipRequestContext;
use App\Services\MentorshipRequests\MentorshipRequestMailDelivery;
use App\Services\MentorshipRequests\ProcessDueMentorshipRequests;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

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
$index = (int) $argv[2];
$operation = $data['operations'][$index - 1];
Carbon::setTestNow($data['times'][$index - 1] ?? $data['now']);
config(['mail.default' => 'smtp']);
Mail::fake();
file_put_contents($argv[1].'.ready'.$index, 'ready');
$deadline = microtime(true) + 10;
while (! is_file($argv[1].'.go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
try {
    $status = null;
    $actor = User::findOrFail(in_array($operation, ['accept', 'decline'], true) ? $data['mentor_id'] : $data['requester_id']);
    Auth::login($actor);
    $result = match ($operation) {
        'create' => app(CreateMentorshipRequest::class)->execute($actor, $data['profile_id'],
            ['support_type_id' => $data['support_id'], 'message' => 'Private concurrent request'], 1),
        'accept' => app(DecideMentorshipRequest::class)->accept($actor, $data['request_id'], 1),
        'decline' => app(DecideMentorshipRequest::class)->decline($actor, $data['request_id'], 1, 'Private decline'),
        'cancel' => app(CancelMentorshipRequest::class)->execute($actor, $data['request_id'], 1),
        'sweep' => app(ProcessDueMentorshipRequests::class)->execute(),
        'enqueue' => app(MentorshipRequestMailDelivery::class)->enqueue($data['attempt_id'], false),
        'recover' => app(MentorshipRequestMailDelivery::class)->enqueue($data['attempt_id']),
        'mail' => (new SendMentorshipRequestMail($data['attempt_id']))->handle(),
        'contact' => DB::transaction(function () use ($data) {
            [, , , $profile] = app(MentorshipRequestContext::class)->lock($data['requester_id'], $data['profile_id']);
            MentorshipRequest::whereKey($data['request_id'])->lockForUpdate()->firstOrFail();
            $profile->update(['contact_email' => 'changed-race@example.test']);
        }),
        default => throw new LogicException('Unsupported owned race operation.'),
    };
    if ($result instanceof MentorshipRequest) {
        $status = $result->status->value;
    }
    $mail = Mail::sent(MentorshipRequestMail::class)->first();
    echo json_encode(['outcome' => 'success', 'status' => $status, 'sent' => Mail::sent(MentorshipRequestMail::class)->count(),
        'contact_hash' => $mail?->contactCard ? hash('sha256', $mail->contactCard['contact_email']) : null]);
} catch (ValidationException $exception) {
    echo json_encode(['outcome' => 'denied', 'fields' => array_keys($exception->errors())]);
} catch (Throwable $exception) {
    echo get_class($exception);
    exit(2);
}
