<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Services\Mentors\MentorProfileCompleteness;
use Illuminate\Foundation\Http\FormRequest;

class SaveMentorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() && $this->user()?->role === UserRole::Mentor;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(app(MentorProfileCompleteness::class)->normalize($this->all()));
    }

    public function rules(): array
    {
        return app(MentorProfileCompleteness::class)->rules() + ['content_version' => ['sometimes', 'integer', 'min:1']];
    }

    public function attributes(): array
    {
        return array_map(fn ($field) => $field[0], app(MentorProfileCompleteness::class)->fields());
    }
}
