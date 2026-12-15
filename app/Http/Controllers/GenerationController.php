<?php

namespace App\Http\Controllers;

use App\Domain\Generation\Actions\StartGeneration;
use App\Domain\Generation\Exceptions\GenerationRejected;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Streaming\GenerationStream;
use App\Http\Requests\StartGenerationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * JSON and SSE generation endpoints (HLD A3, B2.1, C6, C6.5). Everything but `store` is owner
 * only (404 for anyone else, admins included, G-9) and uses the tracking limiter, never the
 * 6/min generation limit (D-026). No response ever contains the prompt.
 */
class GenerationController extends Controller
{
    /**
     * 202 `{generation: {id, status, created_at}}`, also for a repeated client_request_id;
     * 409 `generation_active`, 402 `insufficient_credits`, 423 `maintenance`, 403, 422.
     */
    public function store(StartGenerationRequest $request, StartGeneration $start): JsonResponse
    {
        try {
            $generation = $start->handle($request->user(), $request->toInput())->generation;
        } catch (GenerationRejected $rejected) {
            return response()->json($rejected->body(), $rejected->status);
        }

        return response()->json([
            'generation' => [
                'id' => $generation->id,
                'status' => $generation->status->value,
                'created_at' => $generation->created_at?->toJSON(),
            ],
        ], 202);
    }

    /** HLD C6.5: `{id, status, ended_at, replay_available, content_id, failure_code, failure_message}`, no text. */
    public function status(Request $request, string $generation): JsonResponse
    {
        $found = $this->owned($request, $generation, ['id', 'status', 'ended_at', 'failure_code']);

        return response()->json([
            'id' => $found->id,
            'status' => $found->status->value,
            'ended_at' => $found->ended_at?->toJSON(),
            'replay_available' => GenerationStream::replayAvailable($found),
            'content_id' => $found->content()->value('id'),
            'failure_code' => $found->failure_code,
            'failure_message' => $found->failureMessage(),
        ]);
    }

    /**
     * HLD A3: 200 `{status: "cancelled", credit}`; 409 `{code: "output_started", message}`;
     * 409 `{code: "already_ended", message, status}`. Repeating a cancel returns the same result.
     */
    public function cancel(Request $request, string $generation, GenerationLifecycle $lifecycle): JsonResponse
    {
        $found = $this->owned($request, $generation, ['id']);
        $outcome = $lifecycle->cancel($found->id, $request->boolean('accept_charge'));

        return match ($outcome->kind) {
            'cancelled' => response()->json(['status' => 'cancelled', 'credit' => $outcome->credit]),
            'output_started' => response()->json([
                'code' => 'output_started',
                'message' => 'Output has already started, so cancelling now will use the credit.',
            ], 409),
            default => response()->json([
                'code' => 'already_ended',
                'message' => 'This generation has already ended.',
                'status' => $outcome->status?->value,
            ], 409),
        };
    }

    /** HLD C6.4: `{first: true}` only for the request that recorded the acknowledgement. */
    public function acknowledge(Request $request, string $generation): JsonResponse
    {
        $found = $this->owned($request, $generation, ['id']);

        $changed = Generation::query()
            ->whereKey($found->id)
            ->whereNotNull('ended_at')
            ->whereNull('outcome_acknowledged_at')
            ->update(['outcome_acknowledged_at' => now()]);

        return response()->json(['first' => $changed === 1]);
    }

    /** HLD C6: resumes after the larger of `Last-Event-ID` and `?last_event_id=`. */
    public function stream(Request $request, string $generation, GenerationStream $stream): StreamedResponse
    {
        $found = $this->owned($request, $generation, ['id']);
        $lastEventId = max(
            (int) $request->header('Last-Event-ID', '0'),
            (int) $request->query('last_event_id', '0'),
        );

        // The stream holds no session lock and never writes the session.
        $request->session()->save();

        return response()->stream(function () use ($stream, $found, $lastEventId): void {
            $stream->run($found->id, max(0, $lastEventId), function (string $frame): void {
                echo $frame;

                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            });
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, private',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * @param  list<string>  $columns
     */
    private function owned(Request $request, string $generationId, array $columns): Generation
    {
        return Generation::query()
            ->whereKey($generationId)
            ->where('user_id', $request->user()->getAuthIdentifier())
            ->firstOrFail($columns);
    }
}
