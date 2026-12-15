<?php

namespace App\Http\Requests\Admin;

/** HLD B5.3: a signed whole amount other than 0, and a reason. */
class CreditAdjustmentRequest extends AdminReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'amount' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['amount.not_in' => 'Enter a number of credits other than 0.'];
    }
}
