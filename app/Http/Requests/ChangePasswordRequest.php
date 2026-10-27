<?php

namespace App\Http\Requests;

use App\Rules\BcryptPasswordLength;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() ?? false;
    }

    public function rules(): array
    {
        return ['current_password' => 'required|string|current_password', 'password' => ['required', 'string', 'min:12', new BcryptPasswordLength, 'confirmed']];
    }
}
