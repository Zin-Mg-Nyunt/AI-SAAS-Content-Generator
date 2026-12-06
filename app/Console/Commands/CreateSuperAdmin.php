<?php

namespace App\Console\Commands;

use App\Domain\Identity\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The only way to create a superadmin (HLD A2, G-23, D-039). It never promotes or
 * changes an existing account.
 */
#[Signature('app:create-superadmin {--name= : Display name} {--email= : Email address}')]
#[Description('Create a superadmin account (the only way to create one)')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $password = (string) $this->secret('Password (at least 8 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $superAdmin = new User(['name' => $name, 'email' => $email, 'password' => $password]);

        // The operator vouches for the address, so the superadmin can generate and buy at once.
        $superAdmin->forceFill(['role' => UserRole::SuperAdmin, 'email_verified_at' => now()])->save();

        $this->components->info("Superadmin {$email} created.");
        $this->components->twoColumnDetail('Next', 'Set up 2FA at the first login (HLD G-22).');

        return self::SUCCESS;
    }
}
