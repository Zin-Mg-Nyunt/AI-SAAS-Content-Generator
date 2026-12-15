<?php

namespace App\Domain\Admin;

use App\Domain\Admin\Models\AdminActivityLog;
use App\Models\User;

/**
 * Writes the immutable Admin Activity Log (HLD A7, C2): every admin change goes through here,
 * inside the same transaction as the change. Secrets are replaced before saving (C7.5); users'
 * prompts and content never reach it because admins can't act on them (G-9).
 */
class AdminAudit
{
    public const string REDACTED = '[redacted]';

    /** Keys whose values are never stored, at any depth (password, token, secret, API key, …). */
    private const string SECRET_KEY = '/(password|secret|token|api_?key|authorization|recovery_codes)/i';

    /**
     * @param  User|null  $admin  null for an operator command run on the server
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        ?User $admin,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?array $before = null,
        ?array $after = null,
    ): AdminActivityLog {
        return AdminActivityLog::query()->create([
            'admin_id' => $admin?->getKey(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before' => $before === null ? null : self::redact($before),
            'after' => $after === null ? null : self::redact($after),
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                $values[$key] = $value === null ? null : self::REDACTED;
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }
}
