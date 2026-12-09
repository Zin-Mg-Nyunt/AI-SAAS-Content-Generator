<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_change_requests', function (Blueprint $table) {
            $table->id();
            // One open request per user; a new request replaces the old one (HLD B1.3).
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Unique across open requests; the check against users happens in the action.
            $table->string('new_email', 254)->unique();
            // SHA-256 of the emailed token; the token itself is never stored.
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_requests');
    }
};
