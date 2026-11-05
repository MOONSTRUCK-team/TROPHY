<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\SaveRequesterProfileRequest;
use App\Models\IndustryDomain;
use App\Models\User;
use App\Services\Profiles\ProfileCompleteness;
use App\Support\SafeAccountDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RequesterProfileController extends Controller
{
    public function show(Request $r, ProfileCompleteness $c)
    {
        abort_unless($r->user()->isRequester(), 403);
        $startup = $r->user()->role === UserRole::Startup;
        $profile = $startup ? $r->user()->startupProfile()->firstOrFail() : $r->user()->studentProfile()->firstOrFail();
        $domains = Schema::hasTable('industry_domains') ? IndustryDomain::where('active', true)->orderBy('name')->get() : collect();
        $selectedDomains = $startup ? $profile->industryDomainIds() : [];
        $domainChoices = $domains->merge(IndustryDomain::whereIn('id', $selectedDomains)->where('active', false)->orderBy('name')->get());

        return view('account.profile', ['profile' => $profile, 'fields' => $c->fields($startup), 'missing' => $c->missingFields($profile), 'startup' => $startup, 'domains' => $domains, 'domainChoices' => $domainChoices, 'selectedDomains' => $selectedDomains]);
    }

    public function save(SaveRequesterProfileRequest $r, ProfileCompleteness $c, SafeAccountDestination $destination)
    {
        $complete = DB::transaction(function () use ($r, $c) {
            $user = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive() && $user->isRequester() && $r->session()->get('credential_version') === $user->credential_version, 403);
            $profile = $user->role === UserRole::Startup ? $user->startupProfile()->firstOrFail() : $user->studentProfile()->firstOrFail();
            $data = $r->validated();
            if ($user->role === UserRole::Startup) {
                $ids = $data['industry_domains'] ?? [];
                // Lock selected categories through the pivot write, rechecking active status.
                $active = IndustryDomain::whereIn('id', $ids)->orderBy('id')->sharedLock()->get();
                if ($active->count() !== count($ids) || $active->contains(fn ($domain) => ! $domain->active)) {
                    throw ValidationException::withMessages(['industry_domains' => 'Choose active industry / domain categories.']);
                }
                unset($data['industry_domains']);
                $profile->industry_domain_id = null;
                $profile->industryDomains()->sync($ids);
            }
            $profile->fill($data);
            $complete = $c->isComplete($profile);
            $profile->completed_at = $complete ? ($profile->completed_at ?? now()) : null;
            $profile->save();
            $user->name = $profile->full_name ?? '';
            $user->save();

            return $complete;
        });
        if ($complete && $r->session()->has('selected_mentor_id') && Route::has('mentors.show')) {
            return redirect($destination->afterProfile($r));
        }

        return redirect()->route('account.profile')->with('status', $complete ? 'Your profile is complete. You can now request mentorship.' : 'Your progress is saved. Add the missing information to complete your profile.');
    }
}
