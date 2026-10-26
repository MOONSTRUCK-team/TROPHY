<?php

namespace App\Services\Opportunities;

use App\Enums\OpportunityStatus;
use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OpportunityLifecycle
{
    public const STALE_MESSAGE = 'This opportunity changed. Reload it and try again.';

    public function saveDraft(User $actor, array $data, int $credentialVersion, ?Opportunity $opportunity = null, ?int $expectedVersion = null, ?string $note = null): Opportunity
    {
        return DB::transaction(function () use ($actor, $data, $credentialVersion, $opportunity, $expectedVersion, $note) {
            $admin = $this->administrator($actor, $credentialVersion);
            $current = $opportunity ? $this->current($opportunity, $expectedVersion, OpportunityStatus::Draft) : new Opportunity;
            $fields = $this->fields($data);
            $note = $this->note($note);
            $new = ! $current->exists;
            $current->fill($fields)->forceFill($new ? ['created_by' => $admin->id] : ['content_version' => $current->content_version + 1])->save();
            $this->activity($admin, $current, $new ? 'opportunity_created' : 'opportunity_draft_saved', $note);

            return $current;
        });
    }

    public function publish(User $actor, Opportunity $opportunity, int $expectedVersion, int $credentialVersion, ?string $note = null): Opportunity
    {
        return DB::transaction(function () use ($actor, $opportunity, $expectedVersion, $credentialVersion, $note) {
            $admin = $this->administrator($actor, $credentialVersion);
            $current = $this->current($opportunity, $expectedVersion, OpportunityStatus::Draft);
            $this->fields($current->only($current->getFillable()));
            $note = $this->note($note);
            $current->forceFill(['status' => OpportunityStatus::Published, 'published_at' => now(), 'content_version' => $current->content_version + 1])->save();
            $this->activity($admin, $current, 'opportunity_published', $note);

            return $current;
        });
    }

    public function savePublished(User $actor, Opportunity $opportunity, array $data, int $expectedVersion, int $credentialVersion, ?string $note = null): Opportunity
    {
        return DB::transaction(function () use ($actor, $opportunity, $data, $expectedVersion, $credentialVersion, $note) {
            $admin = $this->administrator($actor, $credentialVersion);
            $current = $this->current($opportunity, $expectedVersion, OpportunityStatus::Published);
            $fields = $this->fields($data);
            $note = $this->note($note);
            $current->fill($fields)->forceFill(['content_version' => $current->content_version + 1])->save();
            $this->activity($admin, $current, 'opportunity_updated', $note);

            return $current;
        });
    }

    private function administrator(User $actor, int $credentialVersion): User
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $admin = User::whereKey($actor->id)->orderBy('id')->lockForUpdate()->first();
        abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);

        return $admin;
    }

    private function current(Opportunity $opportunity, ?int $expectedVersion, OpportunityStatus $status): Opportunity
    {
        $current = Opportunity::whereKey($opportunity->id)->lockForUpdate()->first();
        if (! $current || $current->content_version !== $expectedVersion || $current->status !== $status) {
            throw ValidationException::withMessages(['opportunity' => self::STALE_MESSAGE]);
        }

        return $current;
    }

    private function fields(array $data): array
    {
        foreach (['title', 'category', 'description', 'source', 'external_link'] as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = trim($data[$key]);
            }
        }
        $fields = Validator::make($data, [
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:funding,event,program'],
            'description' => ['required', 'string', 'max:10000'],
            'source' => ['required', 'string', 'max:255'],
            'occurs_at' => ['required', 'date'],
            'external_link' => ['required', 'string', 'max:2048', 'url:http,https'],
        ])->validate();
        $fields['occurs_at'] = Carbon::parse($fields['occurs_at'])->utc();

        return $fields;
    }

    private function note(?string $note): ?string
    {
        $note = $note === null ? null : trim($note);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:1000']])->validate();

        return $note === '' ? null : $note;
    }

    private function activity(User $admin, Opportunity $current, string $action, ?string $note): void
    {
        AdminActionLog::create([
            'actor_id' => $admin->id, 'performed_by' => $admin->id, 'action' => $action,
            'target_type' => 'opportunity', 'target_id' => $current->id, 'target_label' => $current->title,
            'target_snapshot' => $current->only(['id', 'title', 'source', 'category', 'status', 'occurs_at', 'published_at', 'content_version']),
            'note' => $note, 'created_at' => now(),
        ]);
    }
}
