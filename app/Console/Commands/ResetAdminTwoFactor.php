<?php

namespace App\Console\Commands;

use App\Domain\Identity\Actions\ResetSuperAdminTwoFactor;
use App\Domain\Identity\Exceptions\AdminRoleException;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:reset-admin-2fa {email : Email address of the superadmin} {--force : Do not ask for confirmation}')]
#[Description('Remove a superadmin\'s 2FA so they enrol a new device at the next login (HLD A5)')]
class ResetAdminTwoFactor extends Command
{
    public function handle(ResetSuperAdminTwoFactor $reset): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->components->error("No account with the email {$email}.");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Reset two-factor authentication for {$user->email}? All their sessions end.")) {
            $this->components->warn('Nothing changed.');

            return self::FAILURE;
        }

        try {
            $reset->handle($user);
        } catch (AdminRoleException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Two-factor authentication reset for {$user->email}. They set it up again at the next login.");

        return self::SUCCESS;
    }
}
