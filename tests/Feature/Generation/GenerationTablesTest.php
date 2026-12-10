<?php

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Generation\Models\GenerationStreamChunk;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('a generation gets a ULID id and is queued and active by default', function () {
    $generation = Generation::factory()->create()->fresh();

    expect($generation->id)->toHaveLength(26)
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->tone_type)->toBe(ToneType::System)
        ->and($generation->active_user_id)->toBe($generation->user_id)
        ->and($generation->snapshot['cost'])->toBe(1)
        ->and($generation->provider_call_started_at)->toBeNull();
});

test('the prompt and claim token are never serialised', function () {
    $generation = Generation::factory()->processing()->create(['prompt' => 'secret topic']);

    expect($generation->toArray())->not->toHaveKeys(['prompt', 'claim_token'])
        ->and($generation->toJson())->not->toContain('secret topic');
});

test('the database allows only one active generation per user', function () {
    $user = User::factory()->create();
    Generation::factory()->for($user)->create();

    expect(fn () => Generation::factory()->for($user)->processing()->create())
        ->toThrow(UniqueConstraintViolationException::class);

    // Another user is not affected.
    expect(Generation::factory()->create()->exists)->toBeTrue();
});

test('a user can have many ended generations and a new active one after the last ended', function () {
    $user = User::factory()->create();
    Generation::factory()->for($user)->ended(GenerationStatus::Failed)->count(3)->create();

    expect(Generation::factory()->for($user)->create()->exists)->toBeTrue()
        ->and(Generation::query()->where('user_id', $user->id)->count())->toBe(4);
});

test('the status and active_user_id must agree', function (GenerationStatus $status, bool $active) {
    $user = User::factory()->create();

    expect(fn () => Generation::factory()->for($user)->create([
        'status' => $status,
        'active_user_id' => $active ? $user->id : null,
    ]))->toThrow(QueryException::class);
})->with([
    'ended but still marked active' => [GenerationStatus::Completed, true],
    'active but not marked' => [GenerationStatus::Streaming, false],
    'expired but still marked active' => [GenerationStatus::Expired, true],
]);

test('every active status can hold the marker and every final status must clear it', function () {
    foreach (GenerationStatus::cases() as $status) {
        $generation = $status->isActive()
            ? Generation::factory()->create(['status' => $status])
            : Generation::factory()->ended($status)->create();

        expect($generation->exists)->toBeTrue();
    }
});

test('client_request_id is unique per user, not across users', function () {
    $first = Generation::factory()->ended()->create();

    expect(fn () => Generation::factory()->for($first->user)->create(['client_request_id' => $first->client_request_id]))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(Generation::factory()->create(['client_request_id' => $first->client_request_id])->exists)->toBeTrue();
});

test('deleting a template keeps the generation and its snapshot', function () {
    $template = Template::factory()->create();
    $generation = Generation::factory()->ended()->create(['template_id' => $template->id]);

    $template->delete();

    expect($generation->fresh()->template_id)->toBeNull()
        ->and($generation->fresh()->snapshot['template']['name'])->toBe('Blog Article Writer');
});

test('a generation has one reservation, which starts reserved and is held by the generation', function () {
    $generation = Generation::factory()->create();
    $reservation = CreditReservation::factory()->for($generation)->create()->fresh();

    expect($reservation->status)->toBe(ReservationStatus::Reserved)
        ->and($reservation->amount)->toBe(1)
        ->and($reservation->user_id)->toBe($generation->user_id)
        ->and($generation->reservation->is($reservation))->toBeTrue();

    expect(fn () => CreditReservation::factory()->for($generation)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

test('stream events are keyed by generation and sequence and removed with the generation', function () {
    $generation = Generation::factory()->streaming()->create();
    $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'Hello']);
    $generation->chunks()->create(['seq' => 2, 'type' => StreamEventType::Done, 'payload' => '{}']);

    expect(fn () => $generation->chunks()->create(['seq' => 2, 'type' => StreamEventType::Chunk, 'payload' => 'dup']))
        ->toThrow(UniqueConstraintViolationException::class);

    $other = Generation::factory()->create();
    $other->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'Other']);

    expect($generation->chunks()->orderBy('seq')->pluck('type')->all())->toBe([StreamEventType::Chunk, StreamEventType::Done]);

    $generation->delete();

    expect(GenerationStreamChunk::query()->count())->toBe(1);
});

