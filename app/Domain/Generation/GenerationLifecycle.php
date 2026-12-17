<?php

namespace App\Domain\Generation;

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\Data\CancelOutcome;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\Models\Generation;
use App\Domain\Providers\Models\ProviderLease;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ends generations outside the worker's own run: Queue Wait Expiry, the watchdog and the user's
 * cancel (HLD B2.1 steps 10-11, C5, C5.1; D-028). Every path locks user -> wallet -> generation
 * (-> reservation inside ReservationService), reads the status under the generation row lock, and
 * in one transaction writes the final status, `ended_at`, clears `active_user_id`, settles the
 * credit exactly once and appends the final stream event. Whichever path is granted the generation
 * row lock first wins; the others read the committed final status and change nothing.
 */
class GenerationLifecycle
{
    public function __construct(
        private ReservationService $reservations,
        private GenerationEvents $events,
    ) {}

    /**
     * Locks user -> wallet -> generation. Null when the generation no longer exists.
     *
     * @return array{User, Wallet, Generation}|null
     */
    public function lock(string $generationId): ?array
    {
        $userId = Generation::query()->whereKey($generationId)->value('user_id');

        if ($userId === null) {
            return null;
        }

        [$user, $wallet] = $this->reservations->lockWallet((int) $userId);
        $generation = Generation::query()->whereKey($generationId)->lockForUpdate()->first();

        return $generation === null ? null : [$user, $wallet, $generation];
    }

    /**
     * Writes a final status on a locked generation (HLD B2.1 step 8): `ended_at`, `active_user_id`
     * cleared, plus any extra columns.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function end(Generation $lockedGeneration, GenerationStatus $status, array $attributes = []): void
    {
        $lockedGeneration->forceFill([
            ...$attributes,
            'status' => $status,
            'ended_at' => now(),
            'active_user_id' => null,
        ])->save();
    }

    /**
     * A suspension cancels a queued generation that no worker has claimed (HLD B5.4): credit
     * released once and acknowledged in the same transaction, because the suspension is itself
     * the notice. Processing and streaming ones finish. Runs inside the caller's transaction after
     * it locked user -> wallet.
     */
    public function cancelQueuedForSuspension(int $userId): bool
    {
        $generation = Generation::query()
            ->where('active_user_id', $userId)
            ->lockForUpdate()
            ->first();

        if ($generation === null || $generation->status !== GenerationStatus::Queued) {
            return false;
        }

        $this->reservations->release($generation);
        $this->end($generation, GenerationStatus::Cancelled, ['outcome_acknowledged_at' => now()]);
        $this->events->append($generation, StreamEventType::Cancelled, ['credit' => 'released']);

        return true;
    }

    /** Queue Wait Expiry (HLD B2.1 step 11): a still-queued generation becomes Expired, credit released. */
    public function expire(string $generationId): bool
    {
        return DB::transaction(function () use ($generationId): bool {
            [, , $generation] = $this->lock($generationId) ?? [null, null, null];

            if ($generation === null || $generation->status !== GenerationStatus::Queued) {
                return false;
            }

            $this->reservations->release($generation);
            $this->end($generation, GenerationStatus::Expired, ['failure_code' => 'expired']);

            return true;
        });
    }

    /**
     * Watchdog (HLD C5.1): a claimed generation whose worker stopped sending heartbeats is Failed,
     * its credit released and its lease freed. Never re-queued, so the call is never sent twice.
     */
    public function failStale(string $generationId): bool
    {
        $failed = DB::transaction(function () use ($generationId): bool {
            [, , $generation] = $this->lock($generationId) ?? [null, null, null];
            $staleBefore = now()->subSeconds((int) config('generation.watchdog.stale_heartbeat_seconds'));

            if ($generation === null
                || ! in_array($generation->status, [GenerationStatus::Processing, GenerationStatus::Streaming], true)
                || ($generation->heartbeat_at !== null && $generation->heartbeat_at->gt($staleBefore))) {
                return false;
            }

            $code = $generation->status === GenerationStatus::Streaming ? 'interrupted' : 'stopped';

            $this->reservations->release($generation);
            $this->end($generation, GenerationStatus::Failed, ['failure_code' => $code]);
            $this->events->append($generation, StreamEventType::Error, GenerationEvents::errorPayload($code));

            return true;
        });

        if ($failed) {
            // Outside the transaction: lease rows are never locked while holding a generation row.
            ProviderLease::query()->where('generation_id', $generationId)->delete();
            Log::warning('Generation failed by the watchdog: no worker heartbeat', ['generation_id' => $generationId]);
        }

        return $failed;
    }

    /**
     * The user's cancel (HLD B2.1 step 10, D-028 final). The credit outcome comes only from the
     * status read under the generation row lock: no output accepted -> released; output accepted
     * -> charged only with `accept_charge`, otherwise 409 `output_started`. A repeated cancel of a
     * cancelled generation returns its recorded credit. The caller has checked ownership.
     */
    public function cancel(string $generationId, bool $acceptCharge): CancelOutcome
    {
        return DB::transaction(function () use ($generationId, $acceptCharge): CancelOutcome {
            [$user, , $generation] = $this->lock($generationId) ?? [null, null, null];

            if ($generation === null || $user === null) {
                return CancelOutcome::alreadyEnded(GenerationStatus::Failed);
            }

            if ($generation->status === GenerationStatus::Cancelled) {
                // Locking read: the snapshot may predate the cancel that ended it (see GenerationEvents::append).
                $charged = $generation->reservation()->lockForUpdate()->value('status') === ReservationStatus::Finalized;

                return CancelOutcome::cancelled($charged ? 'charged' : 'released');
            }

            if ($generation->status->isFinal()) {
                return CancelOutcome::alreadyEnded($generation->status);
            }

            if ($generation->status === GenerationStatus::Streaming && ! $acceptCharge) {
                return CancelOutcome::outputStarted();
            }

            $credit = 'released';

            if ($generation->status === GenerationStatus::Streaming) {
                $this->reservations->finalise($user, $generation, cancelledAfterOutput: true);
                $credit = 'charged';
            } else {
                $this->reservations->release($generation);
            }

            $this->end($generation, GenerationStatus::Cancelled, ['outcome_acknowledged_at' => now()]);
            $this->events->append($generation, StreamEventType::Cancelled, ['credit' => $credit]);

            return CancelOutcome::cancelled($credit);
        });
    }
}
