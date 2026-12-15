<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin records (HLD C2): suspension history, the insert-only admin activity log and the grouped
 * error log (C7.5, G-2); users.email becomes nullable for deleted-account tombstones (B1.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A deleted account is a tombstone with name and email cleared (HLD B1.4, C2).
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        Schema::create('user_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 16);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('reason', 500);
            $table->timestamp('ended_at')->nullable();
            // The admin who ended it early; null with ended_at set means the end date passed.
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('end_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_at']);
            $table->index(['ended_at', 'ends_at']);
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 64);
            $table->string('target_type', 32)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['admin_id', 'created_at']);
            $table->index(['target_type', 'target_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        Schema::create('error_logs', function (Blueprint $table) {
            $table->id();
            $table->string('level', 16);
            $table->string('category', 16);
            $table->char('fingerprint', 64)->unique();
            $table->string('message', 500);
            $table->json('context')->nullable();
            $table->timestamp('first_seen');
            $table->timestamp('last_seen');
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('last_alerted_at')->nullable();
            $table->unsignedInteger('alerts_sent')->default(0);

            $table->index('last_seen');
            $table->index(['level', 'last_seen']);
            $table->index(['category', 'last_seen']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_logs');
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('user_suspensions');

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
