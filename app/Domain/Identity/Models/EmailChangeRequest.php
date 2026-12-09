<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A pending email change (HLD B1.3, C2). The old email stays active until the link sent to
 * `new_email` is used. Only the SHA-256 of the token is stored.
 *
 * @property int $user_id
 * @property string $new_email
 * @property string $token_hash
 * @property Carbon $expires_at
 */
class EmailChangeRequest extends Model
{
    public const int EXPIRES_MINUTES = 60;

    public const UPDATED_AT = null;

    protected $fillable = ['new_email', 'token_hash', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
