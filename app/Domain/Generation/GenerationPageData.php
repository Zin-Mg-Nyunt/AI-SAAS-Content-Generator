<?php

namespace App\Domain\Generation;

use App\Domain\Content\ContentHistory;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Streaming\GenerationStream;
use App\Models\User;

/**
 * What pages know about the signed-in user's generations (HLD C6.3): the shared
 * `generationTracking` prop and the Output Box owner. Only ids, statuses and times, never a
 * prompt; saved text only for the owner's own Completed generation.
 */
class GenerationPageData
{
    /** Outcomes older than this are no longer announced (HLD C6.3, starting value). */
    private const int NOTICE_HOURS = 24;

    public function __construct(private ContentHistory $history) {}

    /**
     * The active generation and the outcomes not yet shown to the user.
     *
     * @return array{active: array{id: string, status: string, created_at: string|null}|null, notices: list<array{id: string, status: string, ended_at: string|null, content_id: string|null, failure_message: string|null}>}
     */
    public function tracking(User $user): array
    {
        $active = Generation::query()
            ->where('active_user_id', $user->getKey())
            ->first(['id', 'status', 'created_at']);

        $notices = Generation::query()
            ->where('user_id', $user->getKey())
            ->whereNull('outcome_acknowledged_at')
            ->where('ended_at', '>=', now()->subHours(self::NOTICE_HOURS))
            ->where('status', '!=', GenerationStatus::Cancelled->value)
            ->with('content:id,generation_id')
            ->orderBy('ended_at')
            ->get(['id', 'status', 'ended_at', 'failure_code']);

        return [
            'active' => $active === null ? null : [
                'id' => $active->id,
                'status' => $active->status->value,
                'created_at' => $active->created_at?->toJSON(),
            ],
            'notices' => array_values($notices->map(fn (Generation $generation): array => [
                'id' => $generation->id,
                'status' => $generation->status->value,
                'ended_at' => $generation->ended_at?->toJSON(),
                'content_id' => $generation->content?->id,
                'failure_message' => $generation->failureMessage(),
            ])->all()),
        ];
    }

    /**
     * The user's newest generation, and its saved content when it is Completed and still exists.
     *
     * @return array{outputOwner: array<string, mixed>|null, ownerContent: array<string, mixed>|null}
     */
    public function output(User $user): array
    {
        $newest = Generation::query()
            ->where('user_id', $user->getKey())
            ->latest()
            ->orderByDesc('id')
            ->first(['id', 'status', 'created_at', 'ended_at']);

        if ($newest === null) {
            return ['outputOwner' => null, 'ownerContent' => null];
        }

        $content = $newest->status === GenerationStatus::Completed
            ? Content::query()->where('user_id', $user->getKey())->where('generation_id', $newest->id)->first()
            : null;

        return [
            'outputOwner' => [
                'id' => $newest->id,
                'status' => $newest->status->value,
                'created_at' => $newest->created_at?->toJSON(),
                'ended_at' => $newest->ended_at?->toJSON(),
                'replay_available' => GenerationStream::replayAvailable($newest),
            ],
            'ownerContent' => $content === null ? null : $this->history->detail($user, $content),
        ];
    }
}
