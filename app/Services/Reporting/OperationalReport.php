<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Profiles\ProfileCompleteness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class OperationalReport
{
    public function assertAuthorized(User $actor, int $credentialVersion): void
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $current = User::whereKey($actor->id)->first(['id', 'role', 'status', 'credential_version']);
        abort_unless($current?->isAdministrator() && $current->credential_version === $credentialVersion, 403);
    }

    public function summarize(User $actor, int $credentialVersion, string $tab, ?string $from, ?string $to): array
    {
        $this->assertAuthorized($actor, $credentialVersion);
        $methods = ['users' => 'users'];
        abort_unless(isset($methods[$tab]), 422);
        [$start, $end] = $this->localBounds($from, $to);

        return ['tab' => $tab, 'from' => $from ?: null, 'to' => $to ?: null,
            'date_basis' => 'Registration date; current account and profile state (Europe/Belgrade)',
            'generated_at' => now()->utc()->toIso8601String(), 'rows' => $this->{$methods[$tab]}($start, $end)];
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
