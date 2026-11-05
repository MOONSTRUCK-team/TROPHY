<?php

namespace App\Http\Controllers\Auth;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Http\Controllers\Controller;
use App\Models\AccountMailAttempt;
use App\Models\User;
use App\Services\Accounts\AccountMailDelivery;
use App\Services\Mentors\SaveMentorProfile;
use App\Support\SafeAccountDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerificationController extends Controller
{
    public function notice(Request $request)
    {
        return view('auth.verify-email', ['attempt' => AccountMailAttempt::where('user_id', $request->user()->id)->where('kind', 'verification')->latest()->first()]);
    }

    public function verify(Request $request, string $id, string $hash, SafeAccountDestination $destination)
    {
        DB::transaction(function () use ($request, $id, $hash) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless((string) $user->id === $id && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }
        });

        $user = $request->user()->fresh();
        $profile = $user->mentorProfile;
        if ($profile?->joining_path === MentorJoiningPath::SelfRegistration->value
            && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::ChangesRequested], true)) {
            app(SaveMentorProfile::class)->execute($user, [], (int) $request->session()->get('credential_version'));
        }

        return redirect($destination->afterLogin($request) ?? route('verification.notice'))->with('status', 'Your email is confirmed.');
    }

    public function resend(Request $request, AccountMailDelivery $delivery)
    {
        try {
            $delivery->verification($request->user());
        } catch (\Throwable) {
            return redirect()->route('verification.notice')->with('status', 'Confirmation could not be queued. Please try again.');
        }

        return redirect()->route('verification.notice')->with('status', 'Confirmation requested. Check the status below.');
    }
}
