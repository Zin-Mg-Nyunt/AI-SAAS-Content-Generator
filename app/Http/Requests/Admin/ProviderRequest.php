<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** AI Providers → provider form (HLD A7 row 7). A blank API key keeps the stored one. */
class ProviderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->route('provider') === null;

        return [
            'label' => ['required', 'string', 'max:100'],
            'api_key' => [$creating ? 'required' : 'nullable', 'string', 'max:500'],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.*' => 'Enter a label (100 characters at most).',
            'api_key.*' => 'Enter the API key.',
            'priority.*' => 'Enter a whole number above zero.',
        ];
    }
}
