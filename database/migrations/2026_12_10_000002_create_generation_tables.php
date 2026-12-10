<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Generations, credit reservations, provider attempts, temporary stream events and saved content
 * (HLD C2, B2.1, B3.1, C5, C6; D-028, D-047).
 *
 * - generations.active_user_id equals user_id while the generation is queued, processing or
 *   streaming and is NULL once it ended. Its unique index allows one active generation per user
 *   (MySQL allows many NULLs); a CHECK ties it to the status, so no code path can end a generation
 *   and forget to clear it, or mark one active without it.
 * - No generated or partial text is stored on generations. Completed text lives in contents only;
 *   generation_stream_chunks is temporary replay storage (HLD C6.2).
 * - tone_id points at system_tones or custom_tones depending on tone_type, so it has no foreign key;
 *   the snapshot keeps the tone's name after the tone is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();
            $table->string('tone_type', 10);
            $table->unsignedBigInteger('tone_id')->nullable();
            $table->string('language', 2);
            $table->text('prompt');
            // Template, tone and cost as they were when the user pressed Generate (HLD B2.1 step 5).
            $table->json('snapshot');
            $table->string('status', 20)->default('queued');
            $table->string('finish_reason', 40)->nullable();
            // Set when the worker claims the generation: the model and output budget the one call uses.
            $table->string('model_id', 100)->nullable();
            $table->unsignedInteger('max_output_tokens')->nullable();
            $table->unsignedBigInteger('active_user_id')->nullable()->unique();
            $table->char('client_request_id', 36);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            // Set only by the conditional processing -> streaming transition (first accepted chunk).
            $table->timestamp('first_token_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            // Set in the transaction of every final status; starts the 10-minute replay window.
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('outcome_acknowledged_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->string('failure_code', 50)->nullable();
            $table->string('claim_token', 64)->nullable();
            $table->timestamp('claimed_at')->nullable();
            // Committed before the one Gemini call; once set, the call is never sent again (HLD C5.1).
            $table->timestamp('provider_call_started_at')->nullable();
            $table->timestamps();

            // A repeated POST with the same id returns the existing generation (HLD B2.1 step 2).
            $table->unique(['user_id', 'client_request_id']);
            // The fair queue, queue wait expiry and the watchdog.
            $table->index(['status', 'queued_at']);
            // Newest generation (Output Box owner) and history of one user.
            $table->index(['user_id', 'created_at']);
            // Unacknowledged outcomes of one user.
            $table->index(['user_id', 'outcome_acknowledged_at', 'ended_at']);
            // The stream-event purge.
            $table->index('ended_at');
        });

        DB::statement("ALTER TABLE generations ADD CONSTRAINT generations_active_user_matches_status CHECK ((status IN ('queued', 'processing', 'streaming')) = (active_user_id IS NOT NULL))");

        // One reservation per generation: holds a credit without spending it (HLD B3.1, C3).
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->id();
            $table->char('generation_id', 26)->unique();
            $table->foreign('generation_id')->references('id')->on('generations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status', 10)->default('reserved');
            $table->timestamps();

            // wallet.reserved = SUM(open reservations) per user (daily consistency check).
            $table->index(['status', 'user_id']);
        });

        // Monitoring source; generation_id is null for admin Test Connection attempts (HLD C2).
        Schema::create('generation_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('generation_id', 26)->nullable();
            $table->foreign('generation_id')->references('id')->on('generations')->nullOnDelete();
            $table->foreignId('provider_model_id')->constrained('ai_provider_models')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('purpose', 10);
            $table->timestamp('started_at', 3);
            $table->unsignedInteger('first_token_ms')->nullable();
            $table->unsignedInteger('total_ms')->nullable();
            $table->string('outcome', 15)->nullable();
            $table->string('finish_reason', 40)->nullable();
            $table->string('error_class', 20)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            // Redacted: never the prompt, the output or a key.
            $table->string('message', 500)->nullable();

            $table->unique(['generation_id', 'attempt_no']);
            $table->index(['provider_model_id', 'started_at']);
        });

        // Temporary stream events for delivery and replay only; never content or history (HLD C6, C6.2).
        Schema::create('generation_stream_chunks', function (Blueprint $table) {
            $table->char('generation_id', 26);
            $table->foreign('generation_id')->references('id')->on('generations')->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('type', 15);
            $table->text('payload')->nullable();
            $table->timestamp('created_at', 3)->useCurrent();

            $table->primary(['generation_id', 'seq']);
        });

        // User history: only a Completed generation creates a row (HLD B4.1, C2).
        Schema::create('contents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('generation_id', 26)->nullable()->unique();
            $table->foreign('generation_id')->references('id')->on('generations')->nullOnDelete();
            // The title is the prompt (HLD B4.1).
            $table->string('title', 2000);
            $table->json('template_snapshot');
            $table->json('tone_snapshot');
            $table->string('language', 2);
            $table->longText('content_html');
            $table->longText('content_text');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contents');
        Schema::dropIfExists('generation_stream_chunks');
        Schema::dropIfExists('generation_attempts');
        Schema::dropIfExists('credit_reservations');
        Schema::dropIfExists('generations');
    }
};
