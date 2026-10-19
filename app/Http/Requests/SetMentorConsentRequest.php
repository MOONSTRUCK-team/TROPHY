<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetMentorConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() && $this->user()?->role === UserRole::Mentor;
    }

    public function rules(): array
    {
        return self::consentRules($this->all());
    }

    public static function consentRules(array $data): array
    {
        $withdrawal = ! in_array($data['consent'] ?? null, [true, 1, '1'], true);

        return [
            'consent' => ['required', 'boolean'],
            'content_version' => [Rule::excludeIf($withdrawal), 'required', 'integer', 'min:1'],
            'consent_version' => [Rule::excludeIf($withdrawal), 'required', 'integer', 'min:0'],
        ];
    }
}
