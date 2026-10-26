<?php

namespace App\Services\MentorshipRequests;

use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminMentorshipRequestProjection
{
    public const STATUSES = ['pending', 'accepted', 'declined', 'cancelled', 'expired'];

    public static function state(mixed $status, mixed $search, mixed $page): array
    {
        return [
            'status' => is_string($status) && in_array($status, self::STATUSES, true) ? $status : 'all',
            'search' => is_string($search) ? mb_substr(trim($search), 0, 200) : '',
            'page' => is_scalar($page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $page) ? (int) $page : 1,
        ];
    }

    private function authorize(?User $admin, int $version): void
    {
        abort_unless($admin?->isAdministrator() && $admin->credential_version === $version, 403);
    }

    public function detail(User $actor, int $id, int $credentialVersion): array
    {
        abort_unless(Auth::id() === $actor->id, 403);
        // Reject unauthorized callers before even loading the request identity.
        $this->authorize(User::whereKey($actor->id)->first(['id', 'role', 'status', 'credential_version']), $credentialVersion);

        return DB::transaction(function () use ($actor, $id, $credentialVersion) {
            $identity = MentorshipRequest::whereKey($id)->firstOrFail(['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id']);
            [$requester, $mentor, $requesterProfile, $mentorProfile] = app(MentorshipRequestContext::class)->lock(
                $identity->requester_id, $identity->mentor_profile_id, $actor->id,
                function ($requester, $mentor, $viewer) use ($identity, $credentialVersion) {
                    $this->authorize($viewer, $credentialVersion);
                    abort_unless($mentor->id === $identity->mentor_user_id, 404);
                }, nonContact: true
            );
            $record = MentorshipRequest::whereKey($id)->lockForUpdate()->firstOrFail([
                'id', 'status', 'message', 'decline_note', 'support_type_id', 'created_at', 'expires_at',
                'responded_at', 'responded_by', 'cancelled_at', 'cancelled_by', 'expired_at',
            ]);
            $facts = [];
            foreach (['created_at', 'expires_at', 'responded_at', 'cancelled_at', 'expired_at'] as $key) {
                $facts[$key] = $record->$key?->utc()->format('Y-m-d\TH:i:s.uP');
            }
            $timeline = [];
            foreach (['created_at' => 'Created', 'responded_at' => 'Responded', 'cancelled_at' => 'Cancelled', 'expired_at' => 'Expired'] as $key => $label) {
                if ($facts[$key] !== null) {
                    $timeline[] = ['event' => $key, 'label' => $label, 'at' => $facts[$key]];
                }
            }
            usort($timeline, fn ($a, $b) => [$a['at'], $a['event']] <=> [$b['at'], $b['event']]);

            return [
                'id' => $record->id, 'status' => $record->status->value, 'message' => $record->message,
                'decline_note' => $record->decline_note, 'responded_by' => $record->responded_by, 'cancelled_by' => $record->cancelled_by,
                'support_name' => DB::table('support_types')->where('id', $record->support_type_id)->value('name'),
                'requester' => ['id' => $requester->id, 'name' => $requesterProfile?->full_name ?: $requester->name, 'role' => $requester->role->value,
                    'location' => $requesterProfile?->location, 'organization' => $requesterProfile?->institution ?? $requesterProfile?->startup_name],
                'mentor' => ['id' => $mentor->id, 'name' => $mentorProfile->full_name, 'role' => $mentor->role->value,
                    'organization' => $mentorProfile->organization, 'job_title' => $mentorProfile->job_title],
                'facts' => $facts, 'timeline' => $timeline,
            ];
        });
    }

    public function browse(User $actor, int $credentialVersion, mixed $status = 'all', mixed $search = '', mixed $page = 1): array
    {
        abort_unless(Auth::id() === $actor->id, 403);

        return DB::transaction(function () use ($actor, $credentialVersion, $status, $search, $page) {
            $this->authorize(User::whereKey($actor->id)->lockForUpdate()->first(['id', 'role', 'status', 'credential_version']), $credentialVersion);
            $state = self::state($status, $search, $page);
            $query = DB::table('mentorship_requests as r')
                ->join('users as u', 'u.id', '=', 'r.requester_id')
                ->join('mentor_profiles as m', 'm.id', '=', 'r.mentor_profile_id')
                ->join('support_types as s', 's.id', '=', 'r.support_type_id')
                ->leftJoin('student_profiles as sp', 'sp.user_id', '=', 'u.id')
                ->leftJoin('startup_profiles as tp', 'tp.user_id', '=', 'u.id')
                ->select(['r.id', 'r.requester_id', 'r.mentor_user_id', 'u.role as requester_role', 'm.full_name as mentor_name', 's.name as support_name', 'r.status', 'r.created_at', 'r.expires_at', 'r.responded_at', 'r.cancelled_at', 'r.expired_at'])
                ->selectRaw('COALESCE(sp.full_name, tp.full_name, u.name) as requester_name');
            if ($state['status'] !== 'all') {
                $query->where('r.status', $state['status']);
            }
            if ($state['search'] !== '') {
                $term = '%'.addcslashes($state['search'], '\\%_').'%';
                $query->where(fn ($q) => $q->whereRaw('COALESCE(sp.full_name, tp.full_name, u.name) ILIKE ?', [$term])->orWhereRaw('m.full_name ILIKE ?', [$term]));
            }
            $rows = $query->orderByDesc('r.created_at')->orderByDesc('r.id')->paginate(20, ['*'], 'page', $state['page']);
            $rows->through(fn ($row) => (array) $row);

            return ['requests' => $rows, 'state' => $state];
        });
    }
}
