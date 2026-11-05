<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Profiles\ProfileCompleteness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationalReport
{
    public const TABS = ['users' => 'Users', 'mentor-onboarding' => 'Mentor onboarding', 'requests' => 'Requests', 'opportunities' => 'Opportunities', 'admin-activity' => 'Admin activity'];

    public function assertAuthorized(User $actor, int $credentialVersion): void
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $current = User::whereKey($actor->id)->first(['id', 'role', 'status', 'credential_version']);
        abort_unless($current?->isAdministrator() && $current->credential_version === $credentialVersion, 403);
    }

    public function summarize(User $actor, int $credentialVersion, string $tab, ?string $from, ?string $to): array
    {
        $this->assertAuthorized($actor, $credentialVersion);
        $methods = ['users' => 'users', 'mentor-onboarding' => 'mentorOnboarding', 'requests' => 'requests', 'opportunities' => 'opportunities', 'admin-activity' => 'adminActivity'];
        abort_unless(isset($methods[$tab]), 422);
        [$start, $end] = $this->localBounds($from, $to);

        return ['tab' => $tab, 'from' => $from ?: null, 'to' => $to ?: null,
            'date_basis' => match ($tab) {
                'users' => 'Registration date; current account and profile state (Europe/Belgrade)',
                'mentor-onboarding' => 'Account creation date with current joining path/approval state; original invitation issuance date with all later transport attempts (Europe/Belgrade). Activation credentials excluded.',
                'requests' => 'Submission date; current stored outcomes, including responses after the selected period (Europe/Belgrade).',
                'opportunities' => 'Publication cohort: original publication date with current state or retained deletion facts. Upcoming deadlines: independently filtered actual deadline date, currently published only, from today in Europe/Belgrade.',
                'admin-activity' => 'Recorded action date (Europe/Belgrade); immutable events remain counted after target removal.',
            },
            'generated_at' => now()->utc()->toIso8601String(), 'rows' => $this->{$methods[$tab]}($start, $end)];
    }

    private function bounded($query, string $column, ?Carbon $start, ?Carbon $end)
    {
        return $query->when($start, fn ($q) => $q->where($column, '>=', $start))
            ->when($end, fn ($q) => $q->where($column, '<', $end));
    }

    private function row(string $section, string $metric, string $group, int|float|string $value, string $unit): array
    {
        return compact('section', 'metric', 'group', 'value', 'unit');
    }

    private function mentorOnboarding(?Carbon $start, ?Carbon $end): array
    {
        $accounts = $this->bounded(DB::table('mentor_profiles as p')->join('users as u', 'u.id', '=', 'p.user_id'), 'u.created_at', $start, $end)
            ->get(['p.joining_path', 'p.approval_status']);
        $rows = [$this->row('Mentor accounts', 'Total', 'All paths', $accounts->count(), 'accounts')];
        foreach (['self_registration' => 'Self registration', 'invitation' => 'Invitation', 'admin_created' => 'Administrator created'] as $path => $label) {
            $rows[] = $this->row('Current joining path', 'Accounts', $label, $accounts->where('joining_path', $path)->count(), 'accounts');
        }
        foreach (['draft' => 'Draft', 'pending' => 'Pending', 'changes_requested' => 'Changes requested', 'rejected' => 'Rejected', 'approved' => 'Approved'] as $state => $label) {
            $rows[] = $this->row('Current approval state', 'Accounts', $label, $accounts->where('approval_status', $state)->count(), 'accounts');
        }
        $cohort = $this->bounded(DB::table('mentor_invitations')->where('purpose', 'invitation'), 'created_at', $start, $end);
        $invitations = (clone $cohort)->get(['id', 'accepted_at', 'cancelled_at', 'expires_at']);
        $counts = array_fill_keys(['Accepted', 'Cancelled', 'Expired', 'Open'], 0);
        $now = now();
        foreach ($invitations as $invitation) {
            $state = match (true) {
                $invitation->accepted_at !== null => 'Accepted',
                $invitation->cancelled_at !== null => 'Cancelled',
                $now->gte(Carbon::parse($invitation->expires_at)) => 'Expired',
                default => 'Open',
            };
            $counts[$state]++;
        }
        $section = 'Invitations originally issued in period';
        $rows[] = $this->row($section, 'Total', 'All invitations', $invitations->count(), 'invitations');
        foreach ($counts as $state => $count) {
            $rows[] = $this->row($section, 'Current lifecycle', $state, $count, 'invitations');
        }
        $attempts = DB::table('mentor_mail_attempts')->where('event_type', 'invitation')
            ->whereIn('invitation_id', (clone $cohort)->select('id'))->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        foreach (['queued' => 'Queued', 'submitted' => 'Submitted (transport accepted)', 'failed' => 'Failed', 'cancelled' => 'Cancelled'] as $status => $label) {
            $rows[] = $this->row('Attempts for invitations originally issued in period', 'Transport attempts', $label, (int) ($attempts[$status] ?? 0), 'attempts');
        }

        return $rows;
    }

    private function requests(?Carbon $start, ?Carbon $end): array
    {
        $cohort = $this->bounded(DB::table('mentorship_requests as r'), 'r.created_at', $start, $end);
        $outcomes = (clone $cohort)->selectRaw('r.status, count(*) as total')->groupBy('r.status')->pluck('total', 'status');
        $rows = [$this->row('Requests', 'Total', 'All requests', (int) $outcomes->sum(), 'requests')];
        foreach (['pending', 'accepted', 'declined', 'cancelled', 'expired'] as $status) {
            $rows[] = $this->row('Current outcomes', 'Requests', ucfirst($status), (int) ($outcomes[$status] ?? 0), 'requests');
        }
        $response = (clone $cohort)->whereIn('r.status', ['accepted', 'declined'])->whereNotNull('r.responded_at')
            ->selectRaw('count(*) as sample, avg(extract(epoch from (r.responded_at - r.created_at)) / 3600) as hours')->first();
        $rows[] = $this->row('Response time', 'Sample count', 'Accepted/declined with response timestamp', (int) $response->sample, 'responses');
        $rows[] = $this->row('Response time', 'Mean submission to response', 'Accepted/declined with response timestamp', $response->sample ? number_format((float) $response->hours, 1, '.', '') : 'N/A', 'hours');
        $roles = (clone $cohort)->join('users as u', 'u.id', '=', 'r.requester_id')
            ->selectRaw('u.role, count(*) as total')->groupBy('u.role')->pluck('total', 'role');
        foreach (['student' => 'Student', 'startup' => 'Startup'] as $role => $label) {
            $rows[] = $this->row('Requester type', 'Requests', $label, (int) ($roles[$role] ?? 0), 'requests');
        }
        $support = (clone $cohort)->join('support_types as s', 's.id', '=', 'r.support_type_id')
            ->selectRaw('s.id, s.name, count(*) as total')->groupBy('s.id', 's.name')->orderBy('s.name')->orderBy('s.id')->get();
        foreach ($support as $group) {
            $rows[] = $this->row('Stored support choice', 'Requests', $group->name, (int) $group->total, 'requests');
        }
        $expertise = (clone $cohort)->leftJoin('mentor_profile_expertise_area as p', 'p.mentor_profile_id', '=', 'r.mentor_profile_id')
            ->leftJoin('expertise_areas as e', 'e.id', '=', 'p.expertise_area_id')
            ->selectRaw('e.id, e.name, count(distinct r.id) as total')->groupBy('e.id', 'e.name')->orderBy('e.name')->orderBy('e.id')->get();
        foreach ($expertise as $group) {
            $rows[] = $this->row("Requests by mentor's current expertise", 'Distinct requests', $group->name ?? 'No current expertise', (int) $group->total, 'requests');
        }

        return $rows;
    }

    private function opportunities(?Carbon $start, ?Carbon $end): array
    {
        $published = $this->bounded(DB::table('opportunities')->whereNotNull('published_at'), 'published_at', $start, $end)
            ->selectRaw('category, status, count(*) as total')->groupBy('category', 'status')->get();
        // Pick the latest deletion per missing ID before applying publication bounds.
        // Project only aggregate facts from JSON; never hydrate titles or private reasons.
        $deleted = DB::table('admin_action_logs as d')->where('d.target_type', 'opportunity')->where('d.action', 'opportunity_deleted')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('opportunities as o')->whereColumn('o.id', 'd.target_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('admin_action_logs as newer')
                ->whereColumn('newer.target_id', 'd.target_id')->where('newer.target_type', 'opportunity')->where('newer.action', 'opportunity_deleted')
                ->where(fn ($q) => $q->whereColumn('newer.created_at', '>', 'd.created_at')
                    ->orWhere(fn ($q) => $q->whereColumn('newer.created_at', 'd.created_at')->whereColumn('newer.id', '>', 'd.id'))))
            ->whereRaw("d.target_snapshot->>'published_at' is not null")
            ->when($start, fn ($q) => $q->whereRaw("(d.target_snapshot->>'published_at')::timestamptz >= ?", [$start]))
            ->when($end, fn ($q) => $q->whereRaw("(d.target_snapshot->>'published_at')::timestamptz < ?", [$end]))
            ->selectRaw("d.target_snapshot->>'category' as category, 'deleted' as status, count(*) as total")
            ->groupByRaw("d.target_snapshot->>'category'")->get();
        $counts = $published->concat($deleted);
        $rows = [$this->row('Publication cohort', 'Total', 'All categories', (int) $counts->sum('total'), 'opportunities')];
        foreach (['funding' => 'Funding', 'event' => 'Event', 'program' => 'Program'] as $category => $label) {
            $rows[] = $this->row('Publication category', 'Opportunities', $label, (int) $counts->where('category', $category)->sum('total'), 'opportunities');
        }
        foreach (['published', 'archived', 'deleted'] as $state) {
            $rows[] = $this->row('Current publication state', 'Opportunities', ucfirst($state), (int) $counts->where('status', $state)->sum('total'), 'opportunities');
        }
        $today = Carbon::now('Europe/Belgrade')->startOfDay()->utc();
        $lower = $start && $start->gt($today) ? $start : $today;
        $deadlines = $this->bounded(DB::table('opportunities')->where('status', 'published'), 'occurs_at', $lower, $end)
            ->selectRaw("(occurs_at at time zone 'Europe/Belgrade')::date as day, category, count(*) as total")
            ->groupByRaw("(occurs_at at time zone 'Europe/Belgrade')::date, category")->orderBy('day')->orderBy('category')->get();
        foreach ($deadlines as $deadline) {
            $rows[] = $this->row('Upcoming deadlines', $deadline->day, ucfirst($deadline->category), (int) $deadline->total, 'opportunities');
        }

        return $rows;
    }

    private function adminActivity(?Carbon $start, ?Carbon $end): array
    {
        $actions = $this->bounded(DB::table('admin_action_logs'), 'created_at', $start, $end)
            ->selectRaw('action, count(*) as total')->groupBy('action')->orderBy('action')->get();
        $groups = array_fill_keys(['Approvals', 'Invitation/activation management', 'Invitation acceptance', 'Deactivation', 'Opportunity actions', 'Other recorded actions'], []);
        $management = [];
        foreach (['invitation', 'activation'] as $purpose) {
            foreach (['issued', 'resent', 'regenerated', 'cancelled'] as $action) {
                $management[] = 'mentor_'.$purpose.'_'.$action;
            }
        }
        foreach ($actions as $action) {
            $group = match (true) {
                in_array($action->action, ['mentor_approved', 'mentor_invitation_approved', 'mentor_activation_approved'], true) => 'Approvals',
                in_array($action->action, $management, true) => 'Invitation/activation management',
                $action->action === 'mentor_invitation_accepted' => 'Invitation acceptance',
                $action->action === 'account_deactivated' => 'Deactivation',
                str_starts_with($action->action, 'opportunity_') => 'Opportunity actions',
                default => 'Other recorded actions',
            };
            $groups[$group][] = $action;
        }
        $rows = [$this->row('Administrative activity', 'Total', 'All recorded actions', (int) $actions->sum('total'), 'events')];
        foreach ($groups as $group => $items) {
            $rows[] = $this->row('Administrative activity', 'Events', $group, (int) array_sum(array_column($items, 'total')), 'events');
            foreach ($items as $item) {
                $rows[] = $this->row($group, 'Events', $item->action, (int) $item->total, 'events');
            }
        }

        return $rows;
    }

    private function localBounds(?string $from, ?string $to): array
    {
        foreach (['from' => $from, 'to' => $to] as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $parts = explode('-', $value);
            if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) || (int) $parts[0] < 1900
                || ! checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) $parts[0])) {
                throw ValidationException::withMessages([$field => 'Choose a valid date between 1900 and 9999.']);
            }
        }
        if ($from && $to && $from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        return [$from ? Carbon::parse($from, 'Europe/Belgrade')->startOfDay()->utc() : null,
            $to ? Carbon::parse($to, 'Europe/Belgrade')->startOfDay()->addDay()->utc() : null];
    }

    private function users(?Carbon $start, ?Carbon $end): array
    {
        $roles = ['student' => 'Student', 'startup' => 'Startup', 'mentor' => 'Mentor', 'administrator' => 'Administrator'];
        $counts = array_fill_keys(array_keys($roles), ['registered' => 0, 'enabled' => 0, 'complete' => 0, 'incomplete' => 0, 'na' => 0]);
        $months = [];
        User::query()->select(['id', 'role', 'status', 'created_at'])
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<', $end))
            ->chunkById(200, function ($users) use (&$counts, &$months) {
                foreach (['student' => 'studentProfile', 'startup' => 'startupProfile', 'mentor' => 'mentorProfile'] as $role => $relation) {
                    $users->filter(fn ($user) => $user->role->value === $role)->load([$relation => function ($q) use ($role) {
                        $service = $role === 'mentor' ? app(MentorProfileCompleteness::class) : app(ProfileCompleteness::class);
                        $fields = $role === 'mentor' ? array_keys($service->rules(true)) : $service->storageFields($role === 'startup');
                        if ($role === 'startup') {
                            $q->with('industryDomains');
                        }
                        $q->select(array_unique(['id', 'user_id', ...$fields]));
                    }]);
                }
                foreach ($users as $user) {
                    $role = $user->role->value;
                    $enabled = $user->status->value === 'active' ? 1 : 0;
                    $counts[$role]['registered']++;
                    $counts[$role]['enabled'] += $enabled;
                    $month = $user->created_at->setTimezone('Europe/Belgrade')->format('Y-m');
                    $months[$month] ??= ['registered' => 0, 'enabled' => 0];
                    $months[$month]['registered']++;
                    $months[$month]['enabled'] += $enabled;
                    if ($role === 'administrator') {
                        $counts[$role]['na']++;

                        continue;
                    }
                    $profile = $user->{$role.'Profile'};
                    $complete = $profile && ($role === 'mentor' ? app(MentorProfileCompleteness::class) : app(ProfileCompleteness::class))->isComplete($profile);
                    $counts[$role][$complete ? 'complete' : 'incomplete']++;
                }
            });
        $rows = [];
        $add = function ($section, $metric, $group, $value) use (&$rows) {
            $rows[] = compact('section', 'metric', 'group', 'value') + ['unit' => 'accounts'];
        };
        $add('Accounts', 'Registered', 'All roles', array_sum(array_column($counts, 'registered')));
        $add('Accounts', 'Currently enabled', 'All roles', array_sum(array_column($counts, 'enabled')));
        foreach ($roles as $role => $label) {
            $add('Accounts by role', 'Registered', $label, $counts[$role]['registered']);
            $add('Accounts by role', 'Currently enabled', $label, $counts[$role]['enabled']);
            foreach (['complete' => 'Complete', 'incomplete' => 'Incomplete', 'na' => 'N/A'] as $key => $metric) {
                $add('Current profile completeness', $metric, $label, $counts[$role][$key]);
            }
        }
        ksort($months);
        foreach ($months as $month => $count) {
            $add('Registration cohorts with current state', 'Registered', $month, $count['registered']);
            $add('Registration cohorts with current state', 'Currently enabled', $month, $count['enabled']);
        }

        return $rows;
    }
}
