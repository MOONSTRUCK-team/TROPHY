<?php

namespace App\Services\Mentors;

use App\Actions\Accounts\RegisterAccount;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AcceptMentorInvitation
{
    public static function validCredential(?MentorInvitation $invitation, #[\SensitiveParameter] mixed $token, mixed $generation): bool
    {
        return $invitation && $invitation->purpose === 'invitation'
            && ! $invitation->accepted_at && ! $invitation->activated_at && ! $invitation->cancelled_at
            && $invitation->expires_at->gt(now()) && is_string($token)
            && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1
            && (is_int($generation) || is_string($generation)) && (string) $generation === (string) $invitation->generation
            && hash_equals($invitation->token_hash, hash('sha256', $token));
    }

    public function execute(int $invitationId, #[\SensitiveParameter] string $token, int $generation, ?User $actor = null, ?int $credentialVersion = null, #[\SensitiveParameter] array $data = []): MentorProfile
    {
        abort_unless($actor?->id === Auth::id(), 410);
        try {
            return DB::transaction(function () use ($invitationId, $token, $generation, $actor, $credentialVersion, $data) {
                $identity = MentorInvitation::find($invitationId);
                abort_unless(self::validCredential($identity, $token, $generation), 410);
                // Sorted users precede profile, invitation and attempts everywhere. For a
                // previously absent identity the unique email index arbitrates registration.
                $users = User::where(fn ($query) => $query->where('email', $identity->email)
                    ->orWhereIn('id', array_filter([$identity->authorizing_admin_id, $identity->target_user_id, $actor?->id])))
                    ->orderBy('id')->lockForUpdate()->get();
                $recipient = $users->firstWhere('email', $identity->email);
                $newRecipient = $recipient === null;
                if ($recipient) {
                    abort_unless($actor && Auth::id() === $actor->id && $actor->id === $recipient->id
                        && $recipient->isActive() && $recipient->role === UserRole::Mentor
                        && $credentialVersion === $recipient->credential_version, 410);
                } else {
                    abort_if($actor || $identity->target_user_id !== null, 410);
                    Validator::make($data, ['password' => ['required', 'confirmed', Password::min(12), new BcryptPasswordLength],
                        'privacy' => ['required', 'accepted']])->validate();
                    $recipient = app(RegisterAccount::class)->execute([
                        'role' => 'mentor', 'email' => $identity->email, 'password' => $data['password'],
                    ]);
                    $recipient->name = $identity->full_name;
                }
                $profile = MentorProfile::where('user_id', $recipient->id)->lockForUpdate()->first();
                if (! $profile) {
                    $profile = $recipient->mentorProfile()->create(['contact_email' => $recipient->email]);
                }
                $current = MentorInvitation::whereKey($invitationId)->lockForUpdate()->first();
                abort_unless(self::validCredential($current, $token, $generation)
                    && $current->email === $recipient->email && $recipient->isActive() && $recipient->role === UserRole::Mentor
                    && ($current->target_user_id === null || $current->target_user_id === $recipient->id)
                    && ($current->mentor_profile_id === null || $current->mentor_profile_id === $profile->id)
                    && $profile->approval_status !== MentorApprovalStatus::Rejected, 410);

                // Only redemption proves possession of the immutable recipient's credential.
                if (! $recipient->hasVerifiedEmail()) {
                    $recipient->email_verified_at = now();
                }
                if ($recipient->isDirty()) {
                    $recipient->save();
                }
                if ($profile->approval_status !== MentorApprovalStatus::Approved) {
                    if ($newRecipient) {
                        $profile->full_name = $current->full_name;
                    }
                    $profile->forceFill(['joining_path' => MentorJoiningPath::Invitation->value,
                        'authorizing_admin_id' => $current->authorizing_admin_id,
                        'content_version' => $profile->content_version + 1])->save();
                }
                $current->forceFill(['target_user_id' => $recipient->id, 'mentor_profile_id' => $profile->id,
                    'accepted_at' => now()])->save();
                AdminActionLog::create([
                    'actor_id' => $current->authorizing_admin_id, 'performed_by' => $recipient->id,
                    'target_user_id' => $recipient->id, 'invitation_id' => $current->id,
                    'action' => 'mentor_invitation_accepted', 'created_at' => now(),
                    'issuance_id' => AdminActionLog::where('invitation_id', $current->id)->where('action', 'mentor_invitation_issued')->value('id'),
                ]);
                MentorMailAttempt::where('invitation_id', $current->id)->where('status', 'queued')
                    ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                return $profile->setRelation('user', $recipient);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }
            // A concurrent normal registration never becomes implicit authenticated acceptance.
            abort(410);
        } catch (ValidationException $exception) {
            // RegisterAccount's normalized uniqueness error is a safe credential denial.
            if (isset($exception->errors()['email'])) {
                abort(410);
            }
            throw $exception;
        }
    }
}
