<?php

namespace App\Http\Requests\Admin;

use App\Domain\Admin\UpdateSiteSettings;
use Illuminate\Foundation\Http\FormRequest;

/** Settings → Credits (HLD A7): signup bonus 0 or more, generation cost 1 or more (D-064). */
class CreditSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signup_bonus' => ['required', 'integer', 'min:0', 'max:'.UpdateSiteSettings::CREDITS_MAX],
            'generation_cost' => ['required', 'integer', 'min:1', 'max:'.UpdateSiteSettings::CREDITS_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signup_bonus.*' => 'Enter a whole number, 0 or more.',
            'generation_cost.*' => 'Enter a whole number, 1 or more.',
        ];
    }
}
