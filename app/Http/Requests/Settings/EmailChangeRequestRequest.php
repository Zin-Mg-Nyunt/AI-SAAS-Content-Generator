<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class EmailChangeRequestRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('new_email'))) {
            $this->merge(['new_email' => Str::lower(trim($this->input('new_email')))]);
        }
    }

    /**
     * Uniqueness against users and open requests is checked in RequestEmailChange, under a lock.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'new_email' => ['required', 'string', 'email', 'max:254'],
        ];
    }
}
