<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * AI providers, their models, health, concurrency leases and usage windows (HLD C2, C4.2 to C4.5).
 * Rate limits (rpm, tpm, rpd) are typed in by the admin from the provider's own console, so they
 * are nullable and never defaulted: null means "not set yet", never "unlimited" (D-045).
 * generation_attempts comes with the generations table (phase 7), the rollups with the admin
 * dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 30);
            $table->string('label', 100);
            // Encrypted with the `encrypted` cast (APP_KEY); never sent to the browser or logged.
            $table->text('credentials')->nullable();
            $table->string('base_url')->nullable();
            // A new provider stays off until the admin turns it on.
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('priority')->default(0);
            $table->timestamps();
        });

        Schema::create('ai_provider_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $table->string('model_id', 100);
            $table->string('label', 100);
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_active_for_generation')->default(false);
            // At most one model is active for generation in MVP/v1 (HLD G-30); the database enforces
            // "at most one", the admin action enforces "exactly one".
            $table->unsignedTinyInteger('active_marker')->nullable()
                ->virtualAs('case when is_active_for_generation = 1 then 1 else null end')->unique();
            // Future use (backup calls); not read in MVP/v1.
            $table->unsignedInteger('priority')->default(0);
            $table->unsignedSmallInteger('max_concurrency')->default(1);
            $table->unsignedInteger('rpm_limit')->nullable();
            $table->unsignedInteger('tpm_limit')->nullable();
            $table->unsignedInteger('rpd_limit')->nullable();
            $table->unsignedSmallInteger('first_token_timeout_s')->default(15);
            $table->json('languages');
            $table->timestamps();

            $table->unique(['provider_id', 'model_id']);
        });

        Schema::create('provider_health_states', function (Blueprint $table) {
            $table->foreignId('provider_model_id')->primary()->constrained('ai_provider_models')->cascadeOnDelete();
            $table->string('status', 20)->default('healthy');
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamp('cooldown_until')->nullable();
            $table->unsignedTinyInteger('cooldown_level')->default(0);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamp('last_observed_at')->nullable();
            $table->timestamp('status_since')->useCurrent();
        });

        Schema::create('provider_health_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_model_id')->constrained('ai_provider_models')->cascadeOnDelete();
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->string('reason', 100);
            $table->timestamp('cooldown_until')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['provider_model_id', 'created_at']);
        });

        Schema::create('provider_leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_model_id')->constrained('ai_provider_models')->cascadeOnDelete();
            // A generation ULID (phase 7 adds the table); null for an admin connection test.
            $table->char('generation_id', 26)->nullable()->unique();
            $table->timestamp('expires_at');

            // Counting active leases: provider_model_id with expires_at in the future.
            $table->index(['provider_model_id', 'expires_at']);
        });

        Schema::create('provider_usage_windows', function (Blueprint $table) {
            $table->foreignId('provider_model_id')->constrained('ai_provider_models')->cascadeOnDelete();
            // `minute` or `day`, counted for RPM / TPM and RPD.
            $table->string('window', 10);
            $table->timestamp('window_start');
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedBigInteger('tokens')->default(0);

            $table->primary(['provider_model_id', 'window', 'window_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_usage_windows');
        Schema::dropIfExists('provider_leases');
        Schema::dropIfExists('provider_health_events');
        Schema::dropIfExists('provider_health_states');
        Schema::dropIfExists('ai_provider_models');
        Schema::dropIfExists('ai_providers');
    }
};
