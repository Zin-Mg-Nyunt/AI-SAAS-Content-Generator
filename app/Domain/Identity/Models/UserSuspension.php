<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\SuspensionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One suspension in a user's history (HLD B5.4, C2). The user row's suspended_until /
 * suspended_permanently decide access; this row is the record. `ended_by` is the admin who ended
 * it early; null with `ended_at` set means the end date passed.
 *
 * @property int $id
 * @property int $user_id
 * @property int $admin_id
 * @property SuspensionType $type
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property string $reason
 * @property Carbon|null $ended_at
 * @property int|null $ended_by
 * @property string|null $end_reason
 */
class UserSuspension extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * @param  Builder<UserSuspension>  $query
     * @return Builder<UserSuspension>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SuspensionType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
