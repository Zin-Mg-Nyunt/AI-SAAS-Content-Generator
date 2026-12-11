<?php

namespace App\Domain\Content;

use App\Domain\Content\Models\Content;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationStreamChunk;
use Illuminate\Support\Facades\DB;

/**
 * Permanent delete of one saved content (HLD B4.3): the row goes, the generation keeps its
 * record but loses the prompt, and its temporary stream events are removed so the deleted text
 * can't be replayed. The ledger is not touched and nothing is refunded.
 */
class DeleteContent
{
    public function handle(Content $content): void
    {
        DB::transaction(function () use ($content): void {
            $generationId = $content->getAttribute('generation_id');

            if ($generationId !== null) {
                // The column is not nullable; an empty prompt is a cleared one.
                Generation::query()->whereKey($generationId)->update(['prompt' => '']);
                GenerationStreamChunk::query()->where('generation_id', $generationId)->delete();
            }

            $content->delete();
        });
    }
}
