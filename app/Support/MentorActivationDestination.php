<?php

namespace App\Support;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\User;
use App\Services\Mentors\ManageMentorInvitation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Cookie;

class MentorActivationDestination
{
    public const COOKIE = 'mentor_activation_proof';

    public const SESSION = 'mentor_activation_id';

    public function remember(Request $request, MentorInvitation $invitation, #[\SensitiveParameter] string $token): Cookie
    {
        $request->session()->put(self::SESSION, $invitation->id);
        $until = min(now()->addHour()->timestamp, $invitation->expires_at->timestamp);

        return Cookie::create(self::COOKIE)->withValue(Crypt::encryptString(json_encode([
            'id' => $invitation->id, 'generation' => $invitation->generation, 'token' => $token, 'until' => $until,
        ], JSON_THROW_ON_ERROR)))->withExpires($until)->withPath('/')->withSecure($request->isSecure())
            ->withHttpOnly(true)->withSameSite('lax');
    }

    public function proof(Request $request, int $id): ?array
    {
        if ($request->session()->get(self::SESSION) !== $id || ! is_string($request->cookie(self::COOKIE))) {
            return null;
        }
        try {
            $proof = json_decode(Crypt::decryptString($request->cookie(self::COOKIE)), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }
        if (! is_array($proof) || ($proof['id'] ?? null) !== $id || ! is_int($proof['until'] ?? null)
            || $proof['until'] <= now()->timestamp || ! is_string($proof['token'] ?? null) || ! is_int($proof['generation'] ?? null)) {
            return null;
        }

        return $proof;
    }

    public function forget(Request $request): Cookie
    {
        $request->session()->forget(self::SESSION);

        return Cookie::create(self::COOKIE)->withValue('')->withExpires(1)->withPath('/')->withHttpOnly(true)->withSameSite('lax');
    }

    public function validatedId(Request $request): ?int
    {
        $id = $request->session()->get(self::SESSION);
        $proof = is_int($id) ? $this->proof($request, $id) : null;
        $activation = $proof ? MentorInvitation::find($id) : null;
        if (! $proof || ! ManageMentorInvitation::validActivationCredential($activation, $proof['token'], $proof['generation'])) {
            return null;
        }
        $target = User::where('email', $activation->email)->first();
        $profile = $target?->mentorProfile;
        if (! $target || $target->id !== $activation->target_user_id || $target->role !== UserRole::Mentor
            || $target->status !== AccountStatus::Invited || ! $profile || $profile->id !== $activation->mentor_profile_id
            || $profile->joining_path !== MentorJoiningPath::AdminCreated->value
            || $profile->authorizing_admin_id !== $activation->authorizing_admin_id
            || $profile->approval_status !== MentorApprovalStatus::Draft
            || ! MentorMailAttempt::where('invitation_id', $id)->where('event_type', 'activation')
                ->where('generation', $activation->generation)->where('recipient', $activation->email)
                ->where('user_id', $target->id)->where('mentor_profile_id', $profile->id)
                ->where('credential_version', $target->credential_version)->exists()) {
            return null;
        }

        return $id;
    }
}
