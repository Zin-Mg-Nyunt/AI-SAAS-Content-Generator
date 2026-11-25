<?php

namespace App\Dev\Mock;

/**
 * Mock signed-in users for the UI preview (shape: resources/js/types/auth.ts User).
 * Preview-only: never use from production code.
 */
final class MockPersonas
{
    public const array NAMES = ['guest', 'unverified', 'user', 'admin'];

    public const string DEFAULT = 'user';

    /**
     * @return array{id: int, name: string, email: string, avatar: null, email_verified_at: string|null, two_factor_enabled: bool, role: 'user'|'admin', has_password: bool, has_google: bool, created_at: string, updated_at: string}|null
     */
    public static function user(string $persona): ?array
    {
        return match ($persona) {
            'guest' => null,
            'unverified' => [
                'id' => 103,
                'name' => 'May Su',
                'email' => 'maysu.writes@example.com',
                'avatar' => null,
                'email_verified_at' => null,
                'two_factor_enabled' => false,
                'role' => 'user',
                'has_password' => true,
                'has_google' => false,
                'created_at' => '2026-11-21T08:12:00Z',
                'updated_at' => '2026-11-21T08:12:00Z',
            ],
            'admin' => [
                'id' => 1,
                'name' => 'Kyaw Min',
                'email' => 'kyaw.min@example.com',
                'avatar' => null,
                'email_verified_at' => '2026-09-01T03:00:00Z',
                'two_factor_enabled' => true,
                'role' => 'admin',
                'has_password' => true,
                'has_google' => true,
                'created_at' => '2026-09-01T03:00:00Z',
                'updated_at' => '2026-11-20T10:30:00Z',
            ],
            default => [
                'id' => 101,
                'name' => 'Thiri Aung',
                'email' => 'thiri.aung@example.com',
                'avatar' => null,
                'email_verified_at' => '2026-10-12T09:41:00Z',
                'two_factor_enabled' => false,
                'role' => 'user',
                'has_password' => true,
                'has_google' => true,
                'created_at' => '2026-10-12T09:30:00Z',
                'updated_at' => '2026-11-18T14:05:00Z',
            ],
        };
    }

    /**
     * Available credits (balance minus reserved) shown in the shell, or null for guests.
     *
     * @return array{available: int}|null
     */
    public static function credits(string $persona): ?array
    {
        return match ($persona) {
            'guest' => null,
            'unverified' => ['available' => 0],
            'admin' => ['available' => 112],
            default => ['available' => 37],
        };
    }
}
