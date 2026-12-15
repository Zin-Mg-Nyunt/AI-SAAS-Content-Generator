<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per intended purchase (HLD B3.3, C2). The package is copied onto the row, so a
        // later price change never alters it. No refund columns in the MVP (B3.4).
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // Money records are never removed with their owner or package.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_id')->constrained('credit_packages')->restrictOnDelete();
            $table->json('package_snapshot');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status', 10)->default('pending');
            $table->char('purchase_request_id', 36);
            $table->string('stripe_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->boolean('livemode');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            // When the Checkout Session closes.
            $table->timestamp('expires_at')->nullable();
            // Reconciliation saw it paid at Stripe, but no webhook has arrived (B3.3 D).
            $table->timestamp('stripe_paid_detected_at')->nullable();
            $table->string('credit_outcome', 40)->nullable();
            $table->timestamps();

            // A double click or a retry of one attempt can't create a second payment.
            $table->unique(['user_id', 'purchase_request_id']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amounts_positive CHECK (credits > 0 AND amount_cents > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_known CHECK (status IN ('pending', 'paid', 'failed'))");

        // One row per Stripe event that was handled: a replay hits the unique key (B3.3 B).
        Schema::create('stripe_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_event_id')->unique();
            $table->string('type', 80);
            $table->boolean('livemode');
            $table->timestamp('processed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_events');
        Schema::dropIfExists('payments');
    }
};
