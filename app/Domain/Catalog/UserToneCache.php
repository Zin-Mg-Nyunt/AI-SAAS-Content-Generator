<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\CustomTone;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** One user's tones, cached under `user:{id}:tones` for 10 minutes and cleared on any change (HLD C2 cache list). */
class UserToneCache
{
    public const int TTL_SECONDS = 600;

    /**
     * Most recently updated first.
     *
     * @return list<array{id: int, name: string, description: string|null, sample_content: string, updated_at: string}>
     */
    public function get(User $user): array
    {
        return Cache::remember(self::key($user->id), self::TTL_SECONDS, fn (): array => array_values(
            $user->customTones()
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (CustomTone $tone): array => [
                    'id' => $tone->id,
                    'name' => $tone->name,
                    'description' => $tone->description,
                    'sample_content' => $tone->sample_content,
                    'updated_at' => $tone->updated_at->toIso8601String(),
                ])->all(),
        ));
    }

    public function forget(int $userId): void
    {
        Cache::forget(self::key($userId));
    }

    public static function key(int $userId): string
    {
        return "user:{$userId}:tones";
    }
}