test('stream event payloads keep Burmese text intact', function () {
    $generation = Generation::factory()->streaming()->create();
    $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'မင်္ဂလာပါ']);

    expect($generation->chunks()->first()->payload)->toBe('မင်္ဂလာပါ');
});

test('attempts can belong to a generation or be an admin test, and are unique per attempt number', function () {
    $test = GenerationAttempt::factory()->create();
    $generation = Generation::factory()->create();
    $attempt = GenerationAttempt::factory()->create([
        'generation_id' => $generation->id,
        'provider_model_id' => $test->provider_model_id,
    ]);

    expect($test->generation_id)->toBeNull()
        ->and($attempt->fresh()->outcome)->toBe(AttemptOutcome::Completed)
        ->and(fn () => GenerationAttempt::factory()->create(['generation_id' => $generation->id, 'provider_model_id' => $test->provider_model_id]))
        ->toThrow(UniqueConstraintViolationException::class);

    // Two test attempts (no generation) never collide.
    expect(GenerationAttempt::factory()->create()->exists)->toBeTrue();
});

test('content belongs to one generation, keeps its snapshots and Burmese text', function () {
    $content = Content::factory()->create(['content_text' => 'မင်္ဂလာပါ', 'tone_snapshot' => ['name' => 'Friendly']])->fresh();

    expect($content->id)->toHaveLength(26)
        ->and($content->content_text)->toBe('မင်္ဂလာပါ')
        ->and($content->tone_snapshot)->toBe(['name' => 'Friendly'])
        ->and($content->user_id)->toBe($content->generation->user_id);

    expect(fn () => Content::factory()->create(['generation_id' => $content->generation_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('deleting a generation keeps its content', function () {
    $content = Content::factory()->create();

    $content->generation->delete();

    expect($content->fresh()->generation_id)->toBeNull();
});

test('deleting a user removes their generations, reservations, events and content', function () {
    $generation = Generation::factory()->streaming()->create();
    CreditReservation::factory()->for($generation)->create();
    $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'x']);
    $completed = Generation::factory()->ended()->create(['user_id' => $generation->user_id]);
    $content = Content::factory()->create(['generation_id' => $completed->id]);

    DB::table('users')->where('id', $generation->user_id)->delete();

    expect(Generation::query()->count())->toBe(0)
        ->and(CreditReservation::query()->count())->toBe(0)
        ->and(GenerationStreamChunk::query()->count())->toBe(0)
        ->and(Content::query()->whereKey($content->id)->exists())->toBeFalse();
});

test('the key indexes from the HLD exist', function (string $table, array $columns) {
    expect(Schema::hasIndex($table, $columns))->toBeTrue();
})->with([
    'fair queue' => ['generations', ['status', 'queued_at']],
    'newest generation' => ['generations', ['user_id', 'created_at']],
    'unacknowledged outcomes' => ['generations', ['user_id', 'outcome_acknowledged_at', 'ended_at']],
    'stream purge' => ['generations', ['ended_at']],
    'one active per user' => ['generations', ['active_user_id']],
    'idempotency' => ['generations', ['user_id', 'client_request_id']],
    'open reservations' => ['credit_reservations', ['status', 'user_id']],
    'monitoring windows' => ['generation_attempts', ['provider_model_id', 'started_at']],
    'history' => ['contents', ['user_id', 'created_at']],
]);

test('no generated text column exists on generations', function () {
    expect(Schema::getColumnListing('generations'))->not->toContain('content', 'output', 'text', 'result');
});
