<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Services\Profiles\ProfileCompleteness;
use Illuminate\Foundation\Http\FormRequest;

class SaveRequesterProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() && $this->user()?->isRequester();
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (app(ProfileCompleteness::class)->fields($this->user()->role === UserRole::Startup) as $k => $unused) {
            $v = $this->input($k);
            if (is_string($v)) {
                $v = trim($v);
            } $data[$k] = $k === 'industry_domains' && ($v === null || $v === '') ? [] : ($v === '' ? null : $v);
        } $this->merge($data);
    }

    public function rules(): array
    {
        return app(ProfileCompleteness::class)->rules($this->user()->role === UserRole::Startup);
    }
}
