<?php

namespace App\Http\Requests\Admin;

/** HLD B5.4: an end in the future, or null for permanent, and a reason. */
class SuspendUserRequest extends AdminReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'until' => ['present', 'nullable', 'date', 'after:now'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['until.after' => 'Choose a date and time in the future.'];
    }
}
