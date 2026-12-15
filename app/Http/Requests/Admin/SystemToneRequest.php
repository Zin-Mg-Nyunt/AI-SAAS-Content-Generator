<?php

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\AdminCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** HLD B5.2 / G-11: Name and Style Instructions required. */
class SystemToneRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('system_tones', 'name')->ignore($this->route('tone'))],
            'description' => ['nullable', 'string', 'max:300'],
            'style_instructions' => ['required', 'string', 'max:'.AdminCatalog::STYLE_MAX],
            'sample_content' => ['nullable', 'string', 'max:'.AdminCatalog::STYLE_MAX],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'A tone with this name already exists.'];
    }

    /**
     * @return array{name: string, description: string|null, style_instructions: string, sample_content: string|null, is_active: bool, sort_order: int}
     */
    public function fields(): array
    {
        $optional = fn (string $key): ?string => trim((string) $this->input($key)) ?: null;

        return [
            'name' => trim($this->string('name')->value()),
            'description' => $optional('description'),
            'style_instructions' => trim($this->string('style_instructions')->value()),
            'sample_content' => $optional('sample_content'),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => $this->integer('sort_order'),
        ];
    }
}
