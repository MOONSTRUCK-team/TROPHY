<?php

namespace App\Services\MentorshipRequests;

use App\Models\MentorshipRequest;
use App\Models\User;
use App\Services\Mentors\MentorPublication;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateMentorshipRequest
{
    public function execute(User $actor, int $mentorProfileId, array $data, int $credentialVersion): MentorshipRequest
    {
        abort_unless(Auth::id() === $actor->id, 403);
        abort_unless($actor->fresh()?->isRequester(), 403);
        $validated = Validator::make($data, [
            'support_type_id' => ['required', 'integer', 'min:1'],
            'message' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
        ])->validate();
        try {
            return DB::transaction(function () use ($actor, $mentorProfileId, $validated, $credentialVersion) {
                [$requester, $mentor, $requesterProfile, $profile] = app(MentorshipRequestContext::class)->lock($actor->id, $mentorProfileId);
                abort_unless($requester->isActive() && $requester->isRequester() && $requester->credential_version === $credentialVersion, 403);
                if (! app(RequestEligibility::class)->allows($requester)) {
                    throw ValidationException::withMessages(['request' => 'Confirm your email and complete your profile before requesting mentorship.']);
                }
                $public = app(MentorPublication::class)->project($profile);
                if (! $public || ! $profile->availability->acceptsRequests()) {
                    throw ValidationException::withMessages(['request' => 'This mentor is not currently available for new requests.']);
                }
                $support = $profile->supportTypes()->where('active', true)->where('support_types.id', $validated['support_type_id'])->sharedLock()->first();
                if (! $support) {
                    throw ValidationException::withMessages(['support_type_id' => 'Select a support type currently offered by this mentor.']);
                }
                $pending = MentorshipRequest::where('requester_id', $requester->id)->where('mentor_profile_id', $profile->id)
                    ->where('status', 'pending')->lockForUpdate()->first();
                if ($pending && ! $pending->expireIfDue()) {
                    throw ValidationException::withMessages(['request' => 'You already have a pending request to this mentor. View My requests for its current status.']);
                }
                $now = now('UTC')->toImmutable();
                $request = new MentorshipRequest;
                $request->forceFill($validated + ['requester_id' => $requester->id, 'mentor_profile_id' => $profile->id,
                    'mentor_user_id' => $mentor->id, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                    'reminder_due_at' => $now->addDays(7), 'expires_at' => $now->addDays(14)])->save();
                $request->admittedMentor = $public;
                app(MentorshipRequestMailDelivery::class)->reserve($request, 'new_request');

                return $request;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'mentorship_requests_one_pending_pair')) {
                throw ValidationException::withMessages(['request' => 'You already have a pending request to this mentor.']);
            }
            throw new \RuntimeException('Mentorship request could not be saved.');
        }
    }
}
