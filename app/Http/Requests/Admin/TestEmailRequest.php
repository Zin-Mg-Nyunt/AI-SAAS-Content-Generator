<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Settings → Email → Send test email: one address. */
class TestEmailRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['recipient' => ['required', 'string', 'email:rfc', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['recipient.*' => 'Enter a valid email address.'];
    }
}
