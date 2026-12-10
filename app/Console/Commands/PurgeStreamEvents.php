<?php

namespace App\Console\Commands;

use App\Domain\Generation\Models\GenerationStreamChunk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every 10 minutes (HLD C6.2): deletes the temporary stream events of generations that ended more
 * than the replay window ago, in batches. Only generations that ended within the last
 * LOOKBACK_HOURS are scanned, so the query never walks the whole history. The generation itself and
 * its content are kept; only replay availability ends.
 */
#[Signature('app:purge-stream-events')]
#[Description('Delete stream events past the replay window (HLD C6.2)')]
class PurgeStreamEvents extends Command
{
    /**
     * How far back the purge looks. Events of older generations were removed by earlier runs, as the
     * purge runs every 10 minutes.
     */
    private const LOOKBACK_HOURS = 24;

    public function handle(): int
    {
        $cutoff = now()->subMinutes((int) config('generation.stream.replay_retention_minutes'));
        $oldest = $cutoff->copy()->subHours(self::LOOKBACK_HOURS);
        $deleted = 0;

        do {
            $ids = DB::table('generations')
                ->whereNotNull('ended_at')
                ->where('ended_at', '<', $cutoff)
                ->where('ended_at', '>=', $oldest)
                ->whereExists(fn ($query) => $query->select(DB::raw(1))
                    ->from('generation_stream_chunks')
                    ->whereColumn('generation_stream_chunks.generation_id', 'generations.id'))
                ->limit(200)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                $deleted += GenerationStreamChunk::query()->whereIn('generation_id', $ids->all())->delete();
            }
        } while ($ids->count() === 200);

        $this->components->info("Deleted {$deleted} stream event(s).");

        return self::SUCCESS;
    }
}
