<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Admin → Credit Packages (HLD A7): name, credits and a USD price in cents. */
class CreditPackageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'credits' => ['required', 'integer', 'min:1', 'max:1000000'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:99999999'],
            'is_highlighted' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['price_cents.*' => 'Enter a price such as 9.99.'];
    }

    /**
     * @return array{name: string, credits: int, price_cents: int, is_highlighted: bool, is_active: bool, sort_order: int}
     */
    public function fields(): array
    {
        return [
            'name' => trim($this->string('name')->value()),
            'credits' => $this->integer('credits'),
            'price_cents' => $this->integer('price_cents'),
            'is_highlighted' => $this->boolean('is_highlighted'),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => $this->integer('sort_order'),
        ];
    }
}
