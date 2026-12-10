<?php

namespace App\Domain\Generation\Exceptions;

use App\Domain\Generation\Models\Generation;
use RuntimeException;

/**
 * A generation request refused before any credit moved (HLD B2.1 steps 1-3). The JSON body
 * follows the HLD A3 pattern: a machine `code` and a human `message`.
 */
class GenerationRejected extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    /** HLD A3: 409 `{code: "generation_active", message, generation: {id, status, created_at}}`. */
    public static function active(Generation $active): self
    {
        return new self('generation_active', 'A generation is already running.', 409, [
            'generation' => [
                'id' => $active->id,
                'status' => $active->status->value,
                'created_at' => $active->created_at?->toJSON(),
            ],
        ]);
    }

    public static function insufficientCredits(): self
    {
        return new self('insufficient_credits', "You're out of credits. Buy a pack to continue.", 402);
    }

    /** Maintenance blocks new generation requests of ordinary users only (HLD G-35, G-37). */
    public static function maintenance(string $message): self
    {
        return new self('maintenance', $message, 423);
    }

    public static function accountUnavailable(string $message): self
    {
        return new self('account_unavailable', $message, 403);
    }

    /**
     * @return array<string, mixed>
     */
    public function body(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->getMessage(), ...$this->extra];
    }
}
