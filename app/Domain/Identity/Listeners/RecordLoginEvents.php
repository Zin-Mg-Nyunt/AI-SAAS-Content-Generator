<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\LoginMethod;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;

/**
 * Writes the Account Activity trail (HLD B1.1): login, failed login, logout. A failed
 * login is stored only when the email belongs to an account, because every row needs
 * a user and unknown emails would let anyone grow the table. Google sign-ins are told
 * apart through LoginMethod.
 */
class RecordLoginEvents
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, [self::class, 'handleLogin']);
        $events->listen(Failed::class, [self::class, 'handleFailed']);
        $events->listen(Logout::class, [self::class, 'handleLogout']);
    }

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $type = LoginMethod::isGoogle(request())
                ? LoginEventType::Google
                : LoginEventType::Login;

            $this->record($event->user, $type);
        }
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            $email = Str::lower(trim((string) ($event->credentials['email'] ?? '')));
            $user = $email === '' ? null : User::query()->where('email', $email)->first();
        }

        if ($user) {
            $this->record($user, LoginEventType::Failed);
        }
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->record($event->user, LoginEventType::Logout);
        }
    }

    private function record(User $user, LoginEventType $type): void
    {
        $user->loginEvents()->create([
            'type' => $type,
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 255, ''),
        ]);
    }
}
