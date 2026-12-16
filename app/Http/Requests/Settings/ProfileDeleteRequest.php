<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Own account deletion (HLD B1.4, U6): the typed word DELETE, plus the current password for a
 * password user. A Google-only user confirms with Google instead. A superadmin has no deletion
 * (D-039), so the request is refused before anything is checked.
 */
class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    public const string CONFIRMATION_WORD = 'DELETE';

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && ! $user->isSuperAdmin();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'confirmation' => ['required', 'string', 'in:'.self::CONFIRMATION_WORD],
            ...($user->password === null ? [] : ['password' => $this->currentPasswordRules()]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirmation.*' => 'Type '.self::CONFIRMATION_WORD.' to confirm.'];
    }
}
