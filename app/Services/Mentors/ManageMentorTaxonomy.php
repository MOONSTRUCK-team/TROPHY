<?php

namespace App\Services\Mentors;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ManageMentorTaxonomy
{
    public function save(User $actor, string $catalog, ?int $id, string $name, int $credentialVersion): void
    {
        DB::transaction(function () use ($actor, $catalog, $id, $name, $credentialVersion) {
            $this->authorize($actor, $catalog, $credentialVersion);
            $name = trim($name);
            Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:255', Rule::unique($catalog, 'name')->ignore($id)]])->validate();
            if ($id !== null) {
                $category = DB::table($catalog)->where('id', $id)->lockForUpdate()->first();
                abort_unless($category, 404);
                DB::table($catalog)->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
            } else {
                DB::table($catalog)->insert(['name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function setActive(User $actor, string $catalog, int $id, bool $active, int $credentialVersion): void
    {
        DB::transaction(function () use ($actor, $catalog, $id, $active, $credentialVersion) {
            $this->authorize($actor, $catalog, $credentialVersion);
            abort_unless(DB::table($catalog)->where('id', $id)->lockForUpdate()->first(), 404);
            DB::table($catalog)->where('id', $id)->update(['active' => $active, 'updated_at' => now()]);
        });
    }

    private function authorize(User $actor, string $catalog, int $credentialVersion): void
    {
        $current = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
        abort_unless($current->isAdministrator() && $current->credential_version === $credentialVersion, 403);
        Validator::make(['catalog' => $catalog], ['catalog' => ['required', Rule::in(array_keys(MentorProfileCompleteness::TAXONOMIES))]])->validate();
    }
}
