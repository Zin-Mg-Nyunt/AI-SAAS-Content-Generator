<?php

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\AdminCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** HLD B5.1: name unique within its category, category exists, prompt ≤ 20,000 characters. */
class TemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('templates', 'name')
                ->where('category_id', $this->integer('category_id'))
                ->ignore($this->route('template'))],
            'category_id' => ['required', 'integer', 'exists:template_categories,id'],
            'description' => ['required', 'string', 'max:'.AdminCatalog::DESCRIPTION_MAX],
            'icon' => ['required', 'string', Rule::in(AdminCatalog::ICONS)],
            'system_prompt' => ['required', 'string', 'max:'.AdminCatalog::PROMPT_MAX],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'A template with this name already exists in this category.'];
    }

    /**
     * @return array{name: string, category_id: int, description: string, icon: string, system_prompt: string, is_active: bool, sort_order: int}
     */
    public function fields(): array
    {
        return [
            'name' => trim($this->string('name')->value()),
            'category_id' => $this->integer('category_id'),
            'description' => trim($this->string('description')->value()),
            'icon' => $this->string('icon')->value(),
            'system_prompt' => $this->string('system_prompt')->value(),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => $this->integer('sort_order'),
        ];
    }
}
