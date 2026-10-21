<?php

namespace App\Support;

use App\Models\MentorProfile;
use App\Services\Mentors\MentorPublication;
use App\Services\Profiles\RequestEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class SafeAccountDestination
{
    public function capture(Request $request): void
    {
        $id = $request->input('mentor', $request->route('mentor'));
        if (is_scalar($id) && preg_match('/^[1-9][0-9]{0,8}$/', (string) $id)) {
            $request->session()->put('selected_mentor_id', (int) $id);
        }
    }

    public function afterProfile(Request $request): string
    {
        return $this->afterLogin($request) ?? route('mentors.index');
    }

    public function afterLogin(Request $request): ?string
    {
        $id = $request->session()->get('selected_mentor_id');
        if (! is_int($id) || ! Route::has('mentors.show')) {
            return null;
        }
        $user = $request->user()?->fresh();
        if (! $user?->isRequester()) {
            $request->session()->forget('selected_mentor_id');

            return null;
        }
        abort_unless($user->isActive() && $user->credential_version === (int) $request->session()->get('credential_version'), 403);
        $profile = MentorProfile::find($id);
        if (! $profile || ! app(MentorPublication::class)->isPublic($profile)) {
            $request->session()->forget('selected_mentor_id');

            return route('mentors.index');
        }
        if (! $user->hasVerifiedEmail()) {
            return route('verification.notice');
        }
        if (! app(RequestEligibility::class)->allows($user)) {
            return route('account.profile');
        }
        $request->session()->forget('selected_mentor_id');

        return route('mentors.show', ['mentor' => $id]);
    }
}
