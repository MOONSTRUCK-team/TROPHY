<?php

namespace App\Services\Profiles;

use App\Models\StartupProfile;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileCompleteness
{
    public function fields(bool $startup): array
    {
        $base = ['full_name' => ['Name', 255], 'contact_email' => ['Contact email', 255], 'contact_phone' => ['Phone (optional)', 50], 'location' => ['Location', 255]];

        return $startup ? $base + ['role_in_startup' => ['Role in startup', 255], 'startup_name' => ['Startup name', 255], 'description' => ['Startup description', 2000], 'industry_domains' => ['Industry / domain', null], 'development_stage' => ['Development stage', null], 'year_founded' => ['Year founded', null], 'team_size' => ['Team size', null], 'website' => ['Website (optional)', 2048], 'support_needed' => ['Support needed', 3000]] : $base + ['institution' => ['Institution / organization', 255], 'field_of_interest' => ['Study area / interest', 255], 'biography' => ['Biography (optional)', 2000], 'goals' => ['Goals', 3000]];
    }

    public function storageFields(bool $startup): array
    {
        $fields = array_keys($this->fields($startup));

        return $startup ? [...array_diff($fields, ['industry_domains']), 'industry_domain_id'] : $fields;
    }

    public function rules(bool $startup, bool $complete = false): array
    {
        $rules = [];
        foreach ($this->fields($startup) as $key => [$label,$max]) {
            $optional = in_array($key, ['biography', 'contact_phone', 'website']);
            $rules[$key] = [($key === 'contact_email' || ($complete && ! $optional)) ? 'required' : 'nullable'];
            if ($max) {
                $rules[$key] = array_merge($rules[$key], ['string', 'max:'.$max]);
            }
        }
        $rules['contact_email'][] = 'email';
        if ($startup) {
            $rules['year_founded'] = array_merge($rules['year_founded'], ['integer', 'between:1900,'.now()->year]);
            $rules['team_size'] = array_merge($rules['team_size'], ['integer', 'min:1', 'max:2147483647']);
            $rules['development_stage'][] = 'in:idea,prototype,early_market,growth';
            $rules['website'][] = 'url:http,https';
            $rules['industry_domains'][] = 'array';
            $rules['industry_domains'][] = 'max:100';
            $rules['industry_domains.*'] = ['integer', 'distinct'];
            if (Schema::hasTable('industry_domains')) {
                $rules['industry_domains.*'][] = Rule::exists('industry_domains', 'id')->where('active', true);
            }
        }

        return $rules;
    }

    public function missingFields(StudentProfile|StartupProfile $profile): array
    {
        $startup = $profile instanceof StartupProfile;
        $data = $profile->getAttributes();
        if ($startup) {
            $data['industry_domains'] = $profile->industryDomainIds();
        }
        $validator = Validator::make($data, $this->rules($startup, true));

        return array_values(array_unique(array_map(fn ($key) => explode('.', $key)[0], array_keys($validator->errors()->messages()))));
    }

    public function isComplete(StudentProfile|StartupProfile $profile): bool
    {
        return $this->missingFields($profile) === [];
    }
}
