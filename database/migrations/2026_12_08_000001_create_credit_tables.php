<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per user: the lock target for every credit change (HLD C2, C3).
        Schema::create('wallets', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->integer('balance')->default(0);
            $table->integer('reserved')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_amounts_not_negative CHECK (balance >= 0 AND reserved >= 0)');

        // Insert-only ledger (HLD C2, C3). Users are tombstoned, never removed, so rows keep their owner.
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->integer('amount');
            $table->integer('balance_before');
            $table->integer('balance_after');
            $table->string('reference_type', 20)->nullable();
            $table->string('reference_id', 26)->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            // The database refuses a second bonus, debit, purchase credit or forfeit for the same reference.
            $table->unique(['type', 'reference_type', 'reference_id']);
            // Billing history lists one user's rows, newest first.
            $table->index(['user_id', 'created_at']);
        });

        // No user id or any other column, so it can't be joined back to an account (HLD B1.4, F-Q1).
        Schema::create('bonus_email_hashes', function (Blueprint $table) {
            $table->char('email_hash', 64)->primary();
            $table->timestamp('created_at')->useCurrent();
        });

        // Existing accounts get their wallet; new ones get it when they are created.
        DB::statement('INSERT INTO wallets (user_id, balance, reserved, updated_at) SELECT id, 0, 0, CURRENT_TIMESTAMP FROM users');
    }

    public function down(): void
    {
        Schema::dropIfExists('bonus_email_hashes');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('wallets');
    }
};
