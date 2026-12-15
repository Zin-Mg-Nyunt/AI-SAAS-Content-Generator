<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Settings → Email (HLD D-037): the sender name and address; the mail server stays in `.env`. */
class EmailSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // No line breaks or angle brackets: the name goes into a mail header.
            'from_name' => ['required', 'string', 'max:100', 'not_regex:/[\r\n<>]/'],
            'from_address' => ['required', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from_name.*' => 'Enter the sender name.',
            'from_address.*' => 'Enter a valid email address.',
        ];
    }
}
