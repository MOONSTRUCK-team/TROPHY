<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MentorPublication
{
    public function __construct(private MentorProfileCompleteness $completeness) {}

    public function candidates(): Builder
    {
        $query = MentorProfile::query()
            ->whereHas('user', fn ($user) => $user->where('role', 'mentor')->where('status', 'active')->whereNotNull('email_verified_at'))
            ->where('approval_status', MentorApprovalStatus::Approved->value)
            ->whereIn('joining_path', array_column(MentorJoiningPath::cases(), 'value'))
            ->where(fn ($q) => $q->where('joining_path', '!=', MentorJoiningPath::AdminCreated->value)->orWhereNotNull('mentor_checked_at'))
            ->whereNotNull('public_consent_at')->whereNull('consent_withdrawn_at')->whereNull('hidden_at')
            ->where('consent_text_version', MentorProfileCompleteness::CONSENT_TEXT_VERSION)
            ->whereIn('availability', ['available', 'limited', 'not_accepting_requests']);
        foreach (['full_name' => 255, 'organization' => 255, 'job_title' => 255, 'biography' => 3000, 'contact_email' => 255] as $field => $max) {
            $query->whereNotNull($field)->whereRaw("length(trim({$field})) > 0")->whereRaw("length({$field}) <= ?", [$max]);
        }
        $query->where(fn ($q) => $q->whereNull('contact_phone')->orWhereRaw('length(contact_phone) <= 50'));
        foreach (MentorProfileCompleteness::TAXONOMIES as $relation) {
            $query->whereHas($relation, fn ($choices) => $choices->where('active', true));
        }

        return $query;
    }

    public function isPublic(MentorProfile $profile): bool
    {
        return $this->snapshot($profile, fn ($current) => $current !== null && $this->eligible($current));
    }

    public function project(MentorProfile $profile): ?array
    {
        return $this->snapshot($profile, function ($current) {
            if (! $current || ! $this->eligible($current)) {
                return null;
            }
            // Never serialize a model or relation across the public boundary.
            $public = ['id' => $current->id, 'full_name' => $current->full_name,
                'organization' => $current->organization, 'job_title' => $current->job_title,
                'biography' => $current->biography, 'availability' => $current->availability->value];
            foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
                $public[$field] = $current->$relation->where('active', true)
                    ->map(fn ($choice) => ['id' => $choice->id, 'name' => $choice->name])->values()->all();
            }

            return $public;
        });
    }

    private function eligible(MentorProfile $profile): bool
    {
        return $profile->user->isActive() && $profile->user->role === UserRole::Mentor
            && $profile->user->hasVerifiedEmail()
            && $profile->approval_status === MentorApprovalStatus::Approved
            && in_array($profile->joining_path, array_column(MentorJoiningPath::cases(), 'value'), true)
            && ($profile->joining_path !== MentorJoiningPath::AdminCreated->value || $profile->mentor_checked_at !== null)
            && $profile->public_consent_at !== null && $profile->consent_withdrawn_at === null
            && $profile->consent_text_version === MentorProfileCompleteness::CONSENT_TEXT_VERSION
            && $profile->hidden_at === null && $this->completeness->isComplete($profile);
    }

    private function snapshot(MentorProfile $profile, callable $read): mixed
    {
        return DB::transaction(function () use ($profile, $read) {
            // A caller's loaded profile/user/relations may predate withdrawal or hiding.
            $ownerId = MentorProfile::whereKey($profile->id)->value('user_id');
            $user = User::whereKey($ownerId)->sharedLock()->first();
            $current = $user?->mentorProfile()->whereKey($profile->id)->sharedLock()->first();
            if ($current) {
                $current->setRelation('user', $user);
                foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
                    $current->setRelation($relation, $current->$relation()->sharedLock()->get());
                }
            }

            return $read($current);
        });
    }
}
