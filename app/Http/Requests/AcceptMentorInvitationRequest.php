<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AcceptMentorInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Credential and new-account password/privacy validation happens only after
        // the fixed identity is checked under locks. Existing passwords are ignored.
        return [];
    }

    public function accountData(): array
    {
        return $this->only(['password', 'password_confirmation', 'privacy']);
    }
}
