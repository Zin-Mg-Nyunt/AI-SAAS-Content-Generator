<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Every model that is switched on can be chosen by users (D-070), so `is_enabled` is the only switch. */
return new class extends Migration
{
    public function up(): void
    {
        // The generated column reads is_active_for_generation, so it goes first.
        Schema::table('ai_provider_models', function (Blueprint $table) {
            $table->dropUnique(['active_marker']);
            $table->dropColumn('active_marker');
        });
        Schema::table('ai_provider_models', fn (Blueprint $table) => $table->dropColumn(['is_active_for_generation', 'is_user_selectable']));
    }

    public function down(): void
    {
        Schema::table('ai_provider_models', function (Blueprint $table) {
            $table->boolean('is_active_for_generation')->default(false)->after('is_enabled');
            $table->boolean('is_user_selectable')->default(false)->after('is_active_for_generation');
        });
        Schema::table('ai_provider_models', function (Blueprint $table) {
            $table->unsignedTinyInteger('active_marker')->nullable()
                ->virtualAs('case when is_active_for_generation = 1 then 1 else null end')->unique();
        });
    }
};
