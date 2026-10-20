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
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageMentorInvitation
{
    public function __construct(private MentorMailDelivery $mail) {}

    public function issueActivation(User $actor, MentorProfile $profile, int $credentialVersion, ?string $note = null): MentorInvitation
    {
        abort_unless(Auth::id() === $actor->id, 403);

        return DB::transaction(function () use ($actor, $profile, $credentialVersion, $note) {
            $users = User::whereIn('id', [$actor->id, $profile->user_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            $target = $users->get($profile->user_id);
            abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
            $current = MentorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            abort_unless($target?->role === UserRole::Mentor && $target->status === AccountStatus::Invited
                && $current->user_id === $target->id && $current->joining_path === MentorJoiningPath::AdminCreated->value
                && $current->authorizing_admin_id === $admin->id && $current->approval_status === MentorApprovalStatus::Draft, 422);
            Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:1000']])->validate();
            if (MentorInvitation::where('email', $target->email)->where('purpose', 'activation')->exists()) {
                throw ValidationException::withMessages(['email' => 'An activation already exists. Open its record to regenerate the link.']);
            }
            $token = bin2hex(random_bytes(32));
            $issuedAt = now();
            $invitation = new MentorInvitation;
            $invitation->forceFill([
                'purpose' => 'activation', 'email' => $target->email, 'full_name' => $current->full_name,
                'internal_notes' => $note, 'authorizing_admin_id' => $admin->id,
                'target_user_id' => $target->id, 'mentor_profile_id' => $current->id,
                'token_hash' => hash('sha256', $token), 'generation' => 1,
                'created_at' => $issuedAt, 'expires_at' => $issuedAt->copy()->addDays(14),
            ])->save();
            $audit = AdminActionLog::create([
                'actor_id' => $admin->id, 'performed_by' => $admin->id, 'target_user_id' => $target->id,
                'invitation_id' => $invitation->id, 'action' => 'mentor_activation_issued',
                'note' => $note, 'created_at' => $issuedAt,
            ]);
            $this->mail->activation($invitation, $audit, $token);

            return $invitation;
        });
    }

    public static function validActivationCredential(?MentorInvitation $invitation, #[\SensitiveParameter] mixed $token, mixed $generation): bool
    {
        return $invitation && $invitation->purpose === 'activation'
            && ! $invitation->accepted_at && ! $invitation->activated_at && ! $invitation->cancelled_at
            && $invitation->expires_at->gt(now()) && is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token)
            && (is_string($generation) || is_int($generation)) && preg_match('/\A[1-9][0-9]{0,8}\z/', (string) $generation)
            && (int) $generation === $invitation->generation && hash_equals($invitation->token_hash, hash('sha256', $token));
    }

    public function issue(User $actor, string $email, string $fullName, int $credentialVersion, ?string $note = null): MentorInvitation
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $email = strtolower(trim($email));
        $fullName = trim($fullName);
        $note = $note !== null ? trim($note) : null;
        try {
            return DB::transaction(function () use ($actor, $email, $fullName, $credentialVersion, $note) {
                MentorRecipientLock::acquire($email);
                // Match review/Save lock order: all participating users, then profile, invitation, attempt.
                $users = User::where(fn ($query) => $query->whereKey($actor->id)->orWhere('email', $email))
                    ->orderBy('id')->lockForUpdate()->get();
                $admin = $users->firstWhere('id', $actor->id);
                abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
                Validator::make(['email' => $email, 'full_name' => $fullName, 'note' => $note], [
                    'email' => ['required', 'email', 'max:255'], 'full_name' => ['required', 'string', 'max:255'],
                    'note' => ['nullable', 'string', 'max:1000'],
                ])->validate();
                $target = $users->firstWhere('email', $email);
                if ($target && (! $target->isActive() || $target->role !== UserRole::Mentor)) {
                    if ($target->status === AccountStatus::Invited && $target->role === UserRole::Mentor) {
                        $activationId = MentorInvitation::where('email', $email)->where('purpose', 'activation')
                            ->whereNull('accepted_at')->whereNull('activated_at')->whereNull('cancelled_at')->value('id');
                        if ($activationId) {
                            throw ValidationException::withMessages(['email' => 'An activation already exists (#'.$activationId.'). Open its record to resend or regenerate the link.']);
                        }
                    }
                    throw ValidationException::withMessages(['email' => 'This email belongs to an inactive or non-mentor account. Invitations cannot change its role or reactivate it.']);
                }
                $profile = $target ? MentorProfile::where('user_id', $target->id)->lockForUpdate()->first() : null;
                if ($profile?->approval_status === MentorApprovalStatus::Rejected) {
                    throw ValidationException::withMessages(['email' => 'Reopen review for this rejected mentor before sending an invitation.']);
                }
                $existing = MentorInvitation::where('email', $email)->where('purpose', 'invitation')
                    ->whereNull('accepted_at')->whereNull('activated_at')->whereNull('cancelled_at')->lockForUpdate()->first();
                if ($existing) {
                    throw $this->duplicate($existing->id);
                }
                $token = bin2hex(random_bytes(32));
                $issuedAt = now();
                $invitation = new MentorInvitation;
                $invitation->forceFill([
                    'purpose' => 'invitation', 'email' => $email, 'full_name' => $fullName,
                    'internal_notes' => $note ?: null, 'authorizing_admin_id' => $admin->id,
                    'target_user_id' => $target?->id, 'mentor_profile_id' => $profile?->id,
                    'token_hash' => hash('sha256', $token), 'generation' => 1,
                    'created_at' => $issuedAt, 'expires_at' => $issuedAt->copy()->addDays(14),
                ])->save();
                $audit = AdminActionLog::create([
                    'actor_id' => $admin->id, 'performed_by' => $admin->id, 'target_user_id' => $target?->id,
                    'invitation_id' => $invitation->id, 'action' => 'mentor_invitation_issued',
                    'note' => $note ?: null, 'created_at' => $issuedAt,
                ]);
                $this->mail->invitation($invitation, $audit, $token);

                return $invitation;
            });
        } catch (QueryException $exception) {
            // Two admins can race on a previously absent recipient. The partial unique index wins.
            if ($exception->getCode() !== '23505' || ! str_contains($exception->getMessage(), 'mentor_invitations_open_recipient_unique')) {
                throw $exception;
            }
            $id = MentorInvitation::where('email', $email)->where('purpose', 'invitation')
                ->whereNull('accepted_at')->whereNull('activated_at')->whereNull('cancelled_at')->value('id');
            throw $this->duplicate($id);
        }
    }

    public function regenerate(User $actor, MentorInvitation $invitation, int $expectedGeneration, int $credentialVersion, bool $confirmed = false): MentorInvitation
    {
        return $this->change($actor, $invitation, $expectedGeneration, $credentialVersion, $confirmed, 'regenerated');
    }

    public function resend(User $actor, MentorInvitation $invitation, int $expectedGeneration, int $credentialVersion, bool $confirmed = false): MentorInvitation
    {
        return $this->change($actor, $invitation, $expectedGeneration, $credentialVersion, $confirmed, 'resent');
    }

    public function cancel(User $actor, MentorInvitation $invitation, int $expectedGeneration, int $credentialVersion, bool $confirmed = false): MentorInvitation
    {
        return $this->change($actor, $invitation, $expectedGeneration, $credentialVersion, $confirmed, 'cancelled');
    }

    private function change(User $actor, MentorInvitation $invitation, int $expectedGeneration, int $credentialVersion, bool $confirmed, string $action): MentorInvitation
    {
        abort_unless(Auth::id() === $actor->id, 403);

        return DB::transaction(function () use ($actor, $invitation, $expectedGeneration, $credentialVersion, $confirmed, $action) {
            $identity = MentorInvitation::findOrFail($invitation->id);
            $users = User::where(fn ($query) => $query->where('email', $identity->email)
                ->orWhereIn('id', array_filter([$actor->id, $identity->authorizing_admin_id, $identity->target_user_id])))
                ->orderBy('id')->lockForUpdate()->get();
            $admin = $users->firstWhere('id', $actor->id);
            abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
            $target = $users->firstWhere('email', $identity->email);
            $profile = $target ? MentorProfile::where('user_id', $target->id)->lockForUpdate()->first() : null;
            $current = MentorInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! $confirmed || ! in_array($current->purpose, ['invitation', 'activation'], true) || $current->generation !== $expectedGeneration
                || $current->accepted_at || $current->activated_at || $current->cancelled_at) {
                throw ValidationException::withMessages(['invitation' => 'This invitation changed or is already complete. Reload it and explicitly confirm the action.']);
            }
            $activation = $current->purpose === 'activation';
            if (! AdminActionLog::where('invitation_id', $current->id)
                ->where('action', 'mentor_'.$current->purpose.'_issued')
                ->where('actor_id', $current->authorizing_admin_id)->exists()) {
                throw ValidationException::withMessages(['invitation' => 'This credential does not match its original issuance. Reload the record.']);
            }
            if ($action !== 'cancelled' && (($current->target_user_id !== null && $target?->id !== $current->target_user_id)
                || ($current->mentor_profile_id !== null && $profile?->id !== $current->mentor_profile_id)
                || ($activation && (! $target || ! $profile || $target->status !== AccountStatus::Invited
                    || $profile->joining_path !== MentorJoiningPath::AdminCreated->value
                    || $profile->authorizing_admin_id !== $current->authorizing_admin_id
                    || $profile->approval_status !== MentorApprovalStatus::Draft))
                || ($target && ($target->role !== UserRole::Mentor || (! $activation && ! $target->isActive())
                    || $profile?->approval_status === MentorApprovalStatus::Rejected)))) {
                throw ValidationException::withMessages(['invitation' => 'This recipient is unavailable. Reopen a rejected mentor explicitly; invitations cannot change roles or reactivate accounts.']);
            }
            MentorMailAttempt::where('invitation_id', $current->id)->where('status', 'queued')
                ->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            if ($action === 'cancelled') {
                $current->forceFill(['cancelled_at' => now()])->save();
            } else {
                $token = bin2hex(random_bytes(32));
                $current->forceFill(['token_hash' => hash('sha256', $token), 'generation' => $current->generation + 1,
                    'target_user_id' => $target?->id, 'mentor_profile_id' => $profile?->id,
                    'expires_at' => now()->addDays(14)])->save();
            }
            $audit = AdminActionLog::create([
                'actor_id' => $admin->id, 'performed_by' => $admin->id, 'target_user_id' => $current->target_user_id,
                'invitation_id' => $current->id, 'action' => 'mentor_'.$current->purpose.'_'.$action, 'created_at' => now(),
                'issuance_id' => AdminActionLog::where('invitation_id', $current->id)->where('action', 'mentor_'.$current->purpose.'_issued')->value('id'),
            ]);
            if ($action !== 'cancelled') {
                $activation ? $this->mail->activation($current, $audit, $token) : $this->mail->invitation($current, $audit, $token);
            }

            return $current;
        });
    }

    private function duplicate(?int $id): ValidationException
    {
        return ValidationException::withMessages(['email' => 'An open invitation already exists'.($id ? ' (#'.$id.')' : '').'. Use its explicit resend action instead of issuing another invitation.']);
    }
}
