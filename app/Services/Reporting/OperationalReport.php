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
    public const TABS = ['users' => 'Users', 'mentor-onboarding' => 'Mentor onboarding'];

    public function assertAuthorized(User $actor, int $credentialVersion): void
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $current = User::whereKey($actor->id)->first(['id', 'role', 'status', 'credential_version']);
        abort_unless($current?->isAdministrator() && $current->credential_version === $credentialVersion, 403);
    }

    public function summarize(User $actor, int $credentialVersion, string $tab, ?string $from, ?string $to): array
    {
        $this->assertAuthorized($actor, $credentialVersion);
        $methods = ['users' => 'users', 'mentor-onboarding' => 'mentorOnboarding'];
        abort_unless(isset($methods[$tab]), 422);
        [$start, $end] = $this->localBounds($from, $to);

        return ['tab' => $tab, 'from' => $from ?: null, 'to' => $to ?: null,
            'date_basis' => $tab === 'users'
                ? 'Registration date; current account and profile state (Europe/Belgrade)'
                : 'Account creation date with current joining path/approval state; original invitation issuance date with all later transport attempts (Europe/Belgrade). Activation credentials excluded.',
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
            $state = $invitation->accepted_at ? 'Accepted' : ($invitation->cancelled_at ? 'Cancelled' : ($now->gte(Carbon::parse($invitation->expires_at)) ? 'Expired' : 'Open'));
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
                        $fields = array_keys($role === 'mentor' ? $service->rules(true) : $service->rules($role === 'startup', true));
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
