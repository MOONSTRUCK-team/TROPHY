<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActivateMentorAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Validate password/privacy only after the credential and bound identity are locked.
        return [];
    }

    public function accountData(): array
    {
        return $this->only(['password', 'password_confirmation', 'privacy']);
    }
}
