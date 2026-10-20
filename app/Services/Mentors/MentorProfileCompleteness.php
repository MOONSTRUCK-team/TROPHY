<?php

namespace App\Services\Mentors;

use App\Enums\MentorAvailability;
use App\Models\MentorProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MentorProfileCompleteness
{
    public const TAXONOMIES = ['expertise_areas' => 'expertiseAreas', 'industry_domains' => 'industryDomains', 'support_types' => 'supportTypes'];

    public const CONSENT_TEXT_VERSION = 'mentor-public-display-v1';

    public function fields(): array
    {
        return [
            'full_name' => ['Full name', 255], 'organization' => ['Organization', 255],
            'job_title' => ['Job title', 255], 'biography' => ['Biography', 3000],
            'expertise_areas' => ['Expertise areas', null], 'industry_domains' => ['Industry / domain', null],
            'support_types' => ['Support offered', null], 'contact_email' => ['Contact email', 255],
            'contact_phone' => ['Phone (optional)', 50], 'availability' => ['Availability', null],
        ];
    }

    public function rules(bool $complete = false): array
    {
        $rules = [];
        foreach ($this->fields() as $key => [$label, $max]) {
            if ($max === null) {
                continue;
            }
            $rules[$key] = $complete
                ? [$key === 'contact_phone' ? 'nullable' : 'required', 'string', 'max:'.$max]
                : ['sometimes', in_array($key, ['contact_email']) ? 'required' : 'nullable', 'string', 'max:'.$max];
        }
        $rules['contact_email'][] = 'email';
        $rules['availability'] = $complete ? ['required', Rule::enum(MentorAvailability::class)] : ['sometimes', 'required', Rule::enum(MentorAvailability::class)];
        if (! $complete) {
            foreach (self::TAXONOMIES as $field => $relation) {
                $rules[$field] = ['sometimes', 'array', 'max:100'];
                $rules[$field.'.*'] = ['required', 'integer', Rule::exists($field, 'id')];
            }
            $rules['public_display_consent'] = ['sometimes', 'boolean'];
            $rules['mentor_checked'] = ['sometimes', 'boolean'];
            $rules['consent_version'] = ['sometimes', 'integer', 'min:0'];
        }

        return $rules;
    }

    public function normalize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (array_key_exists($key, self::TAXONOMIES) && ($value === null || $value === '')) {
                $data[$key] = [];

                continue;
            }
            if (is_string($value)) {
                $data[$key] = trim($value) === '' ? null : trim($value);
            }
        }

        return $data;
    }

    public function missingFields(MentorProfile $profile): array
    {
        $missing = array_keys(Validator::make($profile->getAttributes(), $this->rules(true))->errors()->messages());
        foreach (['expertise_areas' => 'expertise_area', 'industry_domains' => 'industry_domain', 'support_types' => 'support_type'] as $field => $key) {
            if (! DB::table('mentor_profile_'.$key)->join($field, $field.'.id', '=', $key.'_id')
                ->where('mentor_profile_id', $profile->id)->where($field.'.active', true)->exists()) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    public function isComplete(MentorProfile $profile): bool
    {
        return $this->missingFields($profile) === [];
    }
}
