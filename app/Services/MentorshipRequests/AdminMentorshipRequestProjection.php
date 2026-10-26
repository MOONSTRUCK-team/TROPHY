<?php

namespace App\Services\MentorshipRequests;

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
                ->selectRaw("COALESCE(sp.full_name, tp.full_name, u.name) as requester_name");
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
