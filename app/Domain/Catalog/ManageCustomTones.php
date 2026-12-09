<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\CustomTone;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create, edit and delete a user's own tones (HLD B5.2, U4, D-044). Every change locks the user
 * row first (HLD C3), so two tabs can't both create the 20th tone or the same name. Tones are found
 * only through the user's own relation: another user's id is a 404. Editing or deleting never
 * changes saved content or an accepted generation, which keeps its own copy of the tone.
 */
class ManageCustomTones
{
    public const int MAX_PER_USER = 20;

    public function __construct(private UserToneCache $cache) {}

    /**
     * @param  array{name: string, description: string|null, sample_content: string}  $data
     */
    public function create(User $user, array $data): CustomTone
    {
        return $this->locked($user, function (User $locked) use ($data): CustomTone {
            if ($locked->customTones()->count() >= self::MAX_PER_USER) {
                throw ValidationException::withMessages([
                    'limit' => 'You have reached the limit of '.self::MAX_PER_USER.' tones. Delete one to add another.',
                ]);
            }

            $this->assertNameFree($locked, $data['name']);

            return $locked->customTones()->create($data);
        });
    }

    /**
     * @param  array{name: string, description: string|null, sample_content: string}  $data
     */
    public function update(User $user, int $toneId, array $data): CustomTone
    {
        return $this->locked($user, function (User $locked) use ($toneId, $data): CustomTone {
            $tone = $locked->customTones()->findOrFail($toneId);

            $this->assertNameFree($locked, $data['name'], $tone->id);

            $tone->update($data);

            return $tone;
        });
    }

    public function delete(User $user, int $toneId): void
    {
        $this->locked($user, function (User $locked) use ($toneId): bool {
            return (bool) $locked->customTones()->findOrFail($toneId)->delete();
        });
    }

    /**
     * @template T
     *
     * @param  callable(User): T  $callback
     * @return T
     */
    private function locked(User $user, callable $callback): mixed
    {
        try {
            return DB::transaction(function () use ($user, $callback) {
                $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

                DB::afterCommit(fn () => $this->cache->forget($locked->id));

                return $callback($locked);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTaken();
        }
    }

    private function assertNameFree(User $user, string $name, ?int $exceptToneId = null): void
    {
        $taken = $user->customTones()
            ->where('name', $name)
            ->when($exceptToneId !== null, fn ($query) => $query->whereKeyNot($exceptToneId))
            ->exists();

        if ($taken) {
            throw $this->nameTaken();
        }
    }

    private function nameTaken(): ValidationException
    {
        return ValidationException::withMessages(['name' => 'You already have a tone with this name.']);
    }
}
