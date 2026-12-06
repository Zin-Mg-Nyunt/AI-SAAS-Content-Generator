<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Null for Google-only accounts (HLD C2).
            $table->string('password')->nullable()->change();
            $table->string('role', 10)->default('user')->after('password');
            $table->string('status', 10)->default('active')->after('role');
            $table->string('theme', 10)->default('system')->after('status');
            $table->timestamp('suspended_until')->nullable()->after('theme');
            $table->boolean('suspended_permanently')->default(false)->after('suspended_until');
            $table->boolean('signup_bonus_eligible')->default(true)->after('suspended_permanently');
            $table->timestamp('signup_bonus_granted_at')->nullable()->after('signup_bonus_eligible');
            $table->timestamp('deleted_at')->nullable();

            // The last-active-admin check locks the admin rows (HLD G-21).
            $table->index(['role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'status']);
            $table->dropColumn([
                'role', 'status', 'theme', 'suspended_until', 'suspended_permanently',
                'signup_bonus_eligible', 'signup_bonus_granted_at', 'deleted_at',
            ]);
            $table->string('password')->nullable(false)->change();
        });
    }
};
