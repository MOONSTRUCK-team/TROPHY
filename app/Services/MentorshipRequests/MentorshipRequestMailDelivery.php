<?php

namespace App\Services\MentorshipRequests;

use App\Enums\UserRole;
use App\Jobs\SendMentorshipRequestMail;
use App\Mail\MentorshipRequestMail;
use App\Models\MentorshipRequest;
use App\Models\MentorshipRequestMailAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class MentorshipRequestMailDelivery
{
    public function reserve(MentorshipRequest $request, string $event): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Request mail reservation requires the domain transaction.');
        }
        $recipients = match ($event) {
            'new_request', 'reminder' => [$request->mentor_user_id],
            'accepted' => [$request->requester_id, $request->mentor_user_id],
            'declined', 'expired' => [$request->requester_id],
            default => throw new \InvalidArgumentException('Unsupported request mail event.'),
        };
        foreach ($recipients as $id) {
            $user = User::findOrFail($id);
            $attempt = MentorshipRequestMailAttempt::firstOrCreate([
                'event_key' => $event.':'.$request->id.':'.$id, 'recipient' => strtolower($user->email),
            ], ['request_id' => $request->id, 'user_id' => $id, 'event_type' => $event, 'generation' => 1,
                'credential_version' => $user->credential_version, 'status' => 'queued']);
            if ($attempt->wasRecentlyCreated) {
                DB::afterCommit(fn () => $this->enqueue($attempt->id, false));
            }
        }
    }

    // Always acquire users/profiles before the request and attempt, for workers AND recovery.
    public function withLockedAttempt(string $id, callable $callback): void
    {
        DB::transaction(function () use ($id, $callback) {
            $identity = MentorshipRequestMailAttempt::find($id);
            $snapshot = $identity ? MentorshipRequest::find($identity->request_id) : null;
            if (! $snapshot) {
                return;
            }
            $context = app(MentorshipRequestContext::class)->lock($snapshot->requester_id, $snapshot->mentor_profile_id);
            $request = MentorshipRequest::whereKey($snapshot->id)->lockForUpdate()->first();
            $attempt = MentorshipRequestMailAttempt::whereKey($id)->lockForUpdate()->first();
            if ($attempt && $request && $attempt->request_id === $request->id) {
                $callback($attempt, $request, $context);
            }
        });
    }

    public function mail(MentorshipRequestMailAttempt $attempt, MentorshipRequest $request, array $context): ?MentorshipRequestMail
    {
        [$requester, $mentor, $requesterProfile, $mentorProfile] = $context;
        $recipient = $attempt->user_id === $requester->id ? $requester : ($attempt->user_id === $mentor->id ? $mentor : null);
        if (! $recipient || ! $recipient->isActive() || ! $requester->isRequester()
            || $mentor->role !== UserRole::Mentor || $request->mentor_user_id !== $mentor->id
            || $request->requester_id !== $requester->id || $request->mentor_profile_id !== $mentorProfile->id
            || $attempt->recipient !== strtolower($recipient->email) || $attempt->credential_version !== $recipient->credential_version
            || $attempt->generation !== 1 || $attempt->event_key !== $attempt->event_type.':'.$request->id.':'.$recipient->id) {
            return null;
        }
        $state = $request->status->value;
        $valid = match ($attempt->event_type) {
            'new_request' => $requester->isActive() && $recipient->id === $mentor->id && $state === 'pending' && now('UTC')->lt($request->expires_at),
            'accepted' => $state === 'accepted',
            'declined' => $recipient->id === $requester->id && $state === 'declined',
            'reminder' => $requester->isActive() && $recipient->id === $mentor->id && $state === 'pending' && $request->reminder_reserved_at !== null
                && now('UTC')->gte($request->reminder_due_at) && now('UTC')->lt($request->expires_at),
            'expired' => $recipient->id === $requester->id && $state === 'expired' && $request->expired_at !== null,
            default => false,
        };
        if (! $valid) {
            return null;
        }
        $card = $attempt->event_type === 'accepted'
            ? app(AcceptedContactCard::class)->fromLockedContext($recipient, $requester, $mentor, $requesterProfile, $mentorProfile, $request) : null;
        if ($attempt->event_type === 'accepted' && ! $card) {
            return null;
        }

        return new MentorshipRequestMail($attempt->event_type, $requesterProfile?->full_name ?? 'Requester',
            DB::table('support_types')->where('id', $request->support_type_id)->value('name') ?? 'Mentorship',
            $attempt->event_type === 'new_request' ? $request->message : null,
            route('mentorship-requests.show', $request->id), $request->expires_at->utc()->format('Y-m-d H:i:s').' UTC', $card);
    }

    public function cancel(MentorshipRequestMailAttempt $attempt): void
    {
        $attempt->update(['status' => 'cancelled', 'cancelled_at' => now(), 'failed_at' => null,
            'failure_stage' => null, 'next_enqueue_at' => null]);
    }

    public function enqueue(string $id, bool $recovery = true): void
    {
        $this->withLockedAttempt($id, function ($attempt, $request, $context) use ($recovery) {
            // A committed reservation can outlive a process exit before its callback.
            // Initial callback and recovery share this locked zero-attempt admission.
            $unEnqueued = $attempt->status === 'queued' && $attempt->enqueue_attempts === 0;
            $retryDue = $attempt->status === 'failed' && $attempt->failure_stage === 'enqueue'
                && $attempt->enqueue_attempts < 3 && $attempt->next_enqueue_at && now()->gte($attempt->next_enqueue_at);
            if (! $unEnqueued && (! $recovery || ! $retryDue)) {
                return;
            }
            if (! $this->mail($attempt, $request, $context)) {
                $this->cancel($attempt);

                return;
            }
            $attempt->update(['status' => 'queued', 'failed_at' => null, 'failure_stage' => null,
                'next_enqueue_at' => null, 'enqueue_attempts' => $attempt->enqueue_attempts + 1]);
            try {
                // Queue insertion shares this small locked transaction; dispatch now, never defer past its catch.
                DB::transaction(fn () => Bus::dispatch((new SendMentorshipRequestMail($attempt->id))->beforeCommit()->onConnection('database')->onQueue('account-mail')));
            } catch (\Throwable) {
                $attempt->update(['status' => 'failed', 'failed_at' => now(), 'failure_stage' => 'enqueue',
                    'next_enqueue_at' => $attempt->enqueue_attempts < 3 ? now()->addSeconds($attempt->enqueue_attempts === 1 ? 10 : 30) : null]);
            }
        });
    }
}
