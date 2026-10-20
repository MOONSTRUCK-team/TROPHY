<?php

namespace App\Support;

use App\Enums\MentorApprovalStatus;
use App\Enums\UserRole;
use App\Models\MentorInvitation;
use App\Models\User;
use App\Services\Mentors\AcceptMentorInvitation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Cookie;

class MentorInvitationDestination
{
    public const COOKIE = 'mentor_invitation_proof';

    public const SESSION = 'mentor_invitation_id';

    public function remember(Request $request, MentorInvitation $invitation, #[\SensitiveParameter] string $token): Cookie
    {
        $request->session()->put(self::SESSION, $invitation->id);

        // Keep the bearer out of session data, previous URLs, rendered forms and diagnostics.
        // The encrypted HttpOnly cookie survives normal login's session-ID rotation.
        return Cookie::create(self::COOKIE)->withValue(Crypt::encryptString(json_encode([
            'id' => $invitation->id, 'generation' => $invitation->generation, 'token' => $token,
            'until' => min(now()->addHour()->timestamp, $invitation->expires_at->timestamp),
        ], JSON_THROW_ON_ERROR)))->withExpires(min(now()->addHour()->timestamp, $invitation->expires_at->timestamp))
            ->withPath('/')->withSecure($request->isSecure())->withHttpOnly(true)->withSameSite('lax');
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

    public function afterLogin(Request $request): ?string
    {
        $id = $this->validatedId($request);
        if ($id === null) {
            $request->session()->forget(self::SESSION);

            return null;
        }

        return route('mentor-invitations.show', ['id' => $id]);
    }

    public function validatedId(Request $request): ?int
    {
        $id = $request->session()->get(self::SESSION);
        $proof = is_int($id) ? $this->proof($request, $id) : null;
        $invitation = $proof ? MentorInvitation::find($id) : null;
        if (! $proof || ! AcceptMentorInvitation::validCredential($invitation, $proof['token'], $proof['generation'])) {
            return null;
        }
        $target = User::where('email', $invitation->email)->first();
        if (($invitation->target_user_id !== null && $target?->id !== $invitation->target_user_id)
            || ($target && (! $target->isActive() || $target->role !== UserRole::Mentor
                || $target->mentorProfile?->approval_status === MentorApprovalStatus::Rejected))) {
            return null;
        }

        return $id;
    }

    public function forget(Request $request): Cookie
    {
        $request->session()->forget(self::SESSION);

        return Cookie::create(self::COOKIE)->withValue('')->withExpires(1)->withPath('/')->withHttpOnly(true)->withSameSite('lax');
    }
}
