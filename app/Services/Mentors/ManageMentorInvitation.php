<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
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

    public function issue(User $actor, string $email, string $fullName, int $credentialVersion, ?string $note = null): MentorInvitation
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $email = strtolower(trim($email));
        $fullName = trim($fullName);
        $note = $note !== null ? trim($note) : null;
        try {
            return DB::transaction(function () use ($actor, $email, $fullName, $credentialVersion, $note) {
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

    private function duplicate(?int $id): ValidationException
    {
        return ValidationException::withMessages(['email' => 'An open invitation already exists'.($id ? ' (#'.$id.')' : '').'. Use its explicit resend action instead of issuing another invitation.']);
    }
}
