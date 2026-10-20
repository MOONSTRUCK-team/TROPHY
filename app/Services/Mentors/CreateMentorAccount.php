<?php

namespace App\Services\Mentors;

use App\Enums\AccountStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\MentorInvitation;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateMentorAccount
{
    public function __construct(private MentorProfileCompleteness $completeness, private ManageMentorInvitation $invitations) {}

    public function execute(User $actor, #[\SensitiveParameter] array $data, int $credentialVersion): MentorInvitation
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $data = $this->completeness->normalize($data);
        $data['email'] = is_string($data['email'] ?? null) ? strtolower($data['email']) : ($data['email'] ?? null);
        try {
            return DB::transaction(function () use ($actor, $data, $credentialVersion) {
                MentorRecipientLock::acquire(is_string($data['email'] ?? null) ? $data['email'] : '');
                $admin = User::whereKey($actor->id)->lockForUpdate()->first();
                abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
                $rules = $this->completeness->rules();
                unset($rules['public_display_consent'], $rules['consent_version']);
                $validated = Validator::make($data, array_replace($rules, [
                    'full_name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'],
                    'internal_notes' => ['nullable', 'string', 'max:1000'],
                ]))->validate();
                if (User::where('email', $validated['email'])->exists()) {
                    throw $this->existingIdentity();
                }
                $open = MentorInvitation::where('email', $validated['email'])->whereNull('accepted_at')
                    ->whereNull('activated_at')->whereNull('cancelled_at')->orderBy('id')->lockForUpdate()->first();
                if ($open) {
                    throw ValidationException::withMessages(['email' => 'An open invitation or activation already exists (#'.$open->id.'). Open its record to resend or regenerate the link.']);
                }
                $memberships = [];
                foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
                    $ids = array_values(array_unique(array_map('intval', $validated[$field] ?? [])));
                    $choices = DB::table($field)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get();
                    if ($choices->count() !== count($ids) || $choices->contains(fn ($choice) => ! $choice->active)) {
                        throw ValidationException::withMessages([$field => 'Choose active categories.']);
                    }
                    $memberships[$relation] = $ids;
                    unset($validated[$field]);
                }
                // Discard the random secret immediately. Only the mentor can choose a password,
                // through activation; normal authentication rejects Invited accounts.
                $user = new User(['name' => $validated['full_name'], 'email' => $validated['email'], 'password' => bin2hex(random_bytes(64))]);
                $user->role = UserRole::Mentor;
                $user->status = AccountStatus::Invited;
                $user->save();
                $profile = $user->mentorProfile()->make(array_replace(['contact_email' => $user->email],
                    array_intersect_key($validated, array_flip((new MentorProfile)->getFillable()))));
                $profile->joining_path = MentorJoiningPath::AdminCreated->value;
                $profile->authorizing_admin_id = $admin->id;
                $profile->save();
                foreach ($memberships as $relation => $ids) {
                    $profile->$relation()->sync($ids);
                }

                return $this->invitations->issueActivation($admin, $profile, $credentialVersion, $validated['internal_notes'] ?? null);
            });
        } catch (QueryException $exception) {
            // An absent identity cannot be row-locked: the normalized users index arbitrates
            // simultaneous registration/create attempts without converting the winner.
            if ($exception->getCode() === '23505' && (str_contains($exception->getMessage(), 'users_email')
                || str_contains($exception->getMessage(), 'users_normalized_email_unique')
                || str_contains($exception->getMessage(), 'mentor_invitations_open_recipient_unique'))) {
                throw $this->existingIdentity();
            }
            throw $exception;
        }
    }

    private function existingIdentity(): ValidationException
    {
        return ValidationException::withMessages(['email' => 'This email already belongs to an account. Use the existing account or mentor invitation path; creation cannot convert roles or reactivate accounts.']);
    }
}
