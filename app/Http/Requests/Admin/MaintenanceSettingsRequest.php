<?php

namespace App\Http\Requests\Admin;

use App\Domain\Admin\UpdateSiteSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Settings → Maintenance (HLD B5.7): the mode and its banner message, which is needed while on. */
class MaintenanceSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'message' => [Rule::requiredIf($this->boolean('enabled')), 'nullable', 'string', 'max:'.UpdateSiteSettings::MAINTENANCE_MESSAGE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['message.required' => 'Enter the message users will see.'];
    }
}
