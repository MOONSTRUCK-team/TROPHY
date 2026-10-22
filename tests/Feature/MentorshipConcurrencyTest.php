<?php

namespace Tests\Feature;

use App\Jobs\SendMentorshipRequestMail;
use App\Models\MentorshipRequest;
use App\Models\MentorshipRequestMailAttempt;
use App\Models\User;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class MentorshipConcurrencyTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures;

    private array $ownedRequesters = [];

    protected function tearDown(): void
    {
        try {
            if ($this->app && DB::connection()->getDatabaseName() === 'trophy_testing') {
                $requestIds = MentorshipRequest::whereIn('requester_id', $this->ownedRequesters)->pluck('id');
                $attemptIds = MentorshipRequestMailAttempt::whereIn('request_id', $requestIds)->pluck('id')->all();
                foreach (DB::table('jobs')->where('queue', 'account-mail')->get() as $row) {
                    $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
                    if (($payload['data']['commandName'] ?? null) !== SendMentorshipRequestMail::class) {
                        continue;
                    }
                    $job = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [SendMentorshipRequestMail::class]]);
                    if (in_array($job->attemptId, $attemptIds, true)) {
                        DB::table('jobs')->where('id', $row->id)->delete();
                    }
                }
                MentorshipRequestMailAttempt::whereIn('id', $attemptIds)->delete();
                MentorshipRequest::whereIn('id', $requestIds)->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('trophy_testing', DB::selectOne('select current_database() as name')->name);
        $this->freezeTime();
    }

    private function fixture(bool $create = true): array
    {
        $profile = $this->requestMentor();
        $user = $this->requester();
        $this->ownedRequesters[] = $user->id;
        $this->signIn($user);
        $request = $create ? app(CreateMentorshipRequest::class)->execute($user, $profile->id, $this->requestData($profile), 1) : null;

        return ['request_id' => $request?->id, 'requester_id' => $user->id, 'mentor_id' => $profile->user_id,
            'profile_id' => $profile->id, 'support_id' => $profile->supportTypes()->value('support_types.id'),
            'now' => now()->format('Y-m-d\\TH:i:s.uP')];
    }

    private function race(array $data, array $operations, array $times = []): array
    {
        $this->assertSame(0, DB::transactionLevel(), 'Race fixture must be committed before child launch.');
        $file = tempnam(sys_get_temp_dir(), 'trophy-request-race-');
        chmod($file, 0600);
        file_put_contents($file, json_encode($data + ['operations' => $operations, 'times' => $times], JSON_THROW_ON_ERROR));
        $workers = [];
        try {
            foreach ([1, 2] as $index) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/mentorship-race-worker.php'), $file, (string) $index],
                    base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'trophy_testing',
                        'DB_URL' => '', 'APP_CONFIG_CACHE' => $file.'.config', 'QUEUE_CONNECTION' => 'database', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4']);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (! is_file($file.'.ready1') || ! is_file($file.'.ready2')) {
                foreach ($workers as $worker) {
                    $this->assertTrue($worker->isRunning(), 'Owned race worker stopped: '.$worker->getOutput());
                }
                $this->assertLessThan($deadline, microtime(true), 'Bounded race ready timeout.');
                usleep(10000);
            }
            file_put_contents($file.'.go', 'go');
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), 'Owned race failure: '.$worker->getOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            foreach ([$file, $file.'.ready1', $file.'.ready2', $file.'.go'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_initial_enqueue_and_recovery_compete_for_one_original_job(): void
    {
        $data = $this->fixture();
        $attempt = MentorshipRequestMailAttempt::where('request_id', $data['request_id'])->sole();
        DB::table('jobs')->where('id', DB::table('jobs')->max('id'))->delete();
        $attempt->update(['enqueue_attempts' => 0]);
        $results = $this->race($data + ['attempt_id' => $attempt->id], ['enqueue', 'recover']);
        $this->assertSame(['success', 'success'], array_column($results, 'outcome'));
        $this->assertSame(1, $attempt->fresh()->enqueue_attempts);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(1, MentorshipRequestMailAttempt::where('request_id', $data['request_id'])->count());
    }

    public function test_concurrent_duplicate_creates_produce_one_pending_request_and_event(): void
    {
        $data = $this->fixture(false);
        $results = $this->race($data, ['create', 'create']);
        $this->assertSame(['denied', 'success'], collect($results)->pluck('outcome')->sort()->values()->all());
        $this->assertSame(1, MentorshipRequest::where('requester_id', $data['requester_id'])->where('status', 'pending')->count());
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'new_request')->count());
        $loser = collect($results)->firstWhere('outcome', 'denied');
        $this->assertContains('request', $loser['fields']);
    }

    public function test_conflicting_accept_decline_cancel_and_expiry_have_one_authoritative_outcome(): void
    {
        foreach (['decline', 'cancel', 'sweep'] as $opponent) {
            $data = $this->fixture();
            $request = MentorshipRequest::findOrFail($data['request_id']);
            $times = $opponent === 'sweep' ? [$request->expires_at->subSecond()->format('Y-m-d\\TH:i:s.uP'), $request->expires_at->format('Y-m-d\\TH:i:s.uP')] : [];
            $results = $this->race($data, ['accept', $opponent], $times);
            $request->refresh();
            $this->assertContains($request->status->value, ['accepted', match ($opponent) {
                'decline' => 'declined', 'cancel' => 'cancelled', 'sweep' => 'expired'
            }]);
            $events = MentorshipRequestMailAttempt::where('request_id', $request->id)->where('event_type', '!=', 'new_request')->get();
            $this->assertCount($request->status->value === 'accepted' ? 2 : ($request->status->value === 'cancelled' ? 0 : 1), $events);
            foreach ($events as $event) {
                $this->assertSame($request->status->value, $event->event_type);
            }
            $this->assertSame(1, (int) ($request->responded_at !== null) + (int) ($request->cancelled_at !== null) + (int) ($request->expired_at !== null));
            $loser = $results[0]['status'] === 'accepted' ? $results[1]['status'] : $results[0]['status'];
            if ($opponent !== 'sweep') {
                $this->assertSame($request->status->value, $loser, 'Losing action returns current authoritative state.');
            }
        }
    }

    public function test_overlapping_sweeps_and_duplicate_workers_preserve_single_events_and_submission(): void
    {
        $data = $this->fixture();
        $request = MentorshipRequest::findOrFail($data['request_id']);
        $this->race($data, ['sweep', 'sweep'], array_fill(0, 2, $request->reminder_due_at->format('Y-m-d\\TH:i:s.uP')));
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'reminder')->count());
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'new_request')->sole();
        $results = $this->race($data + ['attempt_id' => $attempt->id], ['mail', 'mail']);
        $this->assertSame(1, array_sum(array_column($results, 'sent')));
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->race($data, ['sweep', 'sweep'], array_fill(0, 2, $request->expires_at->format('Y-m-d\\TH:i:s.uP')));
        $this->assertSame(1, MentorshipRequestMailAttempt::where('event_type', 'expired')->count());
    }

    public function test_contact_update_and_accepted_mail_share_fresh_profile_locks(): void
    {
        $data = $this->fixture();
        $mentor = User::findOrFail($data['mentor_id']);
        $this->signIn($mentor);
        app(DecideMentorshipRequest::class)->accept($mentor, $data['request_id'], 1);
        $attempt = MentorshipRequestMailAttempt::where('event_type', 'accepted')->where('user_id', $data['requester_id'])->sole();
        $results = $this->race($data + ['attempt_id' => $attempt->id], ['mail', 'contact']);
        $this->assertSame(1, $results[0]['sent']);
        $this->assertContains($results[0]['contact_hash'], [hash('sha256', 'mentor-private@example.test'), hash('sha256', 'changed-race@example.test')]);
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertSame('changed-race@example.test', DB::table('mentor_profiles')->where('id', $data['profile_id'])->value('contact_email'));
    }
}
