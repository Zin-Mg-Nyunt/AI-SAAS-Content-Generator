<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Users choose the AI model (D-069). Additive only: existing generations keep the default model. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_provider_models', function (Blueprint $table) {
            // The active model is always offered, as the default; this offers the others.
            $table->boolean('is_user_selectable')->default(false)->after('is_active_for_generation');
            $table->string('user_description', 150)->nullable()->after('is_user_selectable');
        });

        Schema::table('generations', function (Blueprint $table) {
            // The model the user chose; null means "whichever is active when it runs".
            $table->foreignId('provider_model_id')->nullable()->after('language')->constrained('ai_provider_models')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('generations', fn (Blueprint $table) => $table->dropConstrainedForeignId('provider_model_id'));
        Schema::table('ai_provider_models', fn (Blueprint $table) => $table->dropColumn(['is_user_selectable', 'user_description']));
    }
};
