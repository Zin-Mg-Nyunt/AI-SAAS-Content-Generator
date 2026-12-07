<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Identity\RegistrationGate;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private RegistrationGate $registration) {}

    /**
     * Validate and create a newly registered user. Registration is refused while it is
     * switched off or maintenance mode is on (HLD G-20). The account starts unverified; the
     * Registered event queues the verification email.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        abort_unless($this->registration->isOpen(), 403, 'Registration is closed.');

        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
    }
}
