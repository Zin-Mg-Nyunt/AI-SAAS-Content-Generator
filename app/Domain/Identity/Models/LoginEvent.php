<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\LoginEventType;
use App\Models\User;
use Database\Factories\LoginEventFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One insert-only row of a user's sign-in history (HLD B1.1, C2).
 *
 * @property int $id
 * @property int $user_id
 * @property LoginEventType $type
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 */
#[UseFactory(LoginEventFactory::class)]
class LoginEvent extends Model
{
    /** @use HasFactory<LoginEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['type', 'ip', 'user_agent'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => LoginEventType::class, 'created_at' => 'datetime'];
    }
}
