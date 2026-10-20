<?php

namespace App\Support;

use App\Models\MentorInvitation;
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
}
