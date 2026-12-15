<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A grouped recurring error (HLD C7.5, G-2): one row per fingerprint. Written by the ErrorReporter
 * (phase 11.3); shown read-only in Admin Activity Logs → System Errors.
 *
 * @property int $id
 * @property string $level
 * @property string $category
 * @property string $fingerprint
 * @property string $message
 * @property array<string, mixed>|null $context
 * @property Carbon $first_seen
 * @property Carbon $last_seen
 * @property int $count
 * @property Carbon|null $last_alerted_at
 * @property int $alerts_sent
 */
class ErrorLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'first_seen' => 'datetime',
            'last_seen' => 'datetime',
            'last_alerted_at' => 'datetime',
        ];
    }
}
