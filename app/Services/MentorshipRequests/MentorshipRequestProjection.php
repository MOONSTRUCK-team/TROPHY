<?php

namespace App\Services\MentorshipRequests;

use App\Enums\UserRole;
use App\Filament\Pages\MentorReviews;
use App\Models\MentorshipRequest;
use App\Models\User;
use App\Services\Profiles\ProfileCompleteness;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MentorshipRequestProjection
{
    public function forViewer(User $actor, int $id, int $credentialVersion): array
    {
        abort_unless(Auth::id() === $actor->id, 403);

        return DB::transaction(function () use ($actor, $id, $credentialVersion) {
            // The initial read contains bindings only; message/profile fields follow fresh authorization.
            $identity = MentorshipRequest::whereKey($id)->firstOrFail(['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id']);
            [$requester, $mentor, $requesterProfile, $mentorProfile, $viewer] = app(MentorshipRequestContext::class)
                ->lock($identity->requester_id, $identity->mentor_profile_id, $actor->id, function ($requester, $mentor, $viewer) use ($identity, $credentialVersion) {
                    abort_unless($viewer?->isActive() && $viewer->credential_version === $credentialVersion, 403);
                    $participant = ($viewer->id === $requester->id && $viewer->isRequester())
                        || ($viewer->id === $mentor->id && $viewer->role === UserRole::Mentor);
                    abort_unless(($participant || $viewer->isAdministrator()) && $mentor->id === $identity->mentor_user_id, 404);
                });
            $owns = $viewer->id === $requester->id && $viewer->isRequester();
            $receives = $viewer->id === $mentor->id && $viewer->role === UserRole::Mentor;
            $record = MentorshipRequest::whereKey($id)->where('requester_id', $requester->id)->where('mentor_user_id', $mentor->id)->lockForUpdate()->firstOrFail();
            $record->expireIfDue();
            $fields = [];
            if ($requesterProfile) {
                foreach (app(ProfileCompleteness::class)->fields($requester->role === UserRole::Startup) as $key => [$label]) {
                    if (! in_array($key, ['contact_email', 'contact_phone'], true)) {
                        $value = $key === 'industry_domains'
                            ? DB::table('industry_domains')->whereIn('id', $requesterProfile->industryDomainIds())->orderBy('name')->pluck('name')->implode(', ')
                            : $requesterProfile->$key;
                        $fields[$key] = ['label' => $label, 'value' => $value];
                    }
                }
            }

            return [
                'id' => $record->id, 'status' => $record->status->value,
                'created_at' => $record->created_at->toIso8601String(), 'expires_at' => $record->expires_at->toIso8601String(),
                'message' => $record->message, 'decline_note' => $record->decline_note,
                'mentor_name' => $mentorProfile->full_name,
                'support_name' => DB::table('support_types')->where('id', $record->support_type_id)->value('name'),
                'requester' => ['role' => $requester->role->value, 'fields' => $fields],
                'can_cancel' => $owns && $record->status->value === 'pending',
                'can_decide' => $receives && $record->status->value === 'pending',
                'contact_card' => app(AcceptedContactCard::class)->fromLockedContext($viewer, $requester, $mentor, $requesterProfile, $mentorProfile, $record),
                'back_url' => $viewer->isAdministrator() ? MentorReviews::getUrl() : route($receives ? 'mentorship-requests.incoming' : 'mentorship-requests.index'),
            ];
        });
    }
}
