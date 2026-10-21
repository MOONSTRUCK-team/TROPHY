<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMentorshipRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->fresh()?->isRequester() ?? false;
    }

    public function rules(): array
    {
        return ['support_type_id' => ['required', 'integer', 'min:1'], 'message' => ['required', 'string', 'max:2000', 'regex:/\S/u']];
    }
}
