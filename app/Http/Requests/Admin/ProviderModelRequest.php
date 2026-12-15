<?php

namespace App\Http\Requests\Admin;

use App\Domain\Providers\AdminProviderPage;
use App\Domain\Providers\Models\AiProviderModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * AI Providers → model form (HLD A7 row 7, C2). A blank limit stays "not set": the model can't take
 * user calls until all three are typed in from the provider's console (D-045).
 */
class ProviderModelRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('model');
        $current = $current instanceof AiProviderModel ? $current : null;

        return [
            'model_id' => ['required', 'string', 'max:100', Rule::unique('ai_provider_models', 'model_id')->ignore($current?->id)],
            'label' => ['nullable', 'string', 'max:100'],
            'is_enabled' => ['required', 'boolean'],
            'user_description' => ['nullable', 'string', 'max:150'],
            'max_concurrency' => ['required', 'integer', 'min:1', 'max:20'],
            'rpm_limit' => ['nullable', 'required_if_accepted:is_enabled', 'integer', 'min:1'],
            'tpm_limit' => ['nullable', 'required_if_accepted:is_enabled', 'integer', 'min:1'],
            'rpd_limit' => ['nullable', 'required_if_accepted:is_enabled', 'integer', 'min:1'],
            'first_token_timeout_s' => ['required', 'integer', 'between:'.AdminProviderPage::TIMEOUT_MIN.','.AdminProviderPage::TIMEOUT_MAX],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['string', Rule::in(['en', 'my'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'model_id.unique' => 'This model is already configured.',
            'model_id.*' => 'Enter the model id.',
            'user_description.max' => 'Keep it to 150 characters or fewer.',
            'max_concurrency.*' => 'Enter a whole number from 1 to 20.',
            'rpm_limit.*' => 'Enter a whole number above zero. Only a model that is off can stay blank.',
            'tpm_limit.*' => 'Enter a whole number above zero. Only a model that is off can stay blank.',
            'rpd_limit.*' => 'Enter a whole number above zero. Only a model that is off can stay blank.',
            'first_token_timeout_s.*' => 'Must be between '.AdminProviderPage::TIMEOUT_MIN.' and '.AdminProviderPage::TIMEOUT_MAX.' seconds.',
            'languages.*' => 'Choose at least one language.',
        ];
    }

    /**
     * @return array{model_id: string, label: string, is_enabled: bool, user_description: string|null, max_concurrency: int, rpm_limit: int|null, tpm_limit: int|null, rpd_limit: int|null, first_token_timeout_s: int, languages: list<string>}
     */
    public function fields(): array
    {
        $id = trim($this->string('model_id')->value());
        $label = trim($this->string('label')->value());

        return [
            'model_id' => $id,
            'label' => $label !== '' ? $label : $id,
            'is_enabled' => $this->boolean('is_enabled'),
            'user_description' => $this->filled('user_description') ? trim($this->string('user_description')->value()) : null,
            'max_concurrency' => $this->integer('max_concurrency'),
            'rpm_limit' => $this->filled('rpm_limit') ? $this->integer('rpm_limit') : null,
            'tpm_limit' => $this->filled('tpm_limit') ? $this->integer('tpm_limit') : null,
            'rpd_limit' => $this->filled('rpd_limit') ? $this->integer('rpd_limit') : null,
            'first_token_timeout_s' => $this->integer('first_token_timeout_s'),
            'languages' => array_values(array_intersect(['en', 'my'], (array) $this->input('languages'))),
        ];
    }
}
