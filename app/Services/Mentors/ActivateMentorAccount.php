<?php

namespace App\Services\Mentors;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use App\Services\Accounts\CredentialRevocation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class ActivateMentorAccount
{
    public function execute(int $invitationId, #[\SensitiveParameter] string $token, int $generation, ?User $actor = null, ?int $credentialVersion = null, #[\SensitiveParameter] array $data = []): MentorProfile
    {
        abort_unless($actor?->id === Auth::id(), 410);

        return DB::transaction(function () use ($invitationId, $token, $generation, $actor, $credentialVersion, $data) {
            $identity = MentorInvitation::find($invitationId);
            abort_unless(ManageMentorInvitation::validActivationCredential($identity, $token, $generation), 410);
            // Same global order as Save/lifecycle: sorted users, profile, credential, attempts.
            $users = User::where(fn ($query) => $query->where('email', $identity->email)
                ->orWhereIn('id', array_filter([$identity->target_user_id, $identity->authorizing_admin_id, $actor?->id])))
                ->orderBy('id')->lockForUpdate()->get();
            $recipient = $users->firstWhere('email', $identity->email);
            abort_unless($recipient && (! $actor || ($actor->id === $recipient->id
                && $credentialVersion === $recipient->credential_version)), 410);
            $profile = MentorProfile::where('user_id', $recipient->id)->lockForUpdate()->first();
            $current = MentorInvitation::whereKey($invitationId)->lockForUpdate()->first();
            abort_unless(ManageMentorInvitation::validActivationCredential($current, $token, $generation)
                && $recipient->id === $current->target_user_id && $recipient->email === $current->email
                && $recipient->role === UserRole::Mentor && $recipient->status === AccountStatus::Invited
                && $profile && $profile->id === $current->mentor_profile_id
                && $profile->joining_path === MentorJoiningPath::AdminCreated->value
                && $profile->authorizing_admin_id === $current->authorizing_admin_id
                && $profile->approval_status === MentorApprovalStatus::Draft, 410);
            $attempt = MentorMailAttempt::where('invitation_id', $current->id)->where('event_type', 'activation')
                ->where('generation', $generation)->where('recipient', $current->email)->lockForUpdate()->first();
            // A credential change invalidates the emailed generation, even if transport failed.
            abort_unless($attempt && $attempt->user_id === $recipient->id
                && $attempt->mentor_profile_id === $profile->id
                && $attempt->credential_version === $recipient->credential_version, 410);
            Validator::make($data, ['password' => ['required', 'confirmed', Password::min(12), new BcryptPasswordLength],
                'privacy' => ['required', 'accepted']])->validate();

            $recipient->password = $data['password'];
            $recipient->status = AccountStatus::Active;
            $recipient->email_verified_at = now();
            $recipient->privacy_accepted_at = now();
            $recipient->privacy_terms_version = config('legal.version');
            app(CredentialRevocation::class)->revoke($recipient);
            $current->forceFill(['activated_at' => now()])->save();
            AdminActionLog::create([
                'actor_id' => $current->authorizing_admin_id, 'performed_by' => $recipient->id,
                'target_user_id' => $recipient->id, 'invitation_id' => $current->id,
                'action' => 'mentor_activation_completed', 'created_at' => now(),
                'issuance_id' => AdminActionLog::where('invitation_id', $current->id)->where('action', 'mentor_activation_issued')->value('id'),
            ]);
            MentorMailAttempt::where('invitation_id', $current->id)->where('status', 'queued')
                ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return $profile->setRelation('user', $recipient);
        });
    }
}
